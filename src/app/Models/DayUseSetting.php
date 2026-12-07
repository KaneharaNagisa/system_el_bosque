<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DayUseSetting extends Model
{
    protected $fillable = [
        'morning_ticket_count',
        'afternoon_ticket_count',
        'full_day_ticket_count',
        'ticket_unit_price',
    ];

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'morning_ticket_count' => 1,
            'afternoon_ticket_count' => 1,
            'full_day_ticket_count' => 2,
            'ticket_unit_price' => 2000,
        ]);
    }

    public function toFrontend(): array
    {
        return [
            'morningTicketCount' => $this->morning_ticket_count,
            'afternoonTicketCount' => $this->afternoon_ticket_count,
            'fullDayTicketCount' => $this->full_day_ticket_count,
            'ticketUnitPrice' => $this->ticket_unit_price,
        ];
    }
}
