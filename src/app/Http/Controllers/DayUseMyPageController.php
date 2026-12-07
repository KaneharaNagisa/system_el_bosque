<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DayUseMyPageController extends Controller
{
    public function show(Request $request): Response
    {
        $reservations = $request->user()
            ->dayUseReservations()
            ->latest('use_date')
            ->get()
            ->map(fn ($reservation) => [
                'id' => $reservation->reservation_code,
                'dbId' => $reservation->id,
                'useDate' => $reservation->use_date->format('Y-m-d'),
                'plan' => $reservation->plan,
                'planLabel' => match ($reservation->plan) {
                    'morning' => '午前 9:00〜12:00',
                    'afternoon' => '午後 13:00〜16:00',
                    'full_day' => '1日 9:00〜16:00',
                    default => $reservation->plan,
                },
                'status' => $reservation->status,
                'statusLabel' => match ($reservation->status) {
                    'confirmed' => '予約確定',
                    'cancelled' => 'キャンセル済',
                    default => '確認中',
                },
                'canCancel' => $reservation->status === 'confirmed'
                    && now()->lte($reservation->created_at->copy()->addHours(2)),
                'cancelDeadline' => $reservation->created_at
                    ->copy()
                    ->setTimezone('Asia/Tokyo')
                    ->addHours(2)
                    ->format('Y-m-d H:i'),
                'cancelFeeWarning' => $reservation->status === 'confirmed'
                    && now()->gte($reservation->created_at->copy()->addHour()),
            ])
            ->values();

        return Inertia::render('Public/Page', [
            'page' => 'dayuse-mypage',
            'reservations' => $reservations,
        ]);
    }
}
