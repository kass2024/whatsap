<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\AgentMessageAttribution;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Send staff text/media like normal WhatsApp. Inside the 24h window this is
 * freeform; outside it, delivery is routed through approved Meta templates
 * automatically (no template-name UI for staff).
 */
class OutboundMessageService
{
    public function __construct(
        protected WhatsAppSessionService $sessions,
        protected WhatsAppCloudService $whatsapp,
        protected SmartTemplateService $smart
    ) {}

    /**
     * @return array{message:Message,via_template:bool}
     */
    public function sendText(Conversation $conversation, User $staff, string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            throw new \InvalidArgumentException('Message text is required.');
        }

        if ($this->sessions->canSendFreeform($conversation)) {
            $message = Message::query()->create(array_merge([
                'conversation_id' => $conversation->id,
                'sender_type' => 'agent',
                'message_type' => 'text',
                'content' => $text,
                'status' => 'pending',
            ], AgentMessageAttribution::attrs($staff)));
            $this->broadcast($message);

            try {
                $resp = $this->whatsapp->sendText($conversation->phone, $text);
                $this->markSent($message, $resp);
            } catch (RequestException $e) {
                $message->update(['status' => 'failed']);
                $this->broadcast($message->fresh());
                throw $e;
            }

            $this->touchPreview($conversation, $text);

            return ['message' => $message->fresh(), 'via_template' => false];
        }

        $customer = trim((string) ($conversation->customer_name ?? ''));
        $parts = $customer !== '' ? (preg_split('/\s+/', $customer) ?: []) : [];
        $firstName = ($parts[0] ?? '') !== '' ? $parts[0] : 'there';

        $resolved = $this->smart->resolve(
            'outbound_text',
            $conversation,
            $staff,
            null,
            null,
            [$firstName, $text]
        );
        if ($resolved === null) {
            $this->smart->ensureOutboundTextTemplateOnMeta();
            throw new \RuntimeException(
                'Outbound message template is not ready. Approve Meta template pcvc_staff_update as UTILITY.'
            );
        }

