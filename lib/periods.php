<?php
/**
 * Ledger — reporting periods.
 *
 * The tracker reports over Today, This Week, This Month, All time, or a
 * custom range. Weeks start on Monday, which matches the Ethiopian calendar
 * week.
 */

/**
 * Resolve a period key into a concrete start/end date.
 *
 * @return array{key:string,label:string,start:?string,end:?string}
 */
function ledger_period(string $key, ?string $customStart = null, ?string $customEnd = null): array
{
    $today = new DateTimeImmutable('today');

    switch ($key) {
        case 'day':
            return [
                'key'   => 'day',
                'label' => 'Today',
                'start' => $today->format('Y-m-d'),
                'end'   => $today->format('Y-m-d'),
            ];

        case 'week':
            $start = $today->modify('monday this week');
            $end   = $start->modify('+6 days');

            return [
                'key'   => 'week',
                'label' => 'This Week',
                'start' => $start->format('Y-m-d'),
                'end'   => $end->format('Y-m-d'),
            ];

        case 'month':
            $start = $today->modify('first day of this month');
            $end   = $start->modify('last day of this month');

            return [
                'key'   => 'month',
                'label' => 'This Month',
                'start' => $start->format('Y-m-d'),
                'end'   => $end->format('Y-m-d'),
            ];

        case 'custom':
            $start = $customStart && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customStart)
                ? $customStart
                : $today->format('Y-m-d');
            $end = $customEnd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customEnd)
                ? $customEnd
                : $today->format('Y-m-d');

            if ($end < $start) {
                [$start, $end] = [$end, $start];
            }

            return [
                'key'   => 'custom',
                'label' => 'Custom Range',
                'start' => $start,
                'end'   => $end,
            ];

        case 'all':
        default:
            return [
                'key'   => 'all',
                'label' => 'All Time',
                'start' => null,
                'end'   => null,
            ];
    }
}

/**
 * The equivalent period immediately before the given one, for comparison.
 *
 * @return array{start:?string,end:?string}
 */
function ledger_previous_period(array $period): array
{
    if ($period['start'] === null || $period['end'] === null) {
        return ['start' => null, 'end' => null];
    }

    $start = new DateTimeImmutable($period['start']);
    $end   = new DateTimeImmutable($period['end']);
    $days  = (int) $start->diff($end)->days + 1;

    $previousEnd   = $start->modify('-1 day');
    $previousStart = $previousEnd->modify('-' . ($days - 1) . ' days');

    return [
        'start' => $previousStart->format('Y-m-d'),
        'end'   => $previousEnd->format('Y-m-d'),
    ];
}

/**
 * A human label for a date range.
 */
function ledger_range_label(?string $start, ?string $end): string
{
    if ($start === null || $end === null) {
        return 'All time';
    }

    if ($start === $end) {
        return ledger_friendly_date($start);
    }

    return ledger_friendly_date($start) . ' – ' . ledger_friendly_date($end);
}

function ledger_friendly_date(string $date): string
{
    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return $date;
    }

    return date('j M Y', $timestamp);
}
