<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VvipSeat extends Model
{
    public const DEFAULT_TOTAL_SEATS = 200;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'held_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $seat) => VipSeat::forgetSeatMapCache($seat->event_id));
        static::deleted(fn (self $seat) => VipSeat::forgetSeatMapCache($seat->event_id));
    }

    public static function totalSeatsCount(?int $eventId = null): int
    {
        if ($eventId !== null) {
            $tierQuota = TicketTier::where('event_id', $eventId)->where('code', 'VVIP')->value('quota');
            if ($tierQuota !== null) {
                return max(0, (int) $tierQuota);
            }
        }

        return self::DEFAULT_TOTAL_SEATS;
    }

    /**
     * Build symmetrical per-row counts for one wing (LEFT or RIGHT) forming an
     * inverted triangle anchored at full front rows (A..C) and tapering cleanly
     * down to D..F (leaving rear rows G..J dedicated to VIP 1).
     * Always uses even seat counts per side with at least 4 seats on the back row
     * whenever total seats allow, so couples sitting together are never odd-paired.
     *
     * @return array<int, int>
     */
    public static function buildSideCounts(int $sideTotal, int $maxRowWidth = 22): array
    {
        if ($sideTotal <= 0) {
            return [];
        }

        if ($sideTotal < 8) {
            return [$sideTotal];
        }

        $oddAdjustment = $sideTotal % 2;
        $pairsTotal = intdiv($sideTotal, 2);
        $maxPairs = max(4, intdiv(max(8, $maxRowWidth - ($maxRowWidth % 2)), 2));
        $minPairs = $pairsTotal >= 4 ? 2 : 1; // At least 4 seats on the back row when >= 8 seats/side

        // When total VVIP fits 200+ (e.g. 100/side): occupy full front rows (A..C = 22/side)
        // and taper over 3 rows (D=16, E=12, F=6), keeping rows G..J 100% available for VIP 1.
        if ($pairsTotal >= 34) {
            $taperRows = 3;
            $fullRows = intdiv($pairsTotal - 17, $maxPairs);
            $remPairs = $pairsTotal - ($fullRows * $maxPairs);

            $countsInPairs = array_fill(0, $fullRows, $maxPairs);
            $taperCounts = array_fill(0, $taperRows, $minPairs);
            $extraTaper = max(0, $remPairs - ($taperRows * $minPairs));

            if ($extraTaper > 0) {
                $weights = [5, 3, 1];
                $weightSum = array_sum($weights);
                $maxTaperRow = $maxPairs - 1;
                $added = [];
                $fractionals = [];

                for ($i = 0; $i < $taperRows; $i++) {
                    $exact = ($weights[$i] * $extraTaper) / $weightSum;
                    $floored = min($maxTaperRow - $taperCounts[$i], (int) floor($exact));
                    $added[$i] = $floored;
                    $fractionals[] = ['idx' => $i, 'frac' => $exact - $floored];
                }

                usort($fractionals, fn ($a, $b) => $b['frac'] <=> $a['frac'] ?: $a['idx'] <=> $b['idx']);
                $leftover = $extraTaper - array_sum($added);
                for ($k = 0; $k < $leftover; $k++) {
                    foreach ($fractionals as $item) {
                        $idx = $item['idx'];
                        if ($maxTaperRow > $taperCounts[$idx] + $added[$idx]) {
                            $added[$idx]++;
                            break;
                        }
                    }
                }

                for ($i = 0; $i < $taperRows; $i++) {
                    $taperCounts[$i] += $added[$i];
                }
                rsort($taperCounts);
            }

            $countsInPairs = array_merge($countsInPairs, $taperCounts);
        } else {
            $rowsCount = (int) round(sqrt($pairsTotal * 2));
            $rowsCount = max(2, min(6, $rowsCount, intdiv($pairsTotal, $minPairs)));

            $countsInPairs = array_fill(0, $rowsCount, $minPairs);
            $remPairs = $pairsTotal - ($rowsCount * $minPairs);

            if ($remPairs > 0 && $rowsCount > 1) {
                $weights = [];
                for ($i = 0; $i < $rowsCount; $i++) {
                    $weights[] = $rowsCount - 1 - $i;
                }
                $weightSum = array_sum($weights);

                $exactExtras = [];
                $fractionals = [];
                $added = 0;
                for ($i = 0; $i < $rowsCount; $i++) {
                    $exact = $weightSum > 0 ? ($weights[$i] * $remPairs) / $weightSum : 0.0;
                    $floored = min($maxPairs - $countsInPairs[$i], (int) floor($exact));
                    $exactExtras[$i] = $floored;
                    $added += $floored;
                    $fractionals[] = ['idx' => $i, 'frac' => $exact - $floored];
                }

                usort($fractionals, fn ($a, $b) => $b['frac'] <=> $a['frac'] ?: $a['idx'] <=> $b['idx']);
                $leftover = $remPairs - $added;
                while ($leftover > 0) {
                    $progressed = false;
                    foreach ($fractionals as $item) {
                        if ($leftover <= 0) {
                            break;
                        }
                        $idx = $item['idx'];
                        if ($maxPairs > $countsInPairs[$idx] + $exactExtras[$idx]) {
                            $exactExtras[$idx]++;
                            $leftover--;
                            $progressed = true;
                        }
                    }
                    if (! $progressed) {
                        break;
                    }
                }

                for ($i = 0; $i < $rowsCount; $i++) {
                    $countsInPairs[$i] += $exactExtras[$i];
                }
                rsort($countsInPairs);
            }
        }

        $counts = array_map(fn (int $p): int => $p * 2, $countsInPairs);
        if ($oddAdjustment > 0) {
            $counts[0] += $oddAdjustment;
        }

        return $counts;
    }

    /**
     * Build the full inverted-triangle row layout ['A' => ['LEFT' => n, 'RIGHT' => n], ...] for $totalSeats.
     *
     * @return array<string, array{LEFT: int, RIGHT: int}>
     */
    public static function buildInvertedTriangleLayout(int $totalSeats = self::DEFAULT_TOTAL_SEATS): array
    {
        if ($totalSeats <= 0) {
            return [];
        }

        $leftTotal = (int) ceil($totalSeats / 2);
        $rightTotal = (int) floor($totalSeats / 2);

        $leftCounts = self::buildSideCounts($leftTotal);
        $rightCounts = self::buildSideCounts($rightTotal);
        $maxRows = max(count($leftCounts), count($rightCounts));

        $layout = [];
        for ($i = 0; $i < $maxRows; $i++) {
            $rowLabel = chr(65 + $i);
            $layout[$rowLabel] = [
                'LEFT' => $leftCounts[$i] ?? 0,
                'RIGHT' => $rightCounts[$i] ?? 0,
            ];
        }

        return $layout;
    }

    public static function seedForEvent(int $eventId, ?int $totalSeats = null): void
    {
        $targetTotal = $totalSeats ?? self::totalSeatsCount($eventId);
        $layout = self::buildInvertedTriangleLayout($targetTotal);

        foreach ($layout as $rowLabel => $sideCounts) {
            foreach (['LEFT' => 'L', 'RIGHT' => 'R'] as $side => $sideCode) {
                $limit = $sideCounts[$side] ?? 0;
                for ($num = 1; $num <= $limit; $num++) {
                    $seatCode = sprintf('%s-%s%02d', $rowLabel, $sideCode, $num);
                    self::firstOrCreate(
                        ['event_id' => $eventId, 'seat_code' => $seatCode],
                        [
                            'row_label' => $rowLabel,
                            'side' => $side,
                            'seat_number' => $num,
                            'status' => 'AVAILABLE',
                        ]
                    );
                }
            }
        }
    }

    public static function syncForEventQuota(int $eventId, ?int $targetTotal = null): void
    {
        $target = max(0, $targetTotal ?? self::totalSeatsCount($eventId));
        $layout = self::buildInvertedTriangleLayout($target);

        $desiredSeats = [];
        $desiredCodes = [];
        foreach ($layout as $rowLabel => $sideCounts) {
            foreach (['LEFT' => 'L', 'RIGHT' => 'R'] as $side => $sideCode) {
                $limit = $sideCounts[$side] ?? 0;
                for ($num = 1; $num <= $limit; $num++) {
                    $code = sprintf('%s-%s%02d', $rowLabel, $sideCode, $num);
                    $desiredCodes[$code] = true;
                    $desiredSeats[] = [
                        'row_label' => $rowLabel,
                        'side' => $side,
                        'seat_number' => $num,
                        'seat_code' => $code,
                    ];
                }
            }
        }

        self::where('event_id', $eventId)
            ->where('status', 'AVAILABLE')
            ->whereNull('held_by_order_id')
            ->whereNull('ticket_id')
            ->get()
            ->each(function (self $seat) use ($desiredCodes): void {
                if (! isset($desiredCodes[$seat->seat_code])) {
                    $seat->delete();
                }
            });

        $currentCount = self::where('event_id', $eventId)->count();
        $existingCodes = array_flip(
            self::where('event_id', $eventId)->pluck('seat_code')->all()
        );

        foreach ($desiredSeats as $spec) {
            if ($currentCount >= $target) {
                break;
            }
            if (isset($existingCodes[$spec['seat_code']])) {
                continue;
            }
            self::create([
                'event_id' => $eventId,
                'seat_code' => $spec['seat_code'],
                'row_label' => $spec['row_label'],
                'side' => $spec['side'],
                'seat_number' => $spec['seat_number'],
                'status' => 'AVAILABLE',
            ]);
            $currentCount++;
        }
    }

    public static function syncEventToInvertedTriangle(int $eventId): void
    {
        self::syncForEventQuota($eventId);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function heldByOrder(): BelongsTo
    {
        return $this->belongsTo(TicketOrder::class, 'held_by_order_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
