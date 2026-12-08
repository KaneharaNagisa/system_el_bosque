<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DayUseReservation extends Model
{
    protected $fillable = [
        'reservation_code',
        'user_id',
        'guest_name',
        'guest_phone',
        'use_date',
        'plan',
        'status',
        'payment_status',
        'google_calendar_event_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'use_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
