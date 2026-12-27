<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\AuthorizesConversationAccess;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\User;
use App\Services\AdminOnlyPhoneService;
use App\Services\WhatsAppSessionService;
use App\Support\EmergencyKeywords;
use App\Support\Phone;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    use AuthorizesConversationAccess;

    public function __construct(
        protected WhatsAppSessionService $sessions,
        protected AdminOnlyPhoneService $adminOnlyPhones
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        // App inbox: never return chats archived on the web (no app change required).
        $q = Conversation::query()
            ->activeInbox()
            ->with('assignedAgent:id,name,email');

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

        // Newest activity first. Return every chat this user may see in one response:
        // the installed app requests per_page=80 and reads only the first page.
        $perPage = max(1, (clone $q)->count());
        $rows = $q->orderByDesc('last_message_at')->orderByDesc('updated_at')->paginate($perPage);

        $rows->getCollection()->transform(function (Conversation $c) use ($user) {
            $analysis = EmergencyKeywords::analyze($c->last_message_preview);
            $c->setAttribute('is_emergency', $analysis['is_emergency']);
            $c->setAttribute('emergency_priority', $analysis['priority']);
            $c->setAttribute('emergency_reason', $analysis['reason']);

            if ($user->isAdmin()) {
                $c->setAttribute(
                    'is_admin_only',
                    $this->adminOnlyPhones->isRestricted($c->phone)
                );
            }

            return $c;
        });

        return response()->json($rows);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'min:8', 'max:32'],
            'customer_name' => ['nullable', 'string', 'max:255'],
        ]);

        $phone = Phone::normalize($data['phone']);
        if ($phone === '') {
            return response()->json(['message' => 'Invalid phone.'], 422);
        }

        if ($request->user()->role === UserRole::Agent && $this->adminOnlyPhones->isRestricted($phone)) {
            return response()->json(['message' => 'This number is restricted to administrators only (hidden from staff).'], 403);
        }

        $user = $request->user();
        $conversation = Conversation::query()->where('phone', $phone)->first();
        $created = false;

        if (! $conversation) {
            $conversation = Conversation::query()->create([
                'phone' => $phone,
                'customer_name' => $data['customer_name'] ?? null,
                'status' => 'open',
                // A chat started by staff belongs to that staff member so they can keep seeing it.
                'assigned_to' => $user->canAccessTransferredChats() ? null : $user->id,
            ]);
            $created = true;
        }

        if (! $created && ! $this->userCanViewConversation($user, $conversation)) {
            return response()->json(['message' => 'This chat is not assigned to you.'], 403);
        }

        $dirty = false;
        // Starting a chat from the app restores a web-archived thread into the shared inbox.
        if ($conversation->isArchived()) {
            $conversation->status = 'open';
            $dirty = true;
        }
        if (! empty($data['customer_name'])) {
            $conversation->customer_name = $data['customer_name'];
            $dirty = true;
        }
        if ($dirty) {
            $conversation->save();
        }

        return response()->json($conversation->load('assignedAgent'), 201);
    }

    public function show(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        $conversation->load('assignedAgent');
        $analysis = EmergencyKeywords::analyze($conversation->last_message_preview);
        $conversation->setAttribute('is_emergency', $analysis['is_emergency']);
        $conversation->setAttribute('emergency_priority', $analysis['priority']);
        $conversation->setAttribute('emergency_reason', $analysis['reason']);
        if ($request->user()->isAdmin()) {
            $conversation->setAttribute(
                'is_admin_only',
                $this->adminOnlyPhones->isRestricted($conversation->phone)
            );
        }

        return response()->json($conversation);
    }

    public function sessionStatus(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        return response()->json($this->sessions->status($conversation));
    }

    public function assign(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        $data = $request->validate([
            'assigned_to' => ['nullable', 'exists:users,id'],
            'transfer_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $assignedTo = array_key_exists('assigned_to', $data) && $data['assigned_to'] !== null && $data['assigned_to'] !== ''
            ? (int) $data['assigned_to']
            : null;

        $result = app(\App\Services\ConversationTransferService::class)->transfer(
            $conversation,
            $assignedTo,
            $request->user(),
            $data['transfer_reason'] ?? null
        );

        return response()->json($result['conversation']);
    }

    public function markRead(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        \App\Models\Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_type', 'customer')
            ->whereNull('read_at_agent')
            ->update(['read_at_agent' => now()]);

        $conversation->unread_count = 0;
        $conversation->save();

        return response()->json(['ok' => true]);
    }

    protected function authorizeView(Request $request, Conversation $conversation): void
    {
        $this->authorizeApiConversationAccess($request->user(), $conversation);
    }
}
