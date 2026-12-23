<?php

namespace App\Support;

use App\Models\EventSetting;
use Carbon\Carbon;
use DateTimeZone;

/**
 * The event's local time ("wall clock").
 *
 * Meeting, conference and event dates are stored as event local time in
 * columns the app treats as UTC. To compare them with "now", use
 * EventTime::now(), which is the current event local time on the same scale.
 */
class EventTime
{
    public const DEFAULT_TIMEZONE = 'Africa/Casablanca';

    /**
     * Zones whose offset we pin because servers with old timezone data
     * (tzdata before 2026c) still compute them as UTC+1.
     * Morocco moved to GMT permanently on 2026-09-20 (decree 2.26.530).
     */
    private const PINNED_OFFSETS = [
        'Africa/Casablanca' => 0,
        'Africa/El_Aaiun'   => 0,
    ];

    public static function timezone(?EventSetting $settings = null): string
    {
        $settings ??= EventSetting::first();
        $tz = $settings?->timezone ?: self::DEFAULT_TIMEZONE;

        return in_array($tz, DateTimeZone::listIdentifiers(), true) ? $tz : self::DEFAULT_TIMEZONE;
    }

    /** Minutes the event's local time is ahead of UTC right now. */
    public static function offsetMinutes(?EventSetting $settings = null): int
    {
        $tz = self::timezone($settings);
        if (array_key_exists($tz, self::PINNED_OFFSETS)) {
            return self::PINNED_OFFSETS[$tz];
        }

        return intdiv((new DateTimeZone($tz))->getOffset(now()->toDateTime()), 60);
    }

    /** Current event local time, on the same scale as stored event dates. */
    public static function now(?EventSetting $settings = null): Carbon
    {
        return now()->utc()->addMinutes(self::offsetMinutes($settings));
    }
}
