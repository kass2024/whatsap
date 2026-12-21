<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesConversationAccess;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\OutboundMessageService;
use App\Services\WhatsAppSessionService;
use App\Support\AgentMessageAttribution;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    use AuthorizesConversationAccess;

    public function __construct(
        protected WhatsAppSessionService $sessions,
        protected OutboundMessageService $outbound
    ) {}

    public function index(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        $messages = Message::query()
            ->where('conversation_id', $conversation->id)
            ->orderBy('id')
            ->paginate(50);

        $messages->getCollection()->transform(fn (Message $m) => $this->transformMessage($m));

        return response()->json($messages);
    }

    public function poll(Request $request)
    {
        $data = $request->validate([
            'conversation_id' => ['required', 'exists:conversations,id'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $conversation = Conversation::query()->findOrFail($data['conversation_id']);
        $this->authorizeView($request, $conversation);

        $q = Message::query()
            ->where('conversation_id', $conversation->id)
            ->orderBy('id');

        if (isset($data['after_id']) && $data['after_id'] > 0) {
            $q->where('id', '>', $data['after_id']);
        }

        $list = $q->limit(100)->get()->map(fn (Message $m) => $this->transformMessage($m));

        return response()->json(['messages' => $list]);
    }

    public function sendText(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        $data = $request->validate([
            'text' => ['required', 'string', 'max:4096'],
        ]);

        try {
            $result = $this->outbound->sendText($conversation, $request->user(), $data['text']);
        } catch (RequestException $e) {
            return response()->json([
                'message' => 'WhatsApp send failed.',
                'detail' => $e->response?->json() ?? $e->getMessage(),
            ], 502);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'session' => $this->sessions->status($conversation),
            ], 422);
        }

        return response()->json($this->transformMessage($result['message']), 201);
    }

    public function sendMedia(Request $request, Conversation $conversation)
    {
        $this->authorizeView($request, $conversation);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:25600'],
            'caption' => ['nullable', 'string', 'max:1024'],
        ]);

        try {
            $result = $this->outbound->sendMedia(
                $conversation,
                $request->user(),
                $data['file'],
                $data['caption'] ?? null
            );
        } catch (RequestException $e) {
            return response()->json([
                'message' => 'WhatsApp media send failed.',
                'detail' => $e->response?->json() ?? $e->getMessage(),
            ], 502);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'session' => $this->sessions->status($conversation),
            ], 422);
        }

        return response()->json($this->transformMessage($result['message']), 201);
    }

    protected function transformMessage(Message $m): array
    {
        $mediaUrl = $this->absolutePublicMediaUrl($m->media_disk, $m->media_path);
        $agentName = $m->agent_name;

        return [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'message_type' => $m->message_type,
            // Prefix MIS staff name into content so existing apps show who replied (no app rebuild).
            'content' => AgentMessageAttribution::displayContent($m->content, $m->sender_type, $agentName),
            'agent_name' => $agentName,
            'agent_user_id' => $m->agent_user_id,
            'media_url' => $mediaUrl,
            'mime_type' => $m->mime_type,
            'file_name' => $m->file_name,
            'status' => $m->status,
            'read_at_agent' => $m->read_at_agent?->toIso8601String(),
            'template_name' => $m->template_name,
            'template_language' => $m->template_language,
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }

    protected function absolutePublicMediaUrl(?string $disk, ?string $path): ?string
    {
        if (! is_string($disk) || $disk === '' || ! is_string($path) || $path === '') {
            return null;
        }

        try {
            $relative = Storage::disk($disk)->url($path);
        } catch (\Throwable) {
            return null;
        }

        if (str_starts_with($relative, 'http://') || str_starts_with($relative, 'https://')) {
            return $relative;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($relative, '/');
    }

    protected function authorizeView(Request $request, Conversation $conversation): void
    {
        $this->authorizeApiConversationAccess($request->user(), $conversation);
    }
}
