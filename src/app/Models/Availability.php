<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Availability extends Model
{
    protected $fillable = ['date', 'status', 'note', 'source'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public static function markCleaning(Carbon $date, bool $includeClosed = false): void
    {
        $availability = static::query()
            ->whereDate('date', $date->toDateString())
            ->first();

        if (! $availability) {
            static::create([
                'date' => $date->toDateString(),
                'status' => 'cleaning',
            ]);

            return;
        }

        if ($availability->status === 'available' || ($includeClosed && $availability->status === 'closed')) {
            $availability->update(['status' => 'cleaning']);
        }
    }
}
