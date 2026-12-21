<?php

namespace App\Support;

final class EmergencyKeywords
{
    /**
     * @return array{is_emergency:bool,priority:string,reason:string}
     */
    public static function analyze(?string $message): array
    {
        if ($message === null || trim($message) === '') {
            return [
                'is_emergency' => false,
                'priority' => 'normal',
                'reason' => '',
            ];
        }

        $hay = mb_strtolower($message);
        foreach (self::keywords() as $keyword) {
            if ($keyword !== '' && str_contains($hay, $keyword)) {
                return [
                    'is_emergency' => true,
                    'priority' => 'high',
                    'reason' => 'Keyword match',
                ];
            }
        }

        return [
            'is_emergency' => false,
            'priority' => 'normal',
            'reason' => '',
        ];
    }

    public static function matches(?string $message): bool
    {
        return self::analyze($message)['is_emergency'];
    }

    /**
     * @return list<string>
     */
    public static function keywords(): array
    {
        // Keep this strict — broad words (help/fail/pay/admission) false-positive almost every visa chat.
        return [
            // English
            'urgent', 'emergency', 'asap', 'immediately', 'critical', 'life threatening',
            'hospital', 'ambulance', 'police',
            // Kiswahili
            'dharura', 'haraka sana', 'hatari',
            // Kinyarwanda
            'ihutirwa', 'byihutirwa', 'indwara', 'ibitaro',
            // French
            'urgence', 'urgent', 'immédiatement', 'critique',
        ];
    }
}
