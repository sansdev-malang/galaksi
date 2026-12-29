<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class VipSeat extends Model
{
    public const DEFAULT_VIP1_QUOTA = 240;

    public const DEFAULT_VIP2_QUOTA = 240;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'held_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $seat) => self::forgetSeatMapCache($seat->event_id));
        static::deleted(fn (self $seat) => self::forgetSeatMapCache($seat->event_id));
    }

    public static function forgetSeatMapCache(?int $eventId = null): void
    {
        try {
            if ($eventId) {
                Cache::forget("galaksi:seat_map:{$eventId}");

                return;
            }
        } catch (\Throwable) {
            // Non-fatal if cache store is temporarily unavailable.
        }
    }

    /**
     * Build complementary even-pair VIP 1 counts alongside the VVIP inverted triangle
     * and expanding into full rear VIP 1 rows (e.g. G..J) once VVIP ends.
     *
     * @param  array<int, int>  $vvipCounts
     * @return array<int, int>
     */
    public static function buildComplementaryWingCounts(array $vvipCounts, int $targetWingTotal, int $rowWidth = 22): array
    {
        if ($targetWingTotal <= 0) {
            return array_fill(0, count($vvipCounts), 0);
        }

        $maxWidth = max(8, $rowWidth - ($rowWidth % 2));
        $maxSidePerRow = max($maxWidth, empty($vvipCounts) ? $maxWidth : max($vvipCounts));
        $capacities = array_map(fn (int $c): int => max(0, $maxSidePerRow - $c), $vvipCounts);
        $totalWingCap = array_sum($capacities);

        $counts = [];
        $remaining = $targetWingTotal;

        if ($remaining >= $totalWingCap) {
            foreach ($capacities as $cap) {
                $counts[] = $cap;
                $remaining -= $cap;
            }

            while ($remaining > 0) {
                $take = min($maxSidePerRow, $remaining);
                // Keep rear rows symmetrical/even paired when remainder leaves < 4 seats on final row
                if ($take < $remaining && ($remaining - $take) < 4 && $take >= 4) {
                    $take -= (4 - ($remaining - $take));
                    $take -= ($take % 2);
                }
                $counts[] = $take;
                $remaining -= $take;
            }

            return $counts;
        }

        // Smaller VIP 1 quotas fill from the rear VVIP wings upward (leaving front rows A..C VVIP-first)
        $counts = array_fill(0, count($capacities), 0);
        for ($idx = count($capacities) - 1; $idx >= 0 && $remaining > 0; $idx--) {
            $take = min($capacities[$idx], $remaining);
            $counts[$idx] = $take;
            $remaining -= $take;
        }

        return $counts;
    }

    /**
     * Build full seat specifications for VIP1 (flanking wings D..F + full rows G..J) & VIP2 (rear terrace K+).
     *
     * @return array<int, array{tier_code: string, row_label: string, side: string, seat_number: int, seat_code: string}>
     */
    public static function buildSeatSpecsForEvent(int $eventId, ?int $vip1Quota = null, ?int $vip2Quota = null): array
    {
        $vvipQuota = VvipSeat::totalSeatsCount($eventId);
        $vvipLayout = VvipSeat::buildInvertedTriangleLayout($vvipQuota > 0 ? $vvipQuota : VvipSeat::DEFAULT_TOTAL_SEATS);
        $vvipRowLabels = array_keys($vvipLayout);
        $vvipLeftCounts = array_map(fn (array $row): int => (int) ($row['LEFT'] ?? 0), array_values($vvipLayout));
        $vvipRightCounts = array_map(fn (array $row): int => (int) ($row['RIGHT'] ?? 0), array_values($vvipLayout));

        $vip1Total = $vip1Quota ?? (int) (TicketTier::where('event_id', $eventId)->where('code', 'VIP1')->value('quota') ?? self::DEFAULT_VIP1_QUOTA);
        $vip2Total = $vip2Quota ?? (int) (TicketTier::where('event_id', $eventId)->where('code', 'VIP2')->value('quota') ?? self::DEFAULT_VIP2_QUOTA);

        $vip1LeftCounts = self::buildComplementaryWingCounts($vvipLeftCounts, (int) ceil(max(0, $vip1Total) / 2));
        $vip1RightCounts = self::buildComplementaryWingCounts($vvipRightCounts, (int) floor(max(0, $vip1Total) / 2));

        $vip1TotalRows = max(count($vvipRowLabels), count($vip1LeftCounts), count($vip1RightCounts));
        $specs = [];
        $maxSideCombined = 1;
        $lastFrontCharCode = 64;

        for ($idx = 0; $idx < $vip1TotalRows; $idx++) {
            $rowLabel = $vvipRowLabels[$idx] ?? chr(min(90, 65 + $idx));
            $lastFrontCharCode = max($lastFrontCharCode, ord($rowLabel));

            $lCount = $vip1LeftCounts[$idx] ?? 0;
            $rCount = $vip1RightCounts[$idx] ?? 0;

            $maxSideCombined = max(
                $maxSideCombined,
                ($vvipLeftCounts[$idx] ?? 0) + $lCount,
                ($vvipRightCounts[$idx] ?? 0) + $rCount
            );

            for ($num = 1; $num <= $lCount; $num++) {
                $specs[] = [
                    'tier_code' => 'VIP1',
                    'row_label' => $rowLabel,
                    'side' => 'LEFT',
                    'seat_number' => $num,
                    'seat_code' => sprintf('VIP1-%s-L%02d', $rowLabel, $num),
                ];
            }

            for ($num = 1; $num <= $rCount; $num++) {
                $specs[] = [
                    'tier_code' => 'VIP1',
                    'row_label' => $rowLabel,
                    'side' => 'RIGHT',
                    'seat_number' => $num,
                    'seat_code' => sprintf('VIP1-%s-R%02d', $rowLabel, $num),
                ];
            }
        }

        if ($vip2Total > 0) {
            $targetRowWidth = max(16, min(44, $maxSideCombined * 2));
            $rowsCount = max(1, min(14, (int) round($vip2Total / $targetRowWidth)));
            $basePerRow = intdiv($vip2Total, $rowsCount);
            $rem = $vip2Total - ($basePerRow * $rowsCount);
            $startCharCode = max(65, $lastFrontCharCode + 1);

            for ($rowIdx = 0; $rowIdx < $rowsCount; $rowIdx++) {
                $rowTotal = $basePerRow + ($rowIdx < $rem ? 1 : 0);
                $leftCount = (int) ceil($rowTotal / 2);
                $rightCount = (int) floor($rowTotal / 2);
                $rowLabel = chr(min(90, $startCharCode + $rowIdx));

                for ($num = 1; $num <= $leftCount; $num++) {
                    $specs[] = [
                        'tier_code' => 'VIP2',
                        'row_label' => $rowLabel,
                        'side' => 'LEFT',
                        'seat_number' => $num,
                        'seat_code' => sprintf('VIP2-%s-L%02d', $rowLabel, $num),
                    ];
                }

                for ($num = 1; $num <= $rightCount; $num++) {
                    $specs[] = [
                        'tier_code' => 'VIP2',
                        'row_label' => $rowLabel,
                        'side' => 'RIGHT',
                        'seat_number' => $num,
                        'seat_code' => sprintf('VIP2-%s-R%02d', $rowLabel, $num),
                    ];
                }
            }
        }

        return $specs;
    }

    public static function seedForEvent(int $eventId, ?int $vip1Quota = null, ?int $vip2Quota = null): void
    {
        $specs = self::buildSeatSpecsForEvent($eventId, $vip1Quota, $vip2Quota);
        $existingCodes = array_flip(self::where('event_id', $eventId)->pluck('seat_code')->all());

        $inserts = [];
        $now = now();
        foreach ($specs as $spec) {
            if (isset($existingCodes[$spec['seat_code']])) {
                continue;
            }
            $inserts[] = [
                'event_id' => $eventId,
                'tier_code' => $spec['tier_code'],
                'row_label' => $spec['row_label'],
                'side' => $spec['side'],
                'seat_number' => $spec['seat_number'],
                'seat_code' => $spec['seat_code'],
                'status' => 'AVAILABLE',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($inserts)) {
            foreach (array_chunk($inserts, 200) as $chunk) {
                self::insert($chunk);
            }
        }
        self::forgetSeatMapCache($eventId);
    }

    public static function syncForEventQuota(int $eventId, ?int $vip1Quota = null, ?int $vip2Quota = null): void
    {
        $vip1Target = max(0, $vip1Quota ?? (int) (TicketTier::where('event_id', $eventId)->where('code', 'VIP1')->value('quota') ?? self::DEFAULT_VIP1_QUOTA));
        $vip2Target = max(0, $vip2Quota ?? (int) (TicketTier::where('event_id', $eventId)->where('code', 'VIP2')->value('quota') ?? self::DEFAULT_VIP2_QUOTA));

        $specs = self::buildSeatSpecsForEvent($eventId, $vip1Target, $vip2Target);
        $desiredCodes = [];
        foreach ($specs as $spec) {
            $desiredCodes[$spec['seat_code']] = true;
        }

        // Remove surplus unallocated AVAILABLE seats cleanly.
        self::where('event_id', $eventId)
            ->where('status', 'AVAILABLE')
            ->whereNull('held_by_order_id')
            ->whereNull('held_by_upgrade_id')
            ->whereNull('ticket_id')
            ->get()
            ->each(function (self $seat) use ($desiredCodes): void {
                if (! isset($desiredCodes[$seat->seat_code])) {
                    $seat->delete();
                }
            });

        $currentCounts = [
            'VIP1' => self::where('event_id', $eventId)->where('tier_code', 'VIP1')->count(),
            'VIP2' => self::where('event_id', $eventId)->where('tier_code', 'VIP2')->count(),
        ];
        $targets = ['VIP1' => $vip1Target, 'VIP2' => $vip2Target];
        $existingCodes = array_flip(self::where('event_id', $eventId)->pluck('seat_code')->all());

        $inserts = [];
        $now = now();
        foreach ($specs as $spec) {
            $tCode = $spec['tier_code'];
            if ($currentCounts[$tCode] >= $targets[$tCode]) {
                continue;
            }
            if (isset($existingCodes[$spec['seat_code']])) {
                continue;
            }
            $inserts[] = [
                'event_id' => $eventId,
                'tier_code' => $tCode,
                'row_label' => $spec['row_label'],
                'side' => $spec['side'],
                'seat_number' => $spec['seat_number'],
                'seat_code' => $spec['seat_code'],
                'status' => 'AVAILABLE',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $currentCounts[$tCode]++;
        }

        if (! empty($inserts)) {
            foreach (array_chunk($inserts, 200) as $chunk) {
                self::insert($chunk);
            }
        }
        self::forgetSeatMapCache($eventId);
    }

    /**
     * Format VIP1 / VIP2 seats + VVIP row skeleton for auditorium seat picker views.
     *
     * @return array<string, mixed>
     */
    public static function mapPayloadForEvent(int $eventId): array
    {
        $vipSeats = self::where('event_id', $eventId)
            ->orderBy('row_label')
            ->orderBy('seat_number')
            ->get(['id', 'tier_code', 'row_label', 'side', 'seat_number', 'seat_code', 'status']);

        if (! $vipSeats->contains('tier_code', 'VIP1') || ! $vipSeats->contains('tier_code', 'VIP2')) {
            self::syncForEventQuota($eventId);
            $vipSeats = self::where('event_id', $eventId)
                ->orderBy('row_label')
                ->orderBy('seat_number')
                ->get(['id', 'tier_code', 'row_label', 'side', 'seat_number', 'seat_code', 'status']);
        }

        $vvipSeats = VvipSeat::where('event_id', $eventId)
            ->orderBy('row_label')
            ->orderBy('seat_number')
            ->get(['id', 'row_label', 'side', 'seat_number', 'seat_code', 'status']);

        $vvipQuota = $vvipSeats->count();
        $vvipLayout = VvipSeat::buildInvertedTriangleLayout($vvipQuota > 0 ? $vvipQuota : VvipSeat::DEFAULT_TOTAL_SEATS);

        $vvipBuckets = [];
        foreach ($vvipSeats as $s) {
            $vvipBuckets[$s->row_label][$s->side][] = [
                'id' => $s->id,
                'seat_code' => $s->seat_code,
                'seat_number' => $s->seat_number,
                'status' => $s->status,
                'tier_code' => 'VVIP',
            ];
        }

        $vip1Buckets = [];
        $vip2Buckets = [];
        foreach ($vipSeats as $s) {
            $item = [
                'id' => $s->id,
                'seat_code' => $s->seat_code,
                'seat_number' => $s->seat_number,
                'status' => $s->status,
                'tier_code' => $s->tier_code,
            ];
            if ($s->tier_code === 'VIP1') {
                $vip1Buckets[$s->row_label][$s->side][] = $item;
            } elseif ($s->tier_code === 'VIP2') {
                $vip2Buckets[$s->row_label][$s->side][] = $item;
            }
        }

        $allFrontRowLabels = collect(array_keys($vvipLayout))
            ->merge(array_keys($vvipBuckets))
            ->merge(array_keys($vip1Buckets))
            ->unique()
            ->sort()
            ->values();

        $vip1Rows = [];
        foreach ($allFrontRowLabels as $rowLabel) {
            $rowKey = (string) $rowLabel;
            $vvipCounts = $vvipLayout[$rowKey] ?? ['LEFT' => 0, 'RIGHT' => 0];
            $vip1Rows[] = [
                'rowLabel' => $rowKey,
                'vvipLeft' => (int) ($vvipCounts['LEFT'] ?? 0),
                'vvipRight' => (int) ($vvipCounts['RIGHT'] ?? 0),
                'vvipLeftSeats' => $vvipBuckets[$rowKey]['LEFT'] ?? [],
                'vvipRightSeats' => $vvipBuckets[$rowKey]['RIGHT'] ?? [],
                'leftSeats' => $vip1Buckets[$rowKey]['LEFT'] ?? [],
                'rightSeats' => $vip1Buckets[$rowKey]['RIGHT'] ?? [],
            ];
        }

        ksort($vip2Buckets);
        $vip2Rows = [];
        foreach ($vip2Buckets as $rowLabel => $sides) {
            $vip2Rows[] = [
                'rowLabel' => (string) $rowLabel,
                'leftSeats' => $sides['LEFT'] ?? [],
                'rightSeats' => $sides['RIGHT'] ?? [],
            ];
        }

        return [
            'vip1Rows' => $vip1Rows,
            'vip2Rows' => $vip2Rows,
            'vvipTotal' => $vvipQuota,
        ];
    }

    /**
     * Serve seat map with a short cache window for high-concurrency public reads.
     *
     * @return array<string, mixed>
     */
    public static function cachedMapPayloadForEvent(int $eventId, int $ttlSeconds = 3): array
    {
        if (app()->runningUnitTests() || $ttlSeconds <= 0) {
            return self::mapPayloadForEvent($eventId);
        }

        return Cache::remember("galaksi:seat_map:{$eventId}", $ttlSeconds, fn () => self::mapPayloadForEvent($eventId));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function heldByOrder(): BelongsTo
    {
        return $this->belongsTo(TicketOrder::class, 'held_by_order_id');
    }

    public function heldByUpgrade(): BelongsTo
    {
        return $this->belongsTo(TicketUpgrade::class, 'held_by_upgrade_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
