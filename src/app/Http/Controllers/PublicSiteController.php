<?php

namespace App\Http\Controllers;

use App\Models\Availability;
use App\Models\Contact;
use App\Models\DayUseReservation;
use App\Models\DayUseSetting;
use App\Models\Experience;
use App\Models\FacilityGalleryItem;
use App\Models\Faq;
use App\Models\ImageAsset;
use App\Models\Maintenance;
use App\Models\NearbyInformationItem;
use App\Models\News;
use App\Models\Page;
use App\Models\PricingSetting;
use App\Models\Reservation;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PublicSiteController extends Controller
{
    public function show(string $page, array $props = []): Response
    {
        $fixedPage = $this->fixedPage($page);

        if (in_array($page, ['terms', 'privacy', 'dayuse-terms'], true) && $fixedPage === null) {
            abort(404);
        }

        $usesPricing = in_array($page, [
            'home',
            'about',
            'pricing',
            'reservation',
            'reservation-detail',
            'reservation-confirm',
        ], true);

        $images = ImageAsset::query()->get()->keyBy('key');

        $maintenance = $this->getMaintenance($page);
        $japanNow = now('Asia/Tokyo');
        $japanToday = $japanNow->copy()->startOfDay();
        $japanDate = $japanToday->toDateString();

        return Inertia::render('Public/Page', [
            'page' => $page,
            'isTestEnvironment' => config('app.env') !== 'production',
            'maintenance' => $maintenance,
            'news' => $this->news($page),
            'experiences' => $this->experiences($page),
            'faqs' => $this->faqs($page),
            'onsenFacilities' => $page === 'area' ? $this->nearbyItems('onsen') : [],
            'nearbySpots' => $page === 'area' ? $this->nearbyItems('spot') : [],
            'availability' => $this->availability($page),
            'bookingPeriod' => $page === 'reservation' ? Reservation::bookingPeriod() : null,
            'fixedPage' => $fixedPage,
            'pricingSetting' => $usesPricing ? PricingSetting::current()->toFrontend() : null,
            'dayUseIsLodgingBooked' => in_array($page, ['dayuse', 'dayuse-reservation'], true) && Reservation::query()
                ->blocking()
                ->whereDate('check_in', '<=', $japanDate)
                ->whereDate('check_out', '>=', $japanDate)
                ->exists() || (in_array($page, ['dayuse', 'dayuse-reservation'], true)
                    && Reservation::hasCleaningHoldBetween($japanToday, $japanToday)),
            'dayUseIsBooked' => in_array($page, ['dayuse', 'dayuse-reservation'], true) && DayUseReservation::query()
                ->where('status', 'confirmed')
                ->whereDate('use_date', $japanDate)
                ->exists(),
            'dayUseAfternoonOnly' => in_array($page, ['dayuse', 'dayuse-reservation'], true)
                && $japanNow->lt($japanToday->copy()->setTime(13, 0))
                && DayUseReservation::query()
                    ->where('status', 'cancelled')
                    ->where('plan', 'morning')
                    ->whereDate('use_date', $japanDate)
                    ->exists(),
            'dayUseAfterCancellationClosed' => in_array($page, ['dayuse', 'dayuse-reservation'], true)
                && $japanNow->gte($japanToday->copy()->setTime(13, 0))
                && DayUseReservation::query()
                    ->where('status', 'cancelled')
                    ->whereDate('use_date', $japanDate)
                    ->exists(),
            'dayUseSetting' => in_array($page, ['dayuse', 'dayuse-reservation'], true)
                ? DayUseSetting::current()->toFrontend()
                : null,
            'images' => $images->mapWithKeys(function (ImageAsset $image) {
                $variants = $image->variants ?? [];

                return [$image->key => [
                    'url' => asset('storage/'.$image->path),
                    'srcSet' => collect($variants)
                        ->map(fn (string $path, string $width) => asset('storage/'.$path).' '.$width.'w')
                        ->implode(', ') ?: null,
                    'sizes' => '(max-width: 640px) 100vw, (max-width: 1024px) 80vw, 1440px',
                ]];
            })->all(),
            'facilityGallery' => $page === 'about'
                ? FacilityGalleryItem::query()->orderBy('sort_order')->orderBy('id')->get()->map(function (FacilityGalleryItem $item) use ($images) {
                    $fallback = $item->fallback_key ? $images->get($item->fallback_key) : null;
                    $path = $item->image_path ?? $fallback?->path;
                    $variants = $item->image_path ? $item->variants ?? [] : $fallback?->variants ?? [];

                    return [
                        'id' => $item->id,
                        'title' => $item->title,
                        'sortOrder' => $item->sort_order,
                        'fallbackKey' => $item->fallback_key,
                        'url' => $path ? asset('storage/'.$path) : null,
                        'srcSet' => collect($variants)
                            ->map(fn (string $variantPath, string $width) => asset('storage/'.$variantPath).' '.$width.'w')
                            ->implode(', ') ?: null,
                        'sizes' => $path ? '(max-width: 640px) 100vw, (max-width: 1024px) 80vw, 1440px' : null,
                    ];
                })->values()->all()
                : [],
            ...$props,
        ]);
    }

    public function contact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'category' => ['required', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'name.required' => 'お名前を入力してください。',
            'name.string' => 'お名前は文字で入力してください。',
            'name.max' => 'お名前は255文字以内で入力してください。',
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => 'メールアドレスは有効な形式で入力してください。',
            'email.max' => 'メールアドレスは255文字以内で入力してください。',
            'phone.string' => '電話番号は文字で入力してください。',
            'phone.max' => '電話番号は50文字以内で入力してください。',
            'category.required' => 'お問い合わせの種類を選択してください。',
            'category.string' => 'お問い合わせの種類は文字で入力してください。',
            'category.max' => 'お問い合わせの種類は100文字以内で入力してください。',
            'message.required' => 'お問い合わせの内容を入力してください。',
            'message.string' => 'お問い合わせの内容は文字で入力してください。',
            'message.max' => 'お問い合わせの内容は5000文字以内で入力してください。',
        ]);

        Contact::create([
            ...$validated,
            'subject' => 'Webサイトからのお問い合わせ',
            'status' => 'unread',
        ]);

        return back();
    }

    private function news(string $page): array
    {
        if (! in_array($page, ['home', 'mypage', 'news', 'dayuse'], true)) {
            return [];
        }

        $query = News::query()
            ->where('status', 'published')
            ->whereDate('publish_date', '<=', today());

        if ($page === 'dayuse') {
            $query->where('is_day_use_target', true);
        } elseif ($page !== 'news') {
            $target = $page === 'home' ? 'top' : 'mypage';
            $query->whereIn('target', [$target, 'both']);
        } elseif (! Auth::check()) {
            $query->whereIn('target', ['top', 'both']);
        }

        return $query->latest('publish_date')->get()->toArray();
    }

    private function experiences(string $page): array
    {
        if (! in_array($page, ['pricing', 'experiences', 'reservation-detail', 'reservation-confirm'], true)) {
            return [];
        }

        return Experience::query()
            ->where('is_active', true)
            ->when(
                in_array($page, ['reservation-detail', 'reservation-confirm'], true),
                fn ($query) => $query->where('requires_reservation', true)
            )
            ->orderBy('sort_order')
            ->orderByDesc('popularity')
            ->get()
            ->map(fn (Experience $experience) => [
                'id' => $experience->id,
                'name' => $experience->name,
                'description' => $experience->description,
                'price' => $experience->price,
                'priceNote' => $experience->price_note,
                'pricingType' => $experience->pricing_type ?? 'per_group',
                'duration' => $experience->duration,
                'recommendedPeople' => $experience->recommended_people,
                'season' => $experience->season,
                'seasonTag' => $experience->season_tag,
                'period' => $experience->period,
                'periodStart' => $experience->period_start,
                'periodEnd' => $experience->period_end,
                'requiresReservation' => $experience->requires_reservation,
                'points' => $experience->points ?? [],
                'notes' => $experience->notes,
                'image' => $experience->image,
            ])
            ->all();
    }

    private function faqs(string $page): array
    {
        if ($page !== 'faq') {
            return [];
        }

        return Faq::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->toArray();
    }

    private function nearbyItems(string $type): array
    {
        return NearbyInformationItem::query()
            ->where('type', $type)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (NearbyInformationItem $item) {
                $variants = $item->variants ?? [];
                $imageUrl = $item->image_path
                    ? asset('storage/'.$item->image_path)
                    : null;

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'subtitle' => $item->subtitle,
                    'category' => $item->category,
                    'distance' => $item->distance,
                    'description' => $item->description,
                    'operatingHours' => $item->operating_hours,
                    'price' => $item->price,
                    'closedDays' => $item->closed_days,
                    'websiteUrl' => $item->website_url,
                    'icon' => $item->icon,
                    'imageUrl' => $imageUrl,
                    'imageSrcSet' => collect($variants)
                        ->map(fn (string $path, string $width) => asset('storage/'.$path).' '.$width.'w')
                        ->implode(', ') ?: null,
                    'imageSizes' => $imageUrl
                        ? '(max-width: 640px) 100vw, (max-width: 1024px) 80vw, 1440px'
                        : null,
                ];
            })
            ->all();
    }

    private function fixedPage(string $page): ?array
    {
        if (! in_array($page, ['terms', 'privacy', 'dayuse-terms'], true)) {
            return null;
        }

        return Page::query()
            ->where('slug', $page)
            ->where('status', 'published')
            ->first(['title', 'content'])
            ?->only(['title', 'content']);
    }

    private function availability(string $page): array
    {
        if ($page !== 'reservation') {
            return [];
        }

        $availability = Availability::query()
            ->whereDate('date', '>=', today())
            ->orderBy('date')
            ->get()
            ->mapWithKeys(fn (Availability $availability) => [
                $availability->date->toDateString() => $availability->toArray(),
            ]);

        Reservation::query()
            ->blocking()
            ->whereDate('check_out', '>=', today())
            ->get()
            ->each(function (Reservation $reservation) use ($availability) {
                foreach (CarbonPeriod::create($reservation->check_in, $reservation->check_out) as $date) {
                    $dateString = $date->format('Y-m-d');
                    $availability[$dateString] = [
                        'id' => $availability[$dateString]['id'] ?? null,
                        'date' => $dateString,
                        'status' => 'booked',
                        'note' => '予約済み',
                        'source' => 'reservation',
                        'created_at' => $availability[$dateString]['created_at'] ?? null,
                        'updated_at' => $availability[$dateString]['updated_at'] ?? null,
                    ];
                }
            });

        Reservation::activeCleaningHoldDates()
            ->each(function (string $date) use ($availability) {
                if (! isset($availability[$date]) || $availability[$date]['status'] === 'available') {
                    $availability[$date] = [
                        'id' => $availability[$date]['id'] ?? null,
                        'date' => $date,
                        'status' => 'cleaning',
                        'note' => '清掃準備中',
                        'source' => 'reservation_hold',
                        'created_at' => $availability[$date]['created_at'] ?? null,
                        'updated_at' => $availability[$date]['updated_at'] ?? null,
                    ];
                }
            });

        DayUseReservation::query()
            ->where('status', 'confirmed')
            ->whereDate('use_date', '>=', today())
            ->get()
            ->each(function (DayUseReservation $reservation) use ($availability) {
                $dateString = $reservation->use_date->toDateString();
                $availability[$dateString] = [
                    'id' => $availability[$dateString]['id'] ?? null,
                    'date' => $dateString,
                    'status' => 'booked',
                    'note' => '時間貸し予約済み',
                    'source' => 'day_use_reservation',
                    'created_at' => $availability[$dateString]['created_at'] ?? null,
                    'updated_at' => $availability[$dateString]['updated_at'] ?? null,
                ];
            });

        return $availability
            ->sortKeys()
            ->values()
            ->toArray();
    }

    private function getMaintenance(string $page): ?array
    {
        $maintenance = Maintenance::first();

        if (!$maintenance || !$maintenance->is_active || !$maintenance->isCurrentlyUnderMaintenance()) {
            return null;
        }

        // 時間貸し関連ページを判定
        $isDayUsePage = in_array($page, ['dayuse', 'dayuse-reservation', 'dayuse-login', 'dayuse-register', 'dayuse-mypage', 'dayuse-terms'], true);

        // スコープに基づいてメンテナンス画面を表示するか判定
        $shouldShow = $maintenance->scope === 'all';
        
        if (!$shouldShow && $maintenance->scope === 'accommodation' && !$isDayUsePage) {
            // 「宿泊のみ」：時間貸しページ以外すべて（ホーム含む）でメンテナンス画面表示
            $shouldShow = true;
        }
        
        if (!$shouldShow && $maintenance->scope === 'dayuse' && $isDayUsePage) {
            // 「時間貸しのみ」：時間貸しページのみメンテナンス画面表示
            $shouldShow = true;
        }

        if (!$shouldShow) {
            return null;
        }

        return [
            'isActive' => true,
            'maintenanceType' => $maintenance->maintenance_type,
            'startTime' => $maintenance->start_time?->format('Y-m-d H:i'),
            'endTime' => $maintenance->end_time?->format('Y-m-d H:i'),
            'reason' => $maintenance->reason,
            'message' => $maintenance->message,
            'scope' => $maintenance->scope,
            'lineOfficialAccount' => $maintenance->line_official_account,
            'alertLevel' => $maintenance->alert_level,
        ];
    }
}

