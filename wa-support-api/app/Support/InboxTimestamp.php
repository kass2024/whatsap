<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class InboxTimestamp
{
    /**
     * @return array{primary:string,relative:string}|null
     */
    public static function format(?CarbonInterface $at): ?array
    {
        if ($at === null) {
            return null;
        }

        $local = $at->timezone(config('app.timezone', 'UTC'));
        $year = $local->year === now()->year ? '' : ', '.$local->year;

        return [
            'primary' => $local->format('D, M j').$year.' · '.$local->format('H:i'),
            'relative' => $local->diffForHumans(),
        ];
    }
}
