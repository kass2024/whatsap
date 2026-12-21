<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WhatsAppInboundService
{
    public function __construct(
        protected WhatsAppCloudService $cloud,
        protected AgentNotificationService $notifier
    ) {}

    public function handlePayload(array $payload, ?string $correlationId = null): void
    {
        $entries = $payload['entry'] ?? [];
        if (! is_array($entries)) {
            Log::channel('webhook')->warning('wa_support.inbound.no_entries', [
                'correlation_id' => $correlationId,
            ]);

            return;
        }

        $changeIndex = 0;

        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            if (! is_array($changes)) {
                continue;
            }
            foreach ($changes as $change) {
                $changeIndex++;
                $value = $change['value'] ?? [];
                if (! is_array($value)) {
                    continue;
                }

                $pni = $value['metadata']['phone_number_id'] ?? null;
                $msgN = isset($value['messages']) && is_array($value['messages']) ? count($value['messages']) : 0;
                $stN = isset($value['statuses']) && is_array($value['statuses']) ? count($value['statuses']) : 0;

                if (! $this->appliesToOurPhoneNumberLine($value)) {
                    Log::channel('webhook')->info('wa_support.inbound.skip_change_wrong_line', [
                        'correlation_id' => $correlationId,
                        'change_index' => $changeIndex,
                        'incoming_phone_number_id' => $pni,
                        'incoming_type' => get_debug_type($pni),
                        'configured_phone_number_id' => config('whatsapp.phone_number_id'),
                        'messages_in_block' => $msgN,
                        'statuses_in_block' => $stN,
                    ]);

                    continue;
                }

                Log::channel('webhook')->info('wa_support.inbound.apply_change', [
                    'correlation_id' => $correlationId,
                    'change_index' => $changeIndex,
                    'phone_number_id' => $pni,
                    'messages_in_block' => $msgN,
                    'statuses_in_block' => $stN,
                ]);

                $this->processStatuses($value['statuses'] ?? [], $correlationId, $changeIndex);
                $this->processMessages($value, $correlationId, $changeIndex);
            }
        }
    }

    /**
     * When WHATSAPP_PHONE_NUMBER_ID is set, ignore webhook changes for other business lines
     * (e.g. forwarded payload from a hub that multiplexes one Meta app).
     */
    protected function appliesToOurPhoneNumberLine(array $value): bool
    {
        $ours = config('whatsapp.phone_number_id');
        if (! is_string($ours) || $ours === '') {
            return true;
        }

        $incoming = $value['metadata']['phone_number_id'] ?? null;
        if ($incoming === null || $incoming === '' || ! is_scalar($incoming)) {
            return false;
        }

        return trim((string) $incoming) === trim((string) $ours);
    }

    protected function processStatuses(mixed $statuses, ?string $correlationId = null, int $changeIndex = 0): void
    {
        if (! is_array($statuses)) {
            return;
        }

        $updated = 0;

        foreach ($statuses as $st) {
            if (! is_array($st)) {
                continue;
            }
            $waId = $st['id'] ?? null;
            $status = $st['status'] ?? null;
            if (! is_string($waId) || ! is_string($status)) {
                continue;
            }

            $map = [
                'sent' => 'sent',
                'delivered' => 'delivered',
                'read' => 'read',
                'failed' => 'failed',
            ];
            $internal = $map[$status] ?? null;
            if ($internal) {
                $n = Message::query()->where('wa_message_id', $waId)->update(['status' => $internal]);
                if ($n > 0) {
                    $updated += $n;
                }
            }
        }

        if (count($statuses) > 0) {
            Log::channel('webhook')->info('wa_support.inbound.statuses_processed', [
                'correlation_id' => $correlationId,
                'change_index' => $changeIndex,
                'status_objects_count' => count($statuses),
                'rows_updated' => $updated,
            ]);
        }
    }

    protected function processMessages(array $value, ?string $correlationId = null, int $changeIndex = 0): void
    {
        $messages = $value['messages'] ?? [];
        if (! is_array($messages)) {
            return;
        }

        $contacts = $value['contacts'] ?? [];
        $nameByPhone = [];
        if (is_array($contacts)) {
            foreach ($contacts as $c) {
                if (! is_array($c)) {
                    continue;
                }
                $waId = isset($c['wa_id']) ? Phone::normalize((string) $c['wa_id']) : '';
                $name = $c['profile']['name'] ?? null;
                if ($waId !== '' && is_string($name)) {
                    $nameByPhone[$waId] = $name;
                }
            }
        }

        $types = [];

        foreach ($messages as $msg) {
            if (! is_array($msg)) {
                continue;
            }
            $types[] = (string) ($msg['type'] ?? 'unknown');
            try {
                $this->processOneMessage($msg, $nameByPhone);
            } catch (\Throwable $e) {
                Log::error('Inbound message failed', ['e' => $e->getMessage(), 'msg' => $msg]);
                Log::channel('webhook')->error('wa_support.inbound.message_exception', [
                    'correlation_id' => $correlationId,
                    'change_index' => $changeIndex,
                    'wa_message_id' => $msg['id'] ?? null,
                    'type' => $msg['type'] ?? null,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        Log::channel('webhook')->info('wa_support.inbound.messages_processed', [
            'correlation_id' => $correlationId,
            'change_index' => $changeIndex,
            'message_objects_count' => count($messages),
            'types' => $types,
        ]);
    }

    protected function processOneMessage(array $msg, array $nameByPhone): void
    {
        $from = Phone::normalize($msg['from'] ?? '');
        if ($from === '') {
            return;
        }

        $waMessageId = $msg['id'] ?? null;
        if (is_string($waMessageId) && Message::query()->where('wa_message_id', $waMessageId)->exists()) {
            Log::channel('webhook')->info('wa_support.inbound.duplicate_wa_message_id', [
                'wa_message_id' => $waMessageId,
                'from' => $from,
            ]);

            return;
        }

        $type = $msg['type'] ?? 'unknown';

        DB::transaction(function () use ($from, $waMessageId, $type, $msg, $nameByPhone) {
            $conversation = Conversation::query()->firstOrCreate(
                ['phone' => $from],
                ['customer_name' => $nameByPhone[$from] ?? null, 'status' => 'open']
            );

            if (isset($nameByPhone[$from]) && $conversation->customer_name === null) {
                $conversation->customer_name = $nameByPhone[$from];
                $conversation->save();
            }

            // New inbound message returns archived chats to the active inbox.
            if ((string) ($conversation->status ?? '') === 'archived') {
                $conversation->status = 'open';
            }
            $conversation->last_customer_message_at = now();
            $conversation->last_message_at = now();

            $preview = '';
            $messageType = 'text';
            $content = null;
            $mediaDisk = null;
            $mediaPath = null;
            $mime = null;
            $fileName = null;

            if ($type === 'text') {
                $content = $this->normalizeTextBody($msg['text']['body'] ?? '');
                $preview = mb_substr($content, 0, 200);
                $messageType = 'text';
            } elseif (in_array($type, ['image', 'audio', 'video', 'document', 'sticker'], true)) {
                $media = $msg[$type] ?? [];
                $mediaId = is_array($media) ? ($media['id'] ?? null) : null;
                $caption = is_array($media) ? ($media['caption'] ?? null) : null;
                $mime = is_array($media) ? ($media['mime_type'] ?? null) : null;
                $fileName = is_array($media) ? ($media['filename'] ?? null) : null;

                $messageType = $type === 'sticker' ? 'image' : $type;
                $content = is_string($caption) ? $caption : null;
                $preview = '['.strtoupper($messageType).'] '.($content ?? '');

                if (is_string($mediaId)) {
                    $ext = $this->guessExtension($type, $mime, $fileName);
                    try {
                        $stored = $this->cloud->downloadMediaToDisk($mediaId, $ext, is_string($mime) ? $mime : null);
                        $mediaDisk = $stored['disk'];
                        $mediaPath = $stored['path'];
                        $mime = $stored['mime'] ?? $mime;
                    } catch (\Throwable $e) {
                        Log::warning('Media download failed', ['id' => $mediaId, 'e' => $e->getMessage()]);
                        $preview = '[Media download failed] '.$preview;
                    }
                }
            } elseif ($type === 'button') {
                $content = $msg['button']['text'] ?? json_encode($msg);
                $messageType = 'text';
                $preview = (string) $content;
            } elseif ($type === 'interactive') {
                $content = json_encode($msg['interactive'] ?? []);
                $messageType = 'text';
                $preview = '[Interactive]';
            } elseif ($type === 'unsupported') {
                $errTitle = null;
                $errors = $msg['errors'] ?? [];
                if (is_array($errors) && isset($errors[0]) && is_array($errors[0])) {
                    $errTitle = $errors[0]['title'] ?? $errors[0]['message'] ?? null;
                }
                $content = is_string($errTitle) && $errTitle !== ''
                    ? $errTitle
                    : 'This message type is not supported in the inbox yet.';
                $messageType = 'text';
                $preview = '[Unsupported] '.mb_substr($content, 0, 120);
            } elseif ($type === 'location') {
                $loc = $msg['location'] ?? [];
                $lat = is_array($loc) ? ($loc['latitude'] ?? null) : null;
                $lng = is_array($loc) ? ($loc['longitude'] ?? null) : null;
                $name = is_array($loc) ? ($loc['name'] ?? null) : null;
                $content = is_string($name) && $name !== ''
                    ? $name
                    : (is_numeric($lat) && is_numeric($lng)
                        ? sprintf('Location: %s, %s', $lat, $lng)
                        : '[Location]');
                $messageType = 'text';
                $preview = mb_substr($content, 0, 200);
            } else {
                $content = '['.ucfirst((string) $type).'] — open on WhatsApp to view.';
                $messageType = 'text';
                $preview = '['.$type.']';
            }

            $conversation->last_message_preview = $preview;
            $conversation->unread_count = ($conversation->unread_count ?? 0) + 1;
            $conversation->save();

            Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'customer',
                'message_type' => $messageType,
                'content' => $content,
                'media_disk' => $mediaDisk,
                'media_path' => $mediaPath,
                'mime_type' => $mime,
                'file_name' => $fileName,
                'wa_message_id' => is_string($waMessageId) ? $waMessageId : null,
                'status' => 'delivered',
                'meta_payload' => $msg,
            ]);

            $conversation->refresh();
            $this->notifier->notifyNewCustomerMessage($conversation, $preview);
        });
    }

    /**
     * WhatsApp Cloud API may expose body as string or (rarely) structured data — DB column is string.
     */
    protected function normalizeTextBody(mixed $body): string
    {
        if (is_string($body)) {
            return $body;
        }
        if (is_numeric($body)) {
            return (string) $body;
        }
        if ($body === null) {
            return '';
        }
        if (is_array($body) || is_object($body)) {
            try {
                return json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return '';
            }
        }

        return '';
    }

    /**
     * @param  string  $waType  WhatsApp message type: image, audio, video, document, sticker
     */
    protected function guessExtension(string $waType, ?string $mime, ?string $fileName): string
    {
        if (is_string($fileName) && str_contains($fileName, '.')) {
            return pathinfo($fileName, PATHINFO_EXTENSION) ?: 'bin';
        }

        if (is_string($mime)) {
            $map = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'audio/ogg' => 'ogg',
                'audio/mpeg' => 'mp3',
                'audio/mp4' => 'm4a',
                'video/mp4' => 'mp4',
                'application/pdf' => 'pdf',
            ];

            return $map[$mime] ?? 'bin';
        }

        return match ($waType) {
            'sticker' => 'webp',
            'image' => 'jpg',
            'audio' => 'ogg',
            'video' => 'mp4',
            'document' => 'pdf',
            default => 'bin',
        };
    }
}
