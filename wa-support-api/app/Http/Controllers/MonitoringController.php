<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\AuthorizesConversationAccess;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\AdminOnlyPhoneService;
use App\Services\AgentNotificationService;
use App\Services\LiveChatService;
use App\Services\OpenAIService;
use App\Services\WhatsAppCloudService;
use App\Services\WhatsAppSessionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    use AuthorizesConversationAccess;

    public function __construct(
        protected WhatsAppSessionService $sessions,
        protected WhatsAppCloudService $whatsapp,
        protected AgentNotificationService $notifier,
        protected AdminOnlyPhoneService $adminOnlyPhones,
        protected OpenAIService $openAI,
        protected LiveChatService $liveChat
    ) {}

    /**
     * Smart link target: https://whatsapp.parrotcanada.site/c/{id}
     * Opens the conversation on web after login; Android App Links open the mobile app.
     */
    public function deepLink(Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);

        return redirect()->route('conversations.show', $conversation);
    }

    public function dashboard(): View
    {
        $q = $this->activeConversationsQuery();
        $total = (clone $q)->count();
        $unreadSum = (clone $q)->sum('unread_count');
        $openCount = (clone $q)->where('status', 'open')->count();
        $recent = (clone $q)->with('assignedAgent:id,name')
            ->orderByDesc('last_message_at')
            ->limit(8)
            ->get();

        $visibleIds = (clone $q)->select('conversations.id');
        $messagesToday = Message::query()
            ->whereDate('created_at', today())
            ->whereIn('conversation_id', $visibleIds)
            ->count();
        $restrictedConversationsCount = 0;
        if (auth()->user()->isAdmin()) {
            $restricted = $this->adminOnlyPhones->restrictedPhoneList();
            if ($restricted !== []) {
                $restrictedConversationsCount = Conversation::query()
                    ->whereIn('phone', $restricted)
                    ->count();
            }
        }

        return view('monitoring.dashboard', [
            'total' => $total,
            'unreadSum' => $unreadSum,
            'openCount' => $openCount,
            'recent' => $recent,
            'messagesToday' => $messagesToday,
            'restrictedConversationsCount' => $restrictedConversationsCount,
            'restrictedPhones' => auth()->user()->isAdmin() ? $this->adminOnlyPhones->restrictedPhoneList() : [],
        ]);
    }

    public function index(): View|RedirectResponse
    {
        $showArchived = request()->boolean('archived');
        if ($showArchived && ! auth()->user()->canArchiveConversations()) {
            return redirect()->route('conversations.index');
        }

        $conversations = $this->visibleConversationsQuery()
            ->when(
                $showArchived,
                fn ($q) => $q->where('status', 'archived'),
                fn ($q) => $q->where(function ($w) {
                    $w->whereNull('status')->orWhere('status', '!=', 'archived');
                })
            )
            ->with('assignedAgent:id,name,email')
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->get();

        $conversations->each(function ($conversation) {
            $conversation->is_emergency = false;
            $conversation->emergency_priority = 'normal';
            $conversation->emergency_reason = '';
            $conversation->detected_keywords = [];
            $conversation->language_detected = 'unknown';

            if ($conversation->last_message_preview) {
                $analysis = \App\Support\EmergencyKeywords::analyze($conversation->last_message_preview);
                $conversation->is_emergency = $analysis['is_emergency'];
                $conversation->emergency_priority = $analysis['priority'];
                $conversation->emergency_reason = $analysis['reason'];
            }
        });

        $restrictedSet = [];
        if (auth()->user()->isAdmin()) {
            foreach ($this->adminOnlyPhones->restrictedPhoneList() as $p) {
                $restrictedSet[$p] = true;
            }
        }

        return view('monitoring.conversations.index-final', compact('conversations', 'restrictedSet', 'showArchived'));
    }

    public function archive(Conversation $conversation): RedirectResponse
    {
        $user = auth()->user();
        if (! $user->canArchiveConversations()) {
            abort(403, __('Only a superadmin can archive chats.'));
        }
        $this->authorizeConversationAccess($user, $conversation);
        $conversation->status = 'archived';
        $conversation->save();

        return redirect()
            ->route('conversations.index')
            ->with('status', __('Chat archived.'));
    }

    public function unarchive(Conversation $conversation): RedirectResponse
    {
        $user = auth()->user();
        if (! $user->canArchiveConversations()) {
            abort(403, __('Only a superadmin can restore archived chats.'));
        }
        $this->authorizeConversationAccess($user, $conversation);
        $conversation->status = 'open';
        $conversation->save();

        return redirect()
            ->route('conversations.index', ['archived' => 1])
            ->with('status', __('Chat restored to inbox.'));
    }

    /**
     * Simple keyword detection for older messages to avoid API calls
     */
    private function simpleKeywordDetection(string $message): bool
    {
        if (empty($message)) {
            return false;
        }

        $message = strtolower($message);
        
        // Emergency keywords in multiple languages
        $keywords = [
            // English
            'payment', 'pay', 'urgent', 'emergency', 'admission', 'critical', 'asap', 'immediately', 
            'help', 'problem', 'issue', 'trouble', 'broken', 'fail', 'error', 'serious', 'severe',
            'invoice', 'bill', 'cost', 'fee', 'charge', 'transaction', 'money', 'price', 'amount',
            
            // Kiswahili
            'malipo', 'kulipa', 'gharamia', 'dharura', 'haraka', 'tatizo', 'hatari', 'dhiki',
            'kodi', 'deni', 'ada', 'pesa', 'cheki', 'akaunti', 'faini',
            
            // Kinyarwanda
            'amafaranga', 'kubaha', 'inshingano', 'igiciro', 'umusanzu', 'ihuriro', 'ibyago',
            'ikibazo', 'bahana', 'ubworozi', 'ihungabana', 'umwuka', 'indwara', 'ibitaro',
            
            // French
            'paiement', 'payer', 'facture', 'coût', 'prix', 'montant', 'argent', 'urgent',
            'urgence', 'critique', 'aide', 'problème', 'panne', 'erreur', 'sérieux', 'grave',
        ];

        foreach ($keywords as $keyword) {
            if (strpos($message, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    public function search(Request $request): \Illuminate\Http\JsonResponse
    {
        $searchTerm = $request->get('search', '');
        
        if (empty($searchTerm)) {
            return response()->json(['conversations' => []]);
        }

        $conversations = $this->liveChat->searchConversations($searchTerm, auth()->id());
        
        // Broadcast update to all connected clients
        $conversationIds = array_column($conversations, 'id');
        $this->liveChat->broadcastChatUpdate($conversationIds);

        return response()->json([
            'conversations' => $conversations,
            'total' => count($conversations)
        ]);
    }

    public function show(Request $request, Conversation $conversation): View|RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);

        Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_type', 'customer')
            ->whereNull('read_at_agent')
            ->update(['read_at_agent' => now()]);
        $conversation->update(['unread_count' => 0]);

        $messages = Message::query()
            ->where('conversation_id', $conversation->id)
            ->orderBy('id')
            ->paginate(100);

        $conversation->load(['assignedAgent', 'transferredByUser']);

        $session = $this->sessions->status($conversation);
        $agents = app(\App\Services\MisStaffDirectoryService::class)->transferCandidates();
        $canReply = $this->userCanReplyToConversation(auth()->user(), $conversation);

        // Analyze for emergency detection
        if ($conversation->last_message_preview) {
            $analysis = $this->openAI->analyzeMessage($conversation->last_message_preview);
            $conversation->is_emergency = $analysis['is_emergency'];
            $conversation->emergency_priority = $analysis['priority'];
            $conversation->emergency_reason = $analysis['reason'];
            $conversation->detected_keywords = $analysis['detected_keywords'];
            $conversation->language_detected = $analysis['language_detected'];
        } else {
            $conversation->is_emergency = false;
            $conversation->emergency_priority = 'normal';
            $conversation->emergency_reason = '';
            $conversation->detected_keywords = [];
            $conversation->language_detected = 'unknown';
        }

        return view('monitoring.conversations.show-whatsapp', [
            'conversation' => $conversation,
            'messages' => $messages,
            'session' => $session,
            'agents' => $agents,
            'canReply' => $canReply,
            'smartTemplates' => app(\App\Services\SmartTemplateService::class)->catalog(),
            'isAdminOnlyPhone' => $this->adminOnlyPhones->isRestricted($conversation->phone),
        ]);
    }

    public function sendText(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);
        $data = $request->validate(['text' => ['required', 'string', 'max:4096']]);

        try {
            app(\App\Services\OutboundMessageService::class)
                ->sendText($conversation, auth()->user(), $data['text']);
        } catch (RequestException $e) {
            return back()->withErrors(['text' => __('WhatsApp send failed.')]);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withErrors(['text' => $e->getMessage()]);
        }

        return back()->with('status', __('Message sent.'));
    }

    public function sendMedia(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:25600'],
            'caption' => ['nullable', 'string', 'max:1024'],
        ]);

        try {
            app(\App\Services\OutboundMessageService::class)->sendMedia(
                $conversation,
                auth()->user(),
                $data['file'],
                $data['caption'] ?? null
            );
        } catch (RequestException $e) {
            return back()->withErrors(['media' => __('WhatsApp media send failed.')]);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['media' => $e->getMessage()]);
        }

        return back()->with('status', __('File sent.'));
    }

    public function sendTemplate(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);
        $data = $request->validate([
            'template_name' => ['required', 'string', 'max:512'],
            'template_language' => ['required', 'string', 'max:16'],
        ]);

        $message = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message_type' => 'template',
            'content' => $data['template_name'],
            'template_name' => $data['template_name'],
            'template_language' => $data['template_language'],
            'template_components' => [],
            'status' => 'pending',
        ], \App\Support\AgentMessageAttribution::attrs(auth()->user())));

        try {
            $resp = $this->whatsapp->sendTemplate(
                $conversation->phone,
                $data['template_name'],
                $data['template_language'],
                []
            );
            $waId = $resp['messages'][0]['id'] ?? null;
            $message->update([
                'wa_message_id' => is_string($waId) ? $waId : null,
                'status' => 'sent',
            ]);
        } catch (RequestException $e) {
            $message->update(['status' => 'failed']);

            return back()->withErrors(['template' => __('Template send failed.')]);
        }

        $conversation->update([
            'last_message_at' => now(),
            'last_message_preview' => '[Template] '.$data['template_name'],
        ]);

        return back()->with('status', __('Template sent.'));
    }

    public function sendSmartTemplate(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:64'],
        ]);

        $resolved = app(\App\Services\SmartTemplateService::class)
            ->resolve($data['key'], $conversation, auth()->user());
        if ($resolved === null) {
            return back()->withErrors(['template' => __('Unknown smart template.')]);
        }

        $message = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message_type' => 'template',
            'content' => $resolved['name'],
            'template_name' => $resolved['name'],
            'template_language' => $resolved['language'],
            'template_components' => $resolved['components'],
            'status' => 'pending',
        ], \App\Support\AgentMessageAttribution::attrs(auth()->user())));

        try {
            $resp = $this->whatsapp->sendTemplate(
                $conversation->phone,
                $resolved['name'],
                $resolved['language'],
                $resolved['components']
            );
            $waId = $resp['messages'][0]['id'] ?? null;
            $message->update([
                'wa_message_id' => is_string($waId) ? $waId : null,
                'status' => 'sent',
            ]);
        } catch (RequestException $e) {
            $message->update(['status' => 'failed']);

            return back()->withErrors([
                'template' => __('Smart template send failed. Confirm Meta template pcvc_staff_followup is approved.'),
            ]);
        }

        $conversation->update([
            'last_message_at' => now(),
            'last_message_preview' => '[Template] '.$resolved['name'],
        ]);

        return back()->with('status', __('Staff follow-up template sent.'));
    }

    public function sendDocumentTemplate(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:25600'],
            'key' => ['nullable', 'string', 'max:64'],
        ]);

        $key = $data['key'] ?? 'document_share';
        $uploaded = $data['file'];
        $mime = $uploaded->getMimeType() ?? 'application/octet-stream';
        $disk = config('whatsapp.media_disk');
        $dir = trim(config('whatsapp.media_directory'), '/').'/out';
        $path = $uploaded->store($dir, $disk);
        $full = \Illuminate\Support\Facades\Storage::disk($disk)->path($path);
        $filename = $uploaded->getClientOriginalName() ?: basename($path);

        try {
            $mediaId = $this->whatsapp->uploadMediaFile($full, $mime);
        } catch (\Throwable $e) {
            return back()->withErrors(['template' => __('Failed to upload document to WhatsApp.')]);
        }

        $smart = app(\App\Services\SmartTemplateService::class);
        $resolved = $smart->resolve($key, $conversation, auth()->user(), $mediaId, $filename);
        if ($resolved === null) {
            $smart->ensureDocumentShareTemplateOnMeta();

            return back()->withErrors([
                'template' => __('Document template is not ready. Approve Meta template pcvc_document_share (DOCUMENT header).'),
            ]);
        }

        $message = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message_type' => 'template',
            'content' => $resolved['name'],
            'template_name' => $resolved['name'],
            'template_language' => $resolved['language'],
            'template_components' => $resolved['components'],
            'media_disk' => $disk,
            'media_path' => $path,
            'mime_type' => $mime,
            'file_name' => $filename,
            'status' => 'pending',
        ], \App\Support\AgentMessageAttribution::attrs(auth()->user())));

        try {
            $resp = $this->whatsapp->sendTemplate(
                $conversation->phone,
                $resolved['name'],
                $resolved['language'],
                $resolved['components']
            );
            $waId = $resp['messages'][0]['id'] ?? null;
            $message->update([
                'wa_message_id' => is_string($waId) ? $waId : null,
                'status' => 'sent',
            ]);
        } catch (RequestException $e) {
            $message->update(['status' => 'failed']);

            return back()->withErrors([
                'template' => __('Document template send failed. Confirm Meta template pcvc_document_share is APPROVED.'),
            ]);
        }

        $conversation->update([
            'last_message_at' => now(),
            'last_message_preview' => '[Document] '.$filename,
        ]);

        return back()->with('status', __('Document template sent.'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'min:8', 'max:32'],
            'customer_name' => ['nullable', 'string', 'max:255'],
        ]);

        $phone = \App\Support\Phone::normalize($data['phone']);
        if ($phone === '' || strlen($phone) < 8) {
            return back()->withErrors(['phone' => __('Enter a valid phone number with country code.')])->withInput();
        }

        $user = auth()->user();
        if (! $user->isAdmin() && ! $user->isMisSuperadmin() && $this->adminOnlyPhones->isRestricted($phone)) {
            return back()->withErrors(['phone' => __('This number is restricted to administrators only.')])->withInput();
        }

        $conversation = Conversation::query()->where('phone', $phone)->first();
        $created = false;

        if (! $conversation) {
            $conversation = Conversation::query()->create([
                'phone' => $phone,
                'customer_name' => $data['customer_name'] ?? null,
                'status' => 'open',
                'assigned_to' => $user->canAccessTransferredChats() ? null : $user->id,
            ]);
            $created = true;
        }

        if (! $created && ! $this->userCanViewConversation($user, $conversation)) {
            return back()->withErrors(['phone' => __('This chat is not assigned to you.')])->withInput();
        }

        if (! empty($data['customer_name'])) {
            $conversation->customer_name = $data['customer_name'];
            $conversation->save();
        }

        return redirect()
            ->route('conversations.show', $conversation)
            ->with('status', __('Contact ready. You can start messaging.'));
    }

    public function assign(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversationAccess(auth()->user(), $conversation);

        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'transfer_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $assignedTo = array_key_exists('assigned_to', $data) && $data['assigned_to'] !== null && $data['assigned_to'] !== ''
            ? (int) $data['assigned_to']
            : null;

        app(\App\Services\ConversationTransferService::class)->transfer(
            $conversation,
            $assignedTo,
            auth()->user(),
            $data['transfer_reason'] ?? null
        );

        // Explicit redirect (not back()) so a mid-submit auto-refresh cannot drop the result.
        return redirect()
            ->route('conversations.show', $conversation)
            ->with('status', $assignedTo
                ? __('Chat transferred. The agent was notified by email and WhatsApp.')
                : __('Chat is unassigned. Only administrators can see it until it is assigned.'));
    }

    protected function guessMessageType(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
    }

    protected function visibleConversationsQuery(): Builder
    {
        $user = auth()->user();
        $q = Conversation::query();

        // Admins see every chat. The secretary and other staff see only chats assigned to them.
        if (! $user->canAccessTransferredChats()) {
            $q->where('assigned_to', $user->id);
        }

        if (! $user->canAccessAdminOnlyPhones()) {
            $restricted = $this->adminOnlyPhones->restrictedPhoneList();
            if ($restricted !== []) {
                $q->where(function ($w) use ($restricted, $user) {
                    $w->whereNotIn('phone', $restricted)
                        ->orWhere('assigned_to', $user->id);
                });
            }
        }

        return $q;
    }

    /** Active (non-archived) chats for dashboard KPIs. */
    protected function activeConversationsQuery(): Builder
    {
        return $this->visibleConversationsQuery()->where(function ($w) {
            $w->whereNull('status')->orWhere('status', '!=', 'archived');
        });
    }
}
