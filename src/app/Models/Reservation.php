<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function billing(): HasOne
    {
        return $this->hasOne(Billing::class);
    }
}
