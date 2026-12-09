<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Availability extends Model
{
    protected $fillable = ['date', 'status', 'note', 'source', 'google_cleaning_backup'];

    protected $hidden = ['google_cleaning_backup'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'google_cleaning_backup' => 'array',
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

        if ($availability->source === 'google_calendar') {
            if (! $availability->google_cleaning_backup) {
                $availability->update(['google_cleaning_backup' => ['note' => null, 'source' => null]]);
            }
        } elseif ($availability->status === 'available' || ($includeClosed && $availability->status === 'closed')) {
            $availability->update(['status' => 'cleaning']);
        }
    }
}
