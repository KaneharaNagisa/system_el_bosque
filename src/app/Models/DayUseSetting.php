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
        'winter_start_month',
        'winter_end_month',
    ];

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'morning_ticket_count' => 1,
            'afternoon_ticket_count' => 1,
            'full_day_ticket_count' => 2,
            'ticket_unit_price' => 2000,
            'winter_start_month' => 12,
            'winter_end_month' => 3,
        ]);
    }

    public function toFrontend(): array
    {
        return [
            'morningTicketCount' => $this->morning_ticket_count,
            'afternoonTicketCount' => $this->afternoon_ticket_count,
            'fullDayTicketCount' => $this->full_day_ticket_count,
            'ticketUnitPrice' => $this->ticket_unit_price,
            'winterStartMonth' => $this->winter_start_month,
            'winterEndMonth' => $this->winter_end_month,
        ];
    }

    public function isWinterMonth(int $month): bool
    {
        return $this->winter_start_month <= $this->winter_end_month
            ? $month >= $this->winter_start_month && $month <= $this->winter_end_month
            : $month >= $this->winter_start_month || $month <= $this->winter_end_month;
    }
}
