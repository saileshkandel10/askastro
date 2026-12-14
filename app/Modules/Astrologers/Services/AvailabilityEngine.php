<?php

namespace App\Modules\Astrologers\Services;

use App\Modules\Astrologers\Models\AstrologerProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Generates bookable slots from weekly availability, breaks, exceptions
 * (holidays / custom hours / break windows) and existing reservations.
 *
 * Weekly/exception times are wall-clock in the astrologer's timezone;
 * slots are computed as UTC instants and rendered in the viewer's
 * timezone. Storage (reservations) is always UTC.
 */
class AvailabilityEngine
{
    /**
     * @return list<array{starts_at_utc: string, ends_at_utc: string, starts_at: string, ends_at: string, timezone: string}>
     */
    public function slots(AstrologerProfile $profile, CarbonInterface $from, CarbonInterface $to, string $viewerTimezone = 'Asia/Kathmandu'): array
    {
        $schedule = $profile->schedule()->first();
        $duration = $schedule?->slot_duration_minutes ?? 30;
        $buffer = $schedule?->buffer_minutes ?? 0;
        $minNotice = $schedule?->minimum_notice_minutes ?? 60;
        $maxAdvance = $schedule?->max_advance_days ?? 30;

        $now = CarbonImmutable::now('UTC');
        $earliest = $now->addMinutes($minNotice);
        $latest = $now->addDays($maxAdvance)->endOfDay();
        $rangeStart = CarbonImmutable::instance($from)->setTimezone('UTC')->max($earliest);
        $rangeEnd = CarbonImmutable::instance($to)->setTimezone('UTC')->min($latest);
        if ($rangeEnd <= $rangeStart) {
            return [];
        }

        $tz = $profile->timezone ?: 'Asia/Kathmandu';
        $weekly = $profile->availability()->get()->groupBy('weekday');
        $exceptions = $profile->exceptions()
            ->whereBetween('date', [
                $rangeStart->setTimezone($tz)->subDay()->toDateString(),
                $rangeEnd->setTimezone($tz)->addDay()->toDateString(),
            ])->get()->groupBy(fn ($e) => $e->date->toDateString());

        $appTz = config('app.timezone');
        $reservations = $profile->reservations()
            ->whereIn('status', ['held', 'confirmed'])
            ->where('starts_at', '<', $rangeEnd->setTimezone($appTz))
            ->where('ends_at', '>', $rangeStart->setTimezone($appTz))
            ->get();

        $slots = [];
        $day = $rangeStart->setTimezone($tz)->startOfDay();
        $lastDay = $rangeEnd->setTimezone($tz)->startOfDay();

        while ($day <= $lastDay) {
            $dateKey = $day->toDateString();
            $dayExceptions = $exceptions->get($dateKey, collect());
            $isHoliday = $dayExceptions->contains('type', 'holiday');
            $custom = $dayExceptions->where('type', 'custom');
            $breaks = collect();

            if (! $isHoliday) {
                $windows = collect();
                if ($custom->isNotEmpty()) {
                    foreach ($custom as $ex) {
                        if ($ex->start_time && $ex->end_time) {
                            $windows->push([$ex->start_time, $ex->end_time, $ex->timezone ?: $tz]);
                        }
                    }
                } else {
                    foreach ($weekly->get($day->dayOfWeek, collect()) as $row) {
                        if ($row->is_break) {
                            $breaks->push([$row->start_time, $row->end_time, $row->timezone ?: $tz]);
                        } else {
                            $windows->push([$row->start_time, $row->end_time, $row->timezone ?: $tz]);
                        }
                    }
                }
                foreach ($dayExceptions->where('type', 'break') as $ex) {
                    if ($ex->start_time && $ex->end_time) {
                        $breaks->push([$ex->start_time, $ex->end_time, $ex->timezone ?: $tz]);
                    }
                }

                $breakRanges = $breaks->map(fn ($b) => [
                    CarbonImmutable::parse($dateKey.' '.$b[0], $b[2])->setTimezone('UTC'),
                    CarbonImmutable::parse($dateKey.' '.$b[1], $b[2])->setTimezone('UTC'),
                ]);

                foreach ($windows as [$start, $end, $windowTz]) {
                    $cursor = CarbonImmutable::parse($dateKey.' '.$start, $windowTz)->setTimezone('UTC');
                    $windowEnd = CarbonImmutable::parse($dateKey.' '.$end, $windowTz)->setTimezone('UTC');
                    if ($windowEnd <= $cursor) {
                        $windowEnd = $windowEnd->addDay(); // overnight window
                    }
                    while ($cursor->addMinutes($duration) <= $windowEnd) {
                        $slotEnd = $cursor->addMinutes($duration);
                        $blocked = $breakRanges->contains(fn ($b) => $cursor < $b[1] && $slotEnd > $b[0])
                            || $reservations->contains(fn ($r) => $cursor < $r->ends_at && $slotEnd > $r->starts_at);
                        if (! $blocked && $cursor >= $rangeStart && $slotEnd <= $rangeEnd->addMinutes($duration)) {
                            $slots[] = [
                                'starts_at_utc' => $cursor->toIso8601String(),
                                'ends_at_utc' => $slotEnd->toIso8601String(),
                                'starts_at' => $cursor->setTimezone($viewerTimezone)->format('Y-m-d H:i'),
                                'ends_at' => $slotEnd->setTimezone($viewerTimezone)->format('Y-m-d H:i'),
                                'timezone' => $viewerTimezone,
                            ];
                        }
                        $cursor = $slotEnd->addMinutes($buffer);
                    }
                }
            }
            $day = $day->addDay();
        }

        usort($slots, fn ($a, $b) => strcmp($a['starts_at_utc'], $b['starts_at_utc']));

        return array_values(array_unique($slots, SORT_REGULAR));
    }