        $message = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message_type' => 'template',
            'content' => $text,
            'template_name' => $resolved['name'],
            'template_language' => $resolved['language'],
            'template_components' => $resolved['components'],
            'status' => 'pending',
        ], AgentMessageAttribution::attrs($staff)));
        $this->broadcast($message);

        try {
            $resp = $this->whatsapp->sendTemplate(
                $conversation->phone,
                $resolved['name'],
                $resolved['language'],
                $resolved['components']
            );
            $this->markSent($message, $resp);
        } catch (RequestException $e) {
            $message->update(['status' => 'failed']);
            $this->broadcast($message->fresh());
            throw $e;
        }

        $this->touchPreview($conversation, $text);

        return ['message' => $message->fresh(), 'via_template' => true];
    }

    /**
     * @return array{message:Message,via_template:bool}
     */
    public function sendMedia(
        Conversation $conversation,
        User $staff,
        UploadedFile $uploaded,
        ?string $caption = null
    ): array {
        $mime = $uploaded->getMimeType() ?? 'application/octet-stream';
        $disk = config('whatsapp.media_disk');
        $dir = trim(config('whatsapp.media_directory'), '/').'/out';
        $path = $uploaded->store($dir, $disk);
        $filename = $uploaded->getClientOriginalName() ?: basename($path);
        $messageType = $this->guessMessageType($mime);
        $full = Storage::disk($disk)->path($path);

        if ($this->sessions->canSendFreeform($conversation)) {
            $message = Message::query()->create(array_merge([
                'conversation_id' => $conversation->id,
                'sender_type' => 'agent',
                'message_type' => $messageType,
                'content' => $caption,
                'media_disk' => $disk,
                'media_path' => $path,
                'mime_type' => $mime,
                'file_name' => $filename,
                'status' => 'pending',
            ], AgentMessageAttribution::attrs($staff)));
            $this->broadcast($message);

            try {
                $resp = $this->whatsapp->sendMediaFromStorage(
                    $conversation->phone,
                    $disk,
                    $path,
                    $caption
                );
                $this->markSent($message, $resp);
            } catch (RequestException $e) {
                $message->update(['status' => 'failed']);
                $this->broadcast($message->fresh());
                throw $e;
            }

            $preview = '['.strtoupper($messageType).'] '.($caption ?? $filename);
            $this->touchPreview($conversation, $preview);

            return ['message' => $message->fresh(), 'via_template' => false];
        }

        // Outside 24h: route through image/document header templates.
        $templateKey = $messageType === 'image' ? 'image_share' : 'document_share';
        try {
            $mediaId = $this->whatsapp->uploadMediaFile($full, $mime);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Failed to upload media to WhatsApp: '.$e->getMessage(), 0, $e);
        }

        $bodyParams = [];
        $cfg = config('whatsapp.smart_templates.'.$templateKey);
        $paramCount = (int) (is_array($cfg) ? ($cfg['body_param_count'] ?? 0) : 0);
        if ($paramCount >= 1) {
            $customer = trim((string) ($conversation->customer_name ?? ''));
            $parts = $customer !== '' ? (preg_split('/\s+/', $customer) ?: []) : [];
            $first = ($parts[0] ?? '') !== '' ? $parts[0] : ($customer !== '' ? $customer : 'there');
            $bodyParams[] = $caption !== null && trim($caption) !== '' ? trim($caption) : $first;
        }

        $resolved = $this->smart->resolve(
            $templateKey,
            $conversation,
            $staff,
            $mediaId,
            $filename,
            $bodyParams !== [] ? $bodyParams : null
        );
        if ($resolved === null) {
            if ($templateKey === 'image_share') {
                $this->smart->ensureImageShareTemplateOnMeta();
            } else {
                $this->smart->ensureDocumentShareTemplateOnMeta();
            }
            throw new \RuntimeException(
                'Media template is not ready. Approve Meta template '.
                ($templateKey === 'image_share' ? 'pcvc_image_share' : 'pcvc_document_share').
                ' with the matching media header.'
            );
        }

        $message = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message_type' => 'template',
            'content' => $caption ?? $filename,
            'template_name' => $resolved['name'],
            'template_language' => $resolved['language'],
            'template_components' => $resolved['components'],
            'media_disk' => $disk,
            'media_path' => $path,
            'mime_type' => $mime,
            'file_name' => $filename,
            'status' => 'pending',
        ], AgentMessageAttribution::attrs($staff)));
        $this->broadcast($message);

        try {
            $resp = $this->whatsapp->sendTemplate(
                $conversation->phone,
                $resolved['name'],
                $resolved['language'],
                $resolved['components']
            );
            $this->markSent($message, $resp);
        } catch (RequestException $e) {
            $message->update(['status' => 'failed']);
            $this->broadcast($message->fresh());
            throw $e;
        }

        $this->touchPreview($conversation, '['.strtoupper($messageType).'] '.$filename);

        return ['message' => $message->fresh(), 'via_template' => true];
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

    protected function markSent(Message $message, array $resp): void
    {
        $waId = $resp['messages'][0]['id'] ?? null;
        $message->update([
            'wa_message_id' => is_string($waId) ? $waId : null,
            'status' => 'sent',
        ]);
        $this->broadcast($message->fresh());
    }

    protected function broadcast(Message $message): void
    {
        try {
            broadcast(new MessageSent($message));
        } catch (\Throwable $e) {
            Log::warning('outbound.broadcast_failed', ['message' => $e->getMessage()]);
        }
    }

    protected function touchPreview(Conversation $conversation, string $preview): void
    {
        $conversation->last_message_at = now();
        $conversation->last_message_preview = mb_substr($preview, 0, 500);
        $conversation->save();
    }
}
