<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DayUseReservation;
use App\Models\Reservation;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $monthStart = now()->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $stats = [
            'totalMembers'         => User::count(),
            'newMembersThisMonth'  => User::whereBetween('created_at', [$monthStart, $monthEnd])->count(),
            'activeMembers'        => User::where('status', 'active')->count(),
            'paidReservations'     => Reservation::whereHas('billing', fn($query) => $query->where('status', 'paid'))->count(),
            'reservationsThisMonth' => Reservation::whereDate('check_in', '<=', $monthEnd->toDateString())
                ->whereDate('check_out', '>', $monthStart->toDateString())
                ->count(),
        ];

        $recentReservations = Reservation::with('user')
            ->latest()
            ->take(5)
            ->get()
            ->map(fn($r) => [
                'id'         => 'RSV-' . str_pad($r->id, 3, '0', STR_PAD_LEFT),
                'memberName' => $r->user->nickname ?? '−',
                'checkIn'    => $r->check_in->format('Y-m-d'),
                'checkOut'   => $r->check_out->format('Y-m-d'),
                'guests'     => $r->guests,
                'status'     => $r->status,
                'payment'    => $r->billing?->status ?? 'unpaid',
            ]);

        $recentDayUseReservations = DayUseReservation::with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(5)
            ->get()
            ->map(fn($reservation) => [
                'id' => $reservation->reservation_code,
                'memberName' => $reservation->user?->nickname ?? '−',
                'useDate' => $reservation->use_date->format('Y-m-d'),
                'plan' => $reservation->plan,
                'status' => $reservation->status,
                'payment' => $reservation->payment_status,
            ]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'recentReservations' => $recentReservations,
            'recentDayUseReservations' => $recentDayUseReservations,
            'memberRegistrationPeriod' => [
                'from' => $monthStart->toDateString(),
                'to' => $monthEnd->toDateString(),
            ],
            'reservationStayPeriod' => [
                'from' => $monthStart->toDateString(),
                'to' => $monthEnd->toDateString(),
            ],
        ]);
    }
}
