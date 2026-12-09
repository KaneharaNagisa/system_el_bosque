<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Reservation extends Model
{
    protected $fillable = [
        'reservation_code',
        'user_id',
        'check_in',
        'check_out',
        'guests',
        'has_pet',
        'pet_breed',
        'support_fee',
        'experiences',
        'status',
        'hold_expires_at',
        'hold_token',
        'google_calendar_event_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'check_in'     => 'date',
            'check_out'    => 'date',
            'support_fee'  => 'boolean',
            'experiences'  => 'array',
            'hold_expires_at' => 'datetime',
        ];
    }

    public function scopeBlocking(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->where('status', 'confirmed')
                ->orWhere(function (Builder $query) {
                    $query->where('status', 'pending')
                        ->where(function (Builder $query) {
                            $query->whereNull('hold_expires_at')
                                ->orWhere('hold_expires_at', '>', now());
                        });
                });
        });
    }

    public static function lockBooking(): void
    {
        DB::table('reservation_booking_locks')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    /** @return array{start: string, end: string} */
    public static function bookingPeriod(): array
    {
        $today = CarbonImmutable::today('Asia/Tokyo');

        return [
            'start' => $today->addDay()->toDateString(),
            'end' => $today->startOfMonth()->addMonths(6)->endOfMonth()->toDateString(),
        ];
    }

    public static function expireHolds(): int
    {
        return DB::transaction(function () {
            static::lockBooking();

            return static::query()
                ->where('status', 'pending')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '<=', now())
                ->update(['status' => 'cancelled']);
        });
    }

    /**
     * @return array<int, Carbon>
     */
    public static function cleaningDatesAfterCheckout(Carbon $checkout): array
    {
        if ($checkout->isMonday()) {
            return [$checkout->copy()->addDays(3)];
        }

        $date = $checkout->copy()->addDay();

        while (! $date->isSaturday() && ! $date->isSunday()) {
            if ($date->isMonday()) {
                return [$date];
            }

            $date->addDay();
        }

        $dates = [];
        while ($date->isSaturday() || $date->isSunday()) {
            $dates[] = $date->copy();
            $date->addDay();
        }

        if ($date->isMonday()) {
            $dates[] = $date;
        }

        return $dates;
    }

    /** @return Collection<int, string> */
    public static function activeCleaningHoldDates(?int $exceptId = null): Collection
    {
        return static::query()
            ->where('status', 'pending')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '>', now())
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->get(['id', 'check_out'])
            ->flatMap(fn (Reservation $reservation) => collect(static::cleaningDatesAfterCheckout($reservation->check_out))
                ->map(fn (Carbon $date) => $date->toDateString()))
            ->unique()
            ->values();
    }

    public static function hasCleaningHoldBetween(Carbon $start, Carbon $end, ?int $exceptId = null): bool
    {
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        return static::activeCleaningHoldDates($exceptId)
            ->contains(fn (string $date) => $date >= $startDate && $date <= $endDate);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function billing(): HasOne
    {
        return $this->hasOne(Billing::class);
    }
}
