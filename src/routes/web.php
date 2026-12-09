<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\AvailabilityController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\CancelPolicyController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DayUseReservationController;
use App\Http\Controllers\Admin\DayUseSettingController;
use App\Http\Controllers\Admin\ExperienceController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\ImageAssetController;
use App\Http\Controllers\Admin\KpiController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\ManualController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\NearbyInformationController;
use App\Http\Controllers\Admin\NewsController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PriceAdjustmentController;
use App\Http\Controllers\Admin\PricingSettingController;
use App\Http\Controllers\Admin\ReservationController;
use App\Http\Controllers\DayUseMyPageController;
use App\Http\Controllers\DayUseReservationController as MemberDayUseReservationController;
use App\Http\Controllers\MemberAuthController;
use App\Http\Controllers\MemberReservationController;
use App\Http\Controllers\MyPageController;
use App\Http\Controllers\PublicSiteController;
use App\Models\PendingRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', function () {
    $content = config('app.env') === 'production'
        ? "User-agent: *\nDisallow:\n"
        : "User-agent: *\nDisallow: /\n";

    return response($content, 200, ['Content-Type' => 'text/plain']);
});

Route::get('/', fn () => app(PublicSiteController::class)->show('home'));
Route::get('/about', fn () => app(PublicSiteController::class)->show('about'));
Route::get('/pricing', fn () => app(PublicSiteController::class)->show('pricing'));
Route::get('/experiences', fn () => app(PublicSiteController::class)->show('experiences'));
Route::get('/area', fn () => app(PublicSiteController::class)->show('area'));
Route::get('/faq', fn () => app(PublicSiteController::class)->show('faq'));
Route::get('/news', fn () => app(PublicSiteController::class)->show('news'));
Route::get('/terms', fn () => app(PublicSiteController::class)->show('terms'));
Route::get('/privacy', fn () => app(PublicSiteController::class)->show('privacy'));
Route::get('/reservation', fn () => app(PublicSiteController::class)->show('reservation'));
Route::get('/login', fn () => auth('web')->check()
    ? redirect('/mypage')
    : app(PublicSiteController::class)->show('login'))->name('login');
Route::post('/login', [MemberAuthController::class, 'login'])->name('login.store');
Route::get('/register', fn (Request $request) => app(PublicSiteController::class)->show('register', [
    'registration' => [
        'email' => $request->session()->get('pending_registration_id')
            ? PendingRegistration::find($request->session()->get('pending_registration_id'))?->email
            : null,
    ],
]))->name('register');
Route::post('/register/email', [MemberAuthController::class, 'sendRegistrationEmail'])->name('register.email');
Route::get('/register/verify/{pendingRegistration}/{token}', [MemberAuthController::class, 'verifyRegistrationEmail'])->name('register.verify');
Route::post('/register', [MemberAuthController::class, 'register'])->name('register.store');
Route::get('/contact', fn () => app(PublicSiteController::class)->show('contact'));
if (config('app.dayuse_enabled')) {
    Route::get('/dayuse', fn () => app(PublicSiteController::class)->show('dayuse'));
}
Route::post('/contact', [PublicSiteController::class, 'contact'])->name('contact.store');
Route::get('/password-reset', fn () => app(PublicSiteController::class)->show('password-reset'));

