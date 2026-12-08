<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Maintenance extends Model
{
    protected $fillable = [
        'is_active',
        'maintenance_type',
        'start_time',
        'end_time',
        'reason',
        'message',
        'scope',
        'line_official_account',
        'alert_level',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'start_time' => 'datetime',
            'end_time' => 'datetime',
        ];
    }

    public function isCurrentlyUnderMaintenance(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        if ($this->maintenance_type === 'ongoing') {
            return true;
        }

        $now = now();
        return $this->start_time?->lte($now) && $now->lt($this->end_time);
    }

    public function isInScope(string $userType): bool
    {
        return match ($this->scope) {
            'all' => true,
            'accommodation' => $userType === 'accommodation',
            'dayuse' => $userType === 'dayuse',
            default => false,
        };
    }
}

