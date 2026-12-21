<?php

namespace App\Support;

use App\Models\User;

final class AgentMessageAttribution
{
    /**
     * Prefer MIS-facing staff display name.
     */
    public static function nameFromUser(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        $name = trim((string) ($user->name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $email = trim((string) ($user->email ?? ''));

        return $email !== '' ? $email : 'Staff';
    }

    /**
     * Fields to persist on agent outbound messages.
     *
     * @return array{agent_user_id:?int,agent_name:?string}
     */
    public static function attrs(?User $user): array
    {
        if ($user === null) {
            return ['agent_user_id' => null, 'agent_name' => null];
        }

        return [
            'agent_user_id' => (int) $user->id,
            'agent_name' => self::nameFromUser($user),
        ];
    }

    /**
     * Display content for inbox UIs (no app change required — uses content field).
     * WhatsApp Cloud payload stays the raw DB content.
     */
    public static function displayContent(?string $content, ?string $senderType, ?string $agentName): ?string
    {
        if ($senderType !== 'agent') {
            return $content;
        }

        $name = trim((string) $agentName);
        if ($name === '') {
            return $content;
        }

        $body = trim((string) ($content ?? ''));
        if ($body === '') {
            return $name;
        }

        if (str_starts_with($body, $name.':') || str_starts_with($body, $name."\n")) {
            return $body;
        }

        return $name.":\n".$body;
    }
}