    /** Next N slots from now (public availability preview). */
    public function nextSlots(AstrologerProfile $profile, int $limit = 6, string $viewerTimezone = 'Asia/Kathmandu'): array
    {
        $schedule = $profile->schedule()->first();
        $days = min($schedule?->max_advance_days ?? 30, 14);

        return array_slice(
            $this->slots($profile, now(), now()->addDays($days), $viewerTimezone),
            0, $limit,
        );
    }

    /** Is this exact UTC interval inside availability and free? */
    public function isSlotAvailable(AstrologerProfile $profile, CarbonInterface $startsAtUtc, CarbonInterface $endsAtUtc): bool
    {
        $duration = $startsAtUtc->diffInMinutes($endsAtUtc);
        $schedule = $profile->schedule()->first();
        // Temporarily evaluate with the requested duration by checking the
        // generated grid when it matches, else a direct window check.
        if ((int) $duration === (int) ($schedule?->slot_duration_minutes ?? 30)) {
            $slots = $this->slots(
                $profile,
                CarbonImmutable::instance($startsAtUtc)->subMinute(),
                CarbonImmutable::instance($endsAtUtc)->addMinute(),
                'UTC',
            );
            foreach ($slots as $slot) {
                if ($slot['starts_at_utc'] === CarbonImmutable::instance($startsAtUtc)->setTimezone('UTC')->toIso8601String()) {
                    return true;
                }
            }

            return false;
        }

        return ! $this->hasConflict($profile, $startsAtUtc, $endsAtUtc);
    }

    public function hasConflict(AstrologerProfile $profile, CarbonInterface $startsAtUtc, CarbonInterface $endsAtUtc, ?int $ignoreReservationId = null): bool
    {
        return $profile->reservations()
            ->whereIn('status', ['held', 'confirmed'])
            ->when($ignoreReservationId, fn ($q) => $q->whereKeyNot($ignoreReservationId))
            ->where('starts_at', '<', CarbonImmutable::instance($endsAtUtc)->setTimezone(config('app.timezone')))
            ->where('ends_at', '>', CarbonImmutable::instance($startsAtUtc)->setTimezone(config('app.timezone')))
            ->exists();
    }
}
