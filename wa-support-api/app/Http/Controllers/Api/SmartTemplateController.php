<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesConversationAccess;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\SmartTemplateService;
use App\Services\WhatsAppCloudService;
use App\Support\AgentMessageAttribution;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;

class SmartTemplateController extends Controller
{
    use AuthorizesConversationAccess;

    public function __construct(
        protected SmartTemplateService $smart,
        protected WhatsAppCloudService $whatsapp
    ) {}

    public function index()
    {
        return response()->json(['data' => $this->smart->catalog()]);
    }

    public function send(Request $request, Conversation $conversation)
    {
        $this->authorizeApiConversationAccess($request->user(), $conversation);

        $data = $request->validate([
            'key' => ['required', 'string', 'max:64'],
        ]);

        $resolved = $this->smart->resolve($data['key'], $conversation, $request->user());
        if ($resolved === null) {
            return response()->json(['message' => 'Unknown smart template.'], 422);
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
        ], AgentMessageAttribution::attrs($request->user())));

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

            return response()->json([
                'message' => 'Smart template send failed. Confirm the Meta template is approved (pcvc_staff_followup).',
                'detail' => $e->response?->json() ?? $e->getMessage(),
            ], 502);
        }

        $conversation->last_message_at = now();
        $conversation->last_message_preview = '[Template] '.$resolved['name'];
        $conversation->save();

        $m = $message->fresh();

        return response()->json([
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'message_type' => $m->message_type,
            'template_name' => $m->template_name,
            'template_language' => $m->template_language,
            'status' => $m->status,
            'created_at' => $m->created_at->toIso8601String(),
        ], 201);
    }

    /**
     * Send the document_share smart template with an attached file (works outside 24h window).
     */
    public function sendDocument(Request $request, Conversation $conversation)
    {
        $this->authorizeApiConversationAccess($request->user(), $conversation);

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
            return response()->json([
                'message' => 'Failed to upload document to WhatsApp.',
                'detail' => $e->getMessage(),
            ], 502);
        }

        $resolved = $this->smart->resolve(
            $key,
            $conversation,
            $request->user(),
            $mediaId,
            $filename
        );
        if ($resolved === null) {
            // Attempt to register the Meta template once, then still fail clearly if not approved.
            $this->smart->ensureDocumentShareTemplateOnMeta();

            return response()->json([
                'message' => 'Document template is not ready. Confirm Meta template pcvc_document_share is approved (DOCUMENT header).',
            ], 422);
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
        ], AgentMessageAttribution::attrs($request->user())));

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

            return response()->json([
                'message' => 'Document template send failed. Confirm Meta template pcvc_document_share is APPROVED.',
                'detail' => $e->response?->json() ?? $e->getMessage(),
            ], 502);
        }

        $conversation->last_message_at = now();
        $conversation->last_message_preview = '[Document] '.$filename;
        $conversation->save();

        $m = $message->fresh();

        return response()->json([
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'message_type' => $m->message_type,
            'template_name' => $m->template_name,
            'template_language' => $m->template_language,
            'file_name' => $m->file_name,
            'status' => $m->status,
            'created_at' => $m->created_at->toIso8601String(),
        ], 201);
    }
}
