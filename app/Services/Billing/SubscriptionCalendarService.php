<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;

class SubscriptionCalendarService
{
    /**
     * Calculate the next monthly UTC deadline from a period start instant using the account's UTC anchor.
     * Shorter months clamp to their last calendar day, and subsequent months return to the anchor day.
     */
    public function nextMonthlyDeadline(
        CarbonImmutable $periodStartsAtUtc,
        int $anchorDay,
        string $anchorTimeUtc,
    ): CarbonImmutable {
        [$hour, $minute, $second] = $this->parseTime($anchorTimeUtc);

        $nextMonthStart = $periodStartsAtUtc->utc()->startOfMonth()->addMonthNoOverflow();
        $targetDay = min(max($anchorDay, 1), $nextMonthStart->daysInMonth);

        return $nextMonthStart->setDay($targetDay)->setTime($hour, $minute, $second);
    }

    /**
     * Extract the UTC anchor day and HH:MM:SS time from a UTC instant.
     *
     * @return array{day: int, time: string}
     */
    public function extractAnchor(CarbonImmutable $instantUtc): array
    {
        $utc = $instantUtc->utc();

        return [
            'day' => (int) $utc->day,
            'time' => $utc->format('H:i:s'),
        ];
    }

    /**
     * Parse an HH:MM:SS time string into integer hour, minute, and second components.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    protected function parseTime(string $anchorTimeUtc): array
    {
        $parts = explode(':', $anchorTimeUtc);

        return [
            (int) ($parts[0] ?? 0),
            (int) ($parts[1] ?? 0),
            (int) ($parts[2] ?? 0),
        ];
    }
}
