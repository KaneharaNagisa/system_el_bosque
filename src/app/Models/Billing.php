<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Billing extends Model
{
    private const DEPOSIT_REFUND_AMOUNT = 10000;

    protected $fillable = [
        'billing_code',
        'billing_type',
        'user_id',
        'reservation_id',
        'amount',
        'ticket_count',
        'purchase_date',
        'breakdown',
        'status',
        'due_date',
        'paid_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'breakdown' => 'array',
            'purchase_date' => 'date',
            'due_date'  => 'date',
            'paid_at'   => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function applyPaymentStatus(string $status): void
    {
        $breakdown = $this->breakdown ?? [];
        $refundApplied = (bool) ($breakdown['depositRefunded'] ?? false);
        $refundAmount = (int) ($breakdown['depositRefundAmount'] ?? self::DEPOSIT_REFUND_AMOUNT);
        $amount = (int) $this->amount;

        $isDayUseTicket = $this->billing_type === 'day_use_ticket';

        if ($status === 'paid' && !$refundApplied && !$isDayUseTicket) {
            $breakdown['depositRefunded'] = true;
            $breakdown['depositRefundAmount'] = self::DEPOSIT_REFUND_AMOUNT;
            $amount = max(0, $amount - self::DEPOSIT_REFUND_AMOUNT);
        }

        if ($status !== 'paid' && $refundApplied && !$isDayUseTicket) {
            $breakdown['depositRefunded'] = null;
            $breakdown['depositRefundAmount'] = null;
            $amount += $refundAmount;
        }

        $this->update([
            'status' => $status,
            'paid_at' => $status === 'paid' ? now() : null,
            'breakdown' => $breakdown,
            'amount' => $amount,
        ]);
    }
}
