<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if (config('app.env') !== 'production') {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = Auth::guard($request->is('dayuse*') ? 'dayuse' : 'web')->user();

        return array_merge(parent::share($request), [
            'isTestEnvironment' => config('app.env') !== 'production',
            'kpiEnabled' => config('app.kpi_enabled'),
            'dayUseEnabled' => config('app.dayuse_enabled'),
            'auth' => [
                'admin' => $request->session()->get('admin_user'),
                'user' => fn () => $user ? [
                    'nickname' => $user->nickname ?? '',
                    'email' => $user->email,
                    'phone' => $user->phone ?? '',
                    'prefecture' => $user->prefecture ?? '',
                    'city' => $user->city ?? '',
                    'familyBirthYears' => $user->family_birth_years ?? [],
                    'birthDate' => $user->birth_date?->format('Y-m-d') ?? '',
                    'hasPet' => $user->has_pet ?? 'none',
                    'petBreed' => $user->pet_breed ?? '',
                    'petBreed2' => $user->pet_breed2 ?? '',
                    'hasFamily' => $user->family_type ?? '',
                    'concerns' => $user->concerns ?? '',
                    'howFound' => $user->how_found ?? '',
                    'expectations' => $user->expectations ?? '',
                ] : null,
            ],
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'reservationCode' => fn () => $request->session()->get('reservationCode'),
                'reservationHoldId' => fn () => $request->session()->get('reservationHoldId'),
                'reservationHoldToken' => fn () => $request->session()->get('reservationHoldToken'),
                'reservationHoldExpiresAt' => fn () => $request->session()->get('reservationHoldExpiresAt'),
                'reservationComplete' => fn () => $request->session()->get('reservationComplete'),
            ],
        ]);
    }
}