if (config('app.dayuse_enabled')) {
    Route::prefix('dayuse')->name('dayuse.')->group(function () {
        Route::get('/terms', fn () => app(PublicSiteController::class)->show('dayuse-terms'))->name('terms');
        Route::get('/login', fn () => auth('dayuse')->check()
            ? redirect('/dayuse/mypage')
            : app(PublicSiteController::class)->show('dayuse-login'))->name('login');
        Route::post('/login', [MemberAuthController::class, 'login'])->name('login.store');
        Route::get('/register', fn (Request $request) => app(PublicSiteController::class)->show('dayuse-register', [
            'registration' => [
                'email' => $request->session()->get('dayuse_pending_registration_id')
                    ? PendingRegistration::find($request->session()->get('dayuse_pending_registration_id'))?->email
                    : null,
            ],
        ]))->name('register');
        Route::post('/register/email', [MemberAuthController::class, 'sendRegistrationEmail'])->name('register.email');
        Route::get('/register/verify/{pendingRegistration}/{token}', [MemberAuthController::class, 'verifyRegistrationEmail'])->name('register.verify');
        Route::post('/register', [MemberAuthController::class, 'register'])->name('register.store');

        Route::middleware('dayuse.auth')->group(function () {
            Route::get('/mypage', [DayUseMyPageController::class, 'show'])->name('mypage');
            Route::get('/reservation', fn (Request $request) => app(PublicSiteController::class)->show('dayuse-reservation', [
                'reservationPlan' => match ($request->string('plan')->toString()) {
                    'morning' => 'morning',
                    'afternoon' => 'afternoon',
                    'full_day' => 'full_day',
                    default => abort(404),
                },
            ]))->name('reservation');
            Route::post('/reservations', [MemberDayUseReservationController::class, 'store'])->name('reservations.store');
            Route::delete('/reservations/{reservation}', [MemberDayUseReservationController::class, 'cancel'])->name('reservations.cancel');
            Route::post('/logout', [MemberAuthController::class, 'logout'])->name('logout');
            Route::patch('/mypage', [MyPageController::class, 'update'])->name('mypage.update');
            Route::patch('/mypage/password', [MyPageController::class, 'password'])->name('mypage.password');
            Route::delete('/mypage', [MyPageController::class, 'destroy'])->name('mypage.destroy');
        });
    });
}

