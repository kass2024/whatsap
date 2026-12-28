<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Concerns\AuthorizesConversationAccess;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\AgentMessageAttribution;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the App Store review account inside its sample chats. Replies are stored
 * locally and never reach WhatsApp, and the staff directory is not exposed.
 */
class SandboxAppReviewAccount
{
    use AuthorizesConversationAccess;

    public const EMAIL = 'appreview@parrotcanada.site';

    private const PHONE_PREFIX = '1999555';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || strcasecmp((string) $user->email, self::EMAIL) !== 0) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        $method = $request->method();

        if ($path === 'api/agents') {
            return response()->json(['data' => [[
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'agent',
                'mis_admin_id' => null,
                'mis_role' => 'staff',
                'phone' => null,
                'is_superadmin' => false,
            ]]]);
        }

        if ($path === 'api/conversations' && $method === 'POST') {
            return $this->createConversation($request, $user);
        }

        $conversation = $request->route('conversation');
        if (! $conversation instanceof Conversation) {
            return $next($request);
        }

        $action = substr($path, strrpos($path, '/') + 1);
        $handled = in_array($action, ['session', 'assign', 'text', 'media', 'template', 'smart-template', 'template-document'], true);
        if (! $handled) {
            return $next($request);
        }

        $this->authorizeApiConversationAccess($user, $conversation);

        return match ($action) {
            'session' => response()->json([
                'active' => true,
                'expires_at' => now()->addHours(24)->toIso8601String(),
                'reason' => 'within_24h_window',
            ]),
            'assign' => response()->json($conversation->load('assignedAgent')),
            'text' => $this->sendText($request, $user, $conversation),
            'media', 'template-document' => $this->sendMedia($request, $user, $conversation),
            default => $this->sendTemplate($request, $user, $conversation),
        };
    }

    private function createConversation(Request $request, User $user): Response
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'min:8', 'max:32'],
            'customer_name' => ['nullable', 'string', 'max:255'],
        ]);

        $digits = preg_replace('/\D+/', '', $data['phone']) ?? '';
        if ($digits === '') {
            return response()->json(['message' => 'Invalid phone.'], 422);
        }

        $phone = self::PHONE_PREFIX.str_pad(substr($digits, -4), 4, '0', STR_PAD_LEFT);
        $conversation = Conversation::query()->firstOrCreate(
            ['phone' => $phone],
            [
                'customer_name' => $data['customer_name'] ?? 'Sample Contact',
                'status' => 'open',
                'assigned_to' => $user->id,
                'last_customer_message_at' => now(),
                'last_message_at' => now(),
            ]
        );

        if ((int) $conversation->assigned_to !== (int) $user->id) {
            return response()->json(['message' => 'This chat is not assigned to you.'], 403);
        }

        return response()->json($conversation->load('assignedAgent'), 201);
    }

    private function sendText(Request $request, User $user, Conversation $conversation): Response
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:4096']]);
        $text = trim($data['text']);

        return $this->store($user, $conversation, [
            'message_type' => 'text',
            'content' => $text,
        ], $text);
    }

    private function sendMedia(Request $request, User $user, Conversation $conversation): Response
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:25600'],
            'caption' => ['nullable', 'string', 'max:1024'],
        ]);

        $file = $data['file'];
        $mime = $file->getMimeType() ?? 'application/octet-stream';
        $disk = config('whatsapp.media_disk');
        $path = $file->store(trim(config('whatsapp.media_directory'), '/').'/out', $disk);
        $name = $file->getClientOriginalName() ?: basename($path);
        $type = match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
        $caption = $data['caption'] ?? null;

        return $this->store($user, $conversation, [
            'message_type' => $type,
            'content' => $caption,
            'media_disk' => $disk,
            'media_path' => $path,
            'mime_type' => $mime,
            'file_name' => $name,
        ], '['.strtoupper($type).'] '.($caption ?? $name));
    }

    private function sendTemplate(Request $request, User $user, Conversation $conversation): Response
    {
        $name = (string) ($request->input('name') ?: $request->input('key') ?: 'follow_up');
        $name = mb_substr($name, 0, 190);
        $text = 'Hello, this is Parrot Canada following up on your request.';

        return $this->store($user, $conversation, [
            'message_type' => 'template',
            'content' => $text,
            'template_name' => $name,
            'template_language' => mb_substr((string) ($request->input('language') ?: 'en'), 0, 16),
        ], $text);
    }

    private function store(User $user, Conversation $conversation, array $attrs, string $preview): Response
    {
        $m = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'status' => 'delivered',
        ], $attrs, AgentMessageAttribution::attrs($user)))->fresh();

        $conversation->last_message_at = now();
        $conversation->last_message_preview = mb_substr($preview, 0, 500);
        $conversation->save();

        $mediaUrl = null;
        if ($m->media_disk && $m->media_path) {
            $mediaUrl = Storage::disk($m->media_disk)->url($m->media_path);
            if (! preg_match('#^https?://#', $mediaUrl)) {
                $mediaUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($mediaUrl, '/');
            }
        }

        return response()->json([
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'message_type' => $m->message_type,
            'content' => AgentMessageAttribution::displayContent($m->content, $m->sender_type, $m->agent_name),
            'agent_name' => $m->agent_name,
            'agent_user_id' => $m->agent_user_id,
            'media_url' => $mediaUrl,
            'mime_type' => $m->mime_type,
            'file_name' => $m->file_name,
            'status' => $m->status,
            'read_at_agent' => $m->read_at_agent?->toIso8601String(),
            'template_name' => $m->template_name,
            'template_language' => $m->template_language,
            'created_at' => $m->created_at->toIso8601String(),
        ], 201);
    }
}