Route::middleware('auth')->group(function () {
    Route::post('/logout', [MemberAuthController::class, 'logout'])->name('logout');
    Route::get('/mypage', [MyPageController::class, 'show'])->name('mypage');
    Route::get('/reservation-history', [MyPageController::class, 'history'])->name('reservation-history');
    Route::patch('/mypage', [MyPageController::class, 'update'])->name('mypage.update');
    Route::patch('/mypage/password', [MyPageController::class, 'password'])->name('mypage.password');
    Route::delete('/mypage', [MyPageController::class, 'destroy'])->name('mypage.destroy');
    Route::get('/reservation/detail', fn () => app(PublicSiteController::class)->show('reservation-detail'));
    Route::get('/reservation/confirm', fn () => app(PublicSiteController::class)->show('reservation-confirm'));
    Route::get('/reservation/complete', fn () => app(PublicSiteController::class)->show('reservation-complete'));
    Route::post('/reservations', [MemberReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservations/{reservation}/confirmation', [MemberReservationController::class, 'confirmation'])->name('reservations.confirmation');
    Route::patch('/reservations/{reservation}/confirm', [MemberReservationController::class, 'confirm'])->name('reservations.confirm');
    Route::delete('/reservations/{reservation}/cancel', [MemberReservationController::class, 'cancel'])->name('reservations.cancel');
});

// ─────────────────────────────────────────────
//  Admin routes
// ─────────────────────────────────────────────
Route::prefix('admin')->name('admin.')->group(function () {

    // 認証不要
    Route::get('/', function (Request $request) {
        return $request->session()->has('admin_user')
            ? redirect()->route('admin.dashboard')
            : app(AuthController::class)->showLogin();
    })->name('root');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // 認証必要
    Route::middleware('admin.auth')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        if (config('app.kpi_enabled')) {
            Route::get('/kpi', [KpiController::class, 'index'])->name('kpi');
        }

        // 会員管理
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::post('/members', [MemberController::class, 'store'])->name('members.store');
        Route::patch('/members/{id}', [MemberController::class, 'update'])->name('members.update');
        Route::patch('/members/{id}/password', [MemberController::class, 'updatePassword'])->name('members.password');
        Route::delete('/members/{id}', [MemberController::class, 'destroy'])->name('members.destroy');

        // 予約管理
        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::patch('/reservations/{id}', [ReservationController::class, 'update'])->name('reservations.update');
        Route::patch('/reservations/{id}/payment', [ReservationController::class, 'updatePayment'])->name('reservations.payment');
        Route::patch('/reservations/{id}/experiences', [ReservationController::class, 'updateExperiences'])->name('reservations.experiences');
        Route::patch('/reservations/{id}/support', [ReservationController::class, 'updateSupport'])->name('reservations.support');
        Route::patch('/reservations/{id}/adjustment', [ReservationController::class, 'updateAdjustment'])->name('reservations.adjustment');

        if (config('app.dayuse_enabled')) {
            // 時間貸し予約管理
            Route::get('/day-use/reservations', [DayUseReservationController::class, 'index'])->name('day-use.reservations.index');
            Route::post('/day-use/reservations', [DayUseReservationController::class, 'store'])->name('day-use.reservations.store');
            Route::patch('/day-use/reservations/{id}', [DayUseReservationController::class, 'update'])->name('day-use.reservations.update');
            Route::patch('/day-use/reservations/{id}/status', [DayUseReservationController::class, 'updateStatus'])->name('day-use.reservations.status');
            Route::patch('/day-use/reservations/{id}/payment-status', [DayUseReservationController::class, 'updatePaymentStatus'])->name('day-use.reservations.payment-status');
            Route::delete('/day-use/reservations/{id}', [DayUseReservationController::class, 'destroy'])->name('day-use.reservations.destroy');

            // 時間貸しマスタ管理
            Route::get('/master/day-use/pricing', [DayUseSettingController::class, 'index'])->name('master.day-use.pricing.index');
            Route::patch('/master/day-use/pricing', [DayUseSettingController::class, 'update'])->name('master.day-use.pricing.update');
        }

        // 請求管理
        Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
        if (config('app.dayuse_enabled')) {
            Route::post('/billing/day-use-tickets', [BillingController::class, 'storeDayUseTicket'])->name('billing.day-use-tickets.store');
        }
        Route::patch('/billing/{id}', [BillingController::class, 'update'])->name('billing.update');
        Route::patch('/billing/{id}/adjustment', [BillingController::class, 'updateAdjustment'])->name('billing.adjustment');

        // お知らせ管理
        Route::get('/news', [NewsController::class, 'index'])->name('news.index');
        Route::post('/news', [NewsController::class, 'store'])->name('news.store');
        Route::patch('/news/{id}', [NewsController::class, 'update'])->name('news.update');
        Route::delete('/news/{id}', [NewsController::class, 'destroy'])->name('news.destroy');

        // メンテナンス管理
        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::patch('/maintenance', [MaintenanceController::class, 'update'])->name('maintenance.update');

        // 固定ページ管理
        Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
        Route::patch('/pages/{id}', [PageController::class, 'update'])->name('pages.update');

        // 周辺情報管理
        Route::get('/nearby-information', [NearbyInformationController::class, 'index'])->name('nearby-information.index');
        Route::post('/nearby-information/{type}', [NearbyInformationController::class, 'store'])->name('nearby-information.store');
        Route::patch('/nearby-information/{type}/order', [NearbyInformationController::class, 'reorder'])->name('nearby-information.order');
        Route::patch('/nearby-information/{type}/{id}', [NearbyInformationController::class, 'update'])->name('nearby-information.update');
        Route::delete('/nearby-information/{type}/{id}', [NearbyInformationController::class, 'destroy'])->name('nearby-information.destroy');

        // マスタ管理
        Route::get('/master/availability', [AvailabilityController::class, 'index'])->name('master.availability.index');
        Route::post('/master/availability', [AvailabilityController::class, 'update'])->name('master.availability.update');
        Route::post('/master/availability/google-calendar/sync', [AvailabilityController::class, 'syncGoogleCalendar'])->name('master.availability.google-calendar.sync');

        Route::get('/master/experiences', [ExperienceController::class, 'index'])->name('master.experiences.index');
        Route::post('/master/experiences/upload-image', [ExperienceController::class, 'uploadImage'])->name('master.experiences.upload-image');
        Route::post('/master/experiences', [ExperienceController::class, 'store'])->name('master.experiences.store');
        Route::patch('/master/experiences/{id}', [ExperienceController::class, 'update'])->name('master.experiences.update');
        Route::delete('/master/experiences/{id}', [ExperienceController::class, 'destroy'])->name('master.experiences.destroy');

        Route::get('/master/cancel-policy', [CancelPolicyController::class, 'index'])->name('master.cancel-policy.index');
        Route::post('/master/cancel-policy', [CancelPolicyController::class, 'store'])->name('master.cancel-policy.store');
        Route::patch('/master/cancel-policy/{id}', [CancelPolicyController::class, 'update'])->name('master.cancel-policy.update');
        Route::delete('/master/cancel-policy/{id}', [CancelPolicyController::class, 'destroy'])->name('master.cancel-policy.destroy');

        Route::get('/master/faq', [FaqController::class, 'index'])->name('master.faq.index');
        Route::post('/master/faq', [FaqController::class, 'store'])->name('master.faq.store');
        Route::patch('/master/faq/{id}', [FaqController::class, 'update'])->name('master.faq.update');
        Route::delete('/master/faq/{id}', [FaqController::class, 'destroy'])->name('master.faq.destroy');

        // 料金調整管理
        Route::get('/master/pricing-setting', [PricingSettingController::class, 'index'])->name('master.pricing-setting.index');
        Route::patch('/master/pricing-setting', [PricingSettingController::class, 'update'])->name('master.pricing-setting.update');

        Route::get('/master/price-adjustment', [PriceAdjustmentController::class, 'index'])->name('master.price-adjustment.index');
        Route::post('/master/price-adjustment', [PriceAdjustmentController::class, 'store'])->name('master.price-adjustment.store');
        Route::patch('/master/price-adjustment/{id}', [PriceAdjustmentController::class, 'update'])->name('master.price-adjustment.update');
        Route::patch('/master/price-adjustment/{id}/toggle', [PriceAdjustmentController::class, 'toggleStatus'])->name('master.price-adjustment.toggle');
        Route::delete('/master/price-adjustment/{id}', [PriceAdjustmentController::class, 'destroy'])->name('master.price-adjustment.destroy');

        // アカウント管理
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::patch('/accounts/{id}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('/accounts/{id}', [AccountController::class, 'destroy'])->name('accounts.destroy');

        // マニュアル管理
        Route::get('/manuals', [ManualController::class, 'index'])->name('manuals.index');
        Route::post('/manuals', [ManualController::class, 'store'])->name('manuals.store');
        Route::patch('/manuals/{id}', [ManualController::class, 'update'])->name('manuals.update');
        Route::delete('/manuals/{id}', [ManualController::class, 'destroy'])->name('manuals.destroy');

        // 画像管理
        Route::get('/images', [ImageAssetController::class, 'index'])->name('images.index');
        Route::post('/images/gallery', [ImageAssetController::class, 'storeGalleryItem'])->name('images.gallery.store');
        Route::patch('/images/gallery/order', [ImageAssetController::class, 'reorderGallery'])->name('images.gallery.order');
        Route::patch('/images/gallery/{id}', [ImageAssetController::class, 'updateGalleryItem'])->name('images.gallery.update');
        Route::post('/images/gallery/{id}/image', [ImageAssetController::class, 'uploadGalleryImage'])->name('images.gallery.image');
        Route::delete('/images/gallery/{id}', [ImageAssetController::class, 'destroyGalleryItem'])->name('images.gallery.destroy');
        Route::post('/images/{key}', [ImageAssetController::class, 'upload'])->where('key', '.*')->name('images.upload');
        Route::delete('/images/{key}', [ImageAssetController::class, 'destroy'])->where('key', '.*')->name('images.destroy');
    });
});
