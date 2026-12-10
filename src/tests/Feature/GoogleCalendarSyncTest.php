<?php

namespace Tests\Feature;

use App\Mail\GoogleCalendarReservationConflictMail;
use App\Models\Admin;
use App\Models\Availability;
use App\Models\DayUseReservation;
use App\Models\Reservation;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GoogleCalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_sync_creates_missing_confirmed_events_only_once(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $user = User::factory()->create();
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-RETRY',
            'user_id' => $user->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        Reservation::create([
            'reservation_code' => 'RSV-PENDING',
            'user_id' => $user->id,
            'check_in' => '2026-09-25',
            'check_out' => '2026-09-26',
            'guests' => 2,
            'status' => 'pending',
        ]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'POST') {
                return Http::response(['id' => $request['id']]);
            }

            return Http::response(['items' => []]);
        });

        $calendar = app(GoogleCalendarSyncService::class);
        $start = CarbonImmutable::parse('2026-09-01');
        $end = CarbonImmutable::parse('2026-09-30');
        $calendar->sync($start, $end);
        $calendar->sync($start, $end);

        $this->assertSame('elb'.hash('sha256', 'RSV-RETRY'), $reservation->fresh()->google_calendar_event_id);
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/')));
    }

    public function test_sync_recovers_existing_event_without_creating_a_duplicate(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-RECOVER',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'GET' && ($request->data()['privateExtendedProperty'] ?? null) === 'reservation_code=RSV-RECOVER') {
                return Http::response(['items' => [[
                    'id' => 'existing-event',
                    'status' => 'confirmed',
                    'extendedProperties' => ['private' => ['reservation_code' => 'RSV-RECOVER']],
                ]]]);
            }

            return Http::response(['items' => []]);
        });

        app(GoogleCalendarSyncService::class)->sync(
            CarbonImmutable::parse('2026-09-01'),
            CarbonImmutable::parse('2026-09-30'),
        );

        $this->assertSame('existing-event', $reservation->fresh()->google_calendar_event_id);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/'));
    }

    public function test_existing_deterministic_event_is_reused_after_conflict(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-CONFLICT',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        $eventId = 'elb'.hash('sha256', 'RSV-CONFLICT');
        Http::fake(function (Request $request) use ($eventId) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'POST') {
                return Http::response([], 409);
            }

            return Http::response([
                'id' => $eventId,
                'status' => 'confirmed',
                'extendedProperties' => ['private' => ['reservation_code' => 'RSV-CONFLICT']],
            ]);
        });

        app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
        $this->assertSame($eventId, $reservation->fresh()->google_calendar_event_id);
    }

    public function test_reconfirmed_reservation_creates_an_event_after_deleted_id_conflicts(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-RECONFIRM',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2027-03-05',
            'check_out' => '2027-03-06',
            'guests' => 2,
            'status' => 'cancelled',
        ]);
        $deletedIds = [
            'elb'.hash('sha256', 'RSV-RECONFIRM'),
            'elb'.hash('sha256', 'RSV-RECONFIRM:1'),
        ];
        $newId = 'elb'.hash('sha256', 'RSV-RECONFIRM:2');
        Http::fake(function (Request $request) use ($deletedIds) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'POST') {
                return in_array($request['id'], $deletedIds, true)
                    ? Http::response([], 409)
                    : Http::response(['id' => $request['id']]);
            }
            foreach ($deletedIds as $deletedId) {
                if (str_ends_with($request->url(), '/events/'.$deletedId)) {
                    return Http::response(['id' => $deletedId, 'status' => 'cancelled']);
                }
            }

            return Http::response(['items' => []]);
        });

        $this->withSession(['admin_user' => $admin->id])
            ->patch("/admin/reservations/{$reservation->id}", ['status' => 'confirmed'])
            ->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertSame($newId, $reservation->fresh()->google_calendar_event_id);
        $this->assertCount(3, Http::recorded(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/')));
    }

    public function test_sync_recovers_recreated_event_without_duplicate_after_id_is_lost(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-RECREATE',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        $deletedId = 'elb'.hash('sha256', 'RSV-RECREATE');
        $newId = 'elb'.hash('sha256', 'RSV-RECREATE:1');
        $created = false;
        Http::fake(function (Request $request) use ($deletedId, $newId, &$created) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'POST') {
                if ($request['id'] === $deletedId) {
                    return Http::response([], 409);
                }
                $created = true;

                return Http::response(['id' => $request['id']]);
            }
            if (str_ends_with($request->url(), '/events/'.$deletedId)) {
                return Http::response(['id' => $deletedId, 'status' => 'cancelled']);
            }
            if (($request->data()['privateExtendedProperty'] ?? null) === 'reservation_code=RSV-RECREATE' && $created) {
                return Http::response(['items' => [[
                    'id' => $newId,
                    'status' => 'confirmed',
                    'extendedProperties' => ['private' => ['reservation_code' => 'RSV-RECREATE']],
                ]]]);
            }

            return Http::response(['items' => []]);
        });

        $calendar = app(GoogleCalendarSyncService::class);
        $start = CarbonImmutable::parse('2026-09-01');
        $end = CarbonImmutable::parse('2026-09-30');
        $calendar->sync($start, $end);
        $this->assertSame($newId, $reservation->fresh()->google_calendar_event_id);

        $reservation->update(['google_calendar_event_id' => null]);
        $calendar->sync($start, $end);
        $this->assertSame($newId, $reservation->fresh()->google_calendar_event_id);
        $this->assertCount(2, Http::recorded(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/')));
    }

    public function test_conflicting_active_event_for_another_reservation_is_not_replaced(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-MISMATCH',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        $eventId = 'elb'.hash('sha256', 'RSV-MISMATCH');
        Http::fake(function (Request $request) use ($eventId) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'POST') {
                return Http::response([], 409);
            }
            if (str_ends_with($request->url(), '/events/'.$eventId)) {
                return Http::response([
                    'id' => $eventId,
                    'status' => 'confirmed',
                    'extendedProperties' => ['private' => ['reservation_code' => 'OTHER']],
                ]);
            }

            return Http::response(['items' => []]);
        });

        try {
            app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
            $this->fail('A conflicting event must not be replaced.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('一致しません', $exception->getMessage());
        }

        $this->assertNull($reservation->fresh()->google_calendar_event_id);
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/')));
    }

    public function test_scheduled_command_and_admin_sync_retry_missing_events(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-01 00:00:00'));
        config()->set('services.google_calendar.calendar_id', 'primary');
        $user = User::factory()->create();
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-BATCH',
            'user_id' => $user->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-21',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        $deletedIds = [
            'elb'.hash('sha256', 'RSV-BATCH'),
            'elb'.hash('sha256', 'RSV-MANUAL'),
        ];
        Http::fake(function (Request $request) use ($deletedIds) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if ($request->method() === 'POST') {
                return in_array($request['id'], $deletedIds, true)
                    ? Http::response([], 409)
                    : Http::response(['id' => $request['id']]);
            }
            foreach ($deletedIds as $deletedId) {
                if (str_ends_with($request->url(), '/events/'.$deletedId)) {
                    return Http::response(['id' => $deletedId, 'status' => 'cancelled']);
                }
            }

            return Http::response(['items' => []]);
        });

        $this->assertSame(0, Artisan::call('calendar:sync-google'));
        $this->assertSame('elb'.hash('sha256', 'RSV-BATCH:1'), $reservation->fresh()->google_calendar_event_id);
        $manualReservation = Reservation::create([
            'reservation_code' => 'RSV-MANUAL',
            'user_id' => $user->id,
            'check_in' => '2026-09-27',
            'check_out' => '2026-09-28',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->withSession(['admin_user' => $admin->id])->post('/admin/master/availability/google-calendar/sync', [
            'start' => '2026-09-01',
            'end' => '2026-09-30',
        ])->assertSessionHasNoErrors();

        $this->assertSame('elb'.hash('sha256', 'RSV-MANUAL:1'), $manualReservation->fresh()->google_calendar_event_id);
        $this->assertCount(4, Http::recorded(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/')));
    }

    #[DataProvider('defaultSyncPeriodCases')]
    public function test_screen_and_batch_use_the_same_calendar_month_period(
        string $now,
        string $expectedStart,
        string $expectedEnd,
    ): void {
        $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
        config()->set('services.google_calendar.timezone', 'Asia/Tokyo');
        config()->set('services.google_calendar.calendar_id', 'primary');
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create();
        $start = CarbonImmutable::parse($expectedStart);
        $end = CarbonImmutable::parse($expectedEnd);
        foreach ([
            'BEFORE' => $start->subDays(2),
            'OVERLAP' => $start->subDay(),
            'START' => $start,
            'END' => $end,
            'OUTSIDE' => $end->addDay(),
        ] as $suffix => $checkin) {
            Reservation::create([
                'reservation_code' => 'RSV-RANGE-'.$suffix,
                'user_id' => $member->id,
                'check_in' => $checkin->toDateString(),
                'check_out' => $checkin->addDay()->toDateString(),
                'guests' => 2,
                'status' => 'confirmed',
            ]);
        }
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }

            return $request->method() === 'POST'
                ? Http::response(['id' => $request['id']])
                : Http::response(['items' => []]);
        });

        $this->withSession(['admin_user' => $admin->id])->get('/admin/master/availability')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('syncPeriod.start', $expectedStart)
                ->where('syncPeriod.end', $expectedEnd));
        $this->assertSame(0, Artisan::call('calendar:sync-google'));
        $this->assertNull(Reservation::where('reservation_code', 'RSV-RANGE-BEFORE')->firstOrFail()->google_calendar_event_id);
        $this->assertNotNull(Reservation::where('reservation_code', 'RSV-RANGE-OVERLAP')->firstOrFail()->google_calendar_event_id);
        $this->assertNotNull(Reservation::where('reservation_code', 'RSV-RANGE-START')->firstOrFail()->google_calendar_event_id);
        $this->assertNotNull(Reservation::where('reservation_code', 'RSV-RANGE-END')->firstOrFail()->google_calendar_event_id);
        $this->assertNull(Reservation::where('reservation_code', 'RSV-RANGE-OUTSIDE')->firstOrFail()->google_calendar_event_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && ($request->data()['timeMin'] ?? null) === $expectedStart.'T00:00:00+09:00'
            && ($request->data()['timeMax'] ?? null) === $end->addDay()->toDateString().'T00:00:00+09:00');
    }

    public static function defaultSyncPeriodCases(): array
    {
        return [
            'december to june' => ['2026-12-09 07:00:00', '2026-12-01', '2027-06-30'],
            'leap year february' => ['2027-08-31 12:00:00', '2027-08-01', '2028-02-29'],
            'tokyo new month before utc' => ['2026-12-31 15:30:00', '2027-01-01', '2027-07-31'],
        ];
    }

    public function test_manual_sync_respects_selected_dates_in_calendar_timezone(): void
    {
        config()->set('services.google_calendar.timezone', 'Asia/Tokyo');
        config()->set('services.google_calendar.calendar_id', 'primary');
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        Http::fake(function (Request $request) {
            return str_contains($request->url(), 'oauth2.googleapis.com')
                ? Http::response(['access_token' => 'access-token'])
                : Http::response(['items' => []]);
        });

        $this->withSession(['admin_user' => $admin->id])->post('/admin/master/availability/google-calendar/sync', [
            'start' => '2027-03-01',
            'end' => '2027-05-31',
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && ($request->data()['timeMin'] ?? null) === '2027-03-01T00:00:00+09:00'
            && ($request->data()['timeMax'] ?? null) === '2027-06-01T00:00:00+09:00');
    }

    public function test_sync_does_not_create_another_event_when_multiple_existing_events_are_found(): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-DUPLICATE',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }
            if (($request->data()['privateExtendedProperty'] ?? null) === 'reservation_code=RSV-DUPLICATE') {
                $properties = ['private' => ['reservation_code' => 'RSV-DUPLICATE']];
                return Http::response(['items' => [
                    ['id' => 'event-1', 'extendedProperties' => $properties],
                    ['id' => 'event-2', 'extendedProperties' => $properties],
                ]]);
            }

            return Http::response(['items' => []]);
        });

        try {
            app(GoogleCalendarSyncService::class)->sync(
                CarbonImmutable::parse('2026-09-01'),
                CarbonImmutable::parse('2026-09-30'),
            );
            $this->fail('A duplicate event must be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('再登録に1件失敗', $exception->getMessage());
        }

        $this->assertNull($reservation->fresh()->google_calendar_event_id);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/'));
    }

    public function test_sync_restores_cleaning_after_google_event_disappears(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);
        Availability::create(['date' => '2026-09-11', 'status' => 'cleaning', 'note' => '清掃予定']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/*' => Http::sequence()
                ->push(['items' => [[
                    'status' => 'confirmed',
                    'start' => ['date' => '2026-09-11'],
                    'end' => ['date' => '2026-09-12'],
                ]]])
                ->push(['items' => [[
                    'status' => 'confirmed',
                    'start' => ['date' => '2026-09-11'],
                    'end' => ['date' => '2026-09-12'],
                ]]])
                ->push(['items' => []]),
        ]);

        $calendar = app(GoogleCalendarSyncService::class);
        $start = CarbonImmutable::parse('2026-09-01');
        $end = CarbonImmutable::parse('2026-09-30');
        $calendar->sync($start, $end);
        $calendar->sync($start, $end);
        $blocked = Availability::whereDate('date', '2026-09-11')->firstOrFail();
        $this->assertSame('manual_blocked', $blocked->status);
        $this->assertArrayNotHasKey('google_cleaning_backup', $blocked->toArray());

        $calendar->sync($start, $end);
        $restored = Availability::whereDate('date', '2026-09-11')->firstOrFail();
        $this->assertSame('cleaning', $restored->status);
        $this->assertSame('清掃予定', $restored->note);
        $this->assertNull($restored->source);
        $this->assertNull($restored->google_cleaning_backup);
    }

    public function test_cleaning_added_during_a_google_block_is_restored_after_sync(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);
        Availability::create([
            'date' => '2026-09-11',
            'status' => 'manual_blocked',
            'source' => 'google_calendar',
        ]);
        Availability::markCleaning(\Illuminate\Support\Carbon::parse('2026-09-11'));
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/*' => Http::response(['items' => []]),
        ]);

        app(GoogleCalendarSyncService::class)->sync(
            CarbonImmutable::parse('2026-09-01'),
            CarbonImmutable::parse('2026-09-30'),
        );

        $this->assertSame('cleaning', Availability::whereDate('date', '2026-09-11')->value('status'));
    }

    public function test_it_syncs_busy_dates_without_overwriting_manual_blocks(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);

        Availability::create([
            'date' => '2026-09-10',
            'status' => 'manual_blocked',
            'note' => 'Owner block',
        ]);
        Availability::create([
            'date' => '2026-09-11',
            'status' => 'available',
        ]);
        Availability::create([
            'date' => '2026-09-15',
            'status' => 'closed',
            'source' => 'google_calendar',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/*' => Http::response([
                'items' => [
                    [
                        'status' => 'confirmed',
                        'start' => ['date' => '2026-09-10'],
                        'end' => ['date' => '2026-09-12'],
                    ],
                    [
                        'status' => 'confirmed',
                        'start' => ['dateTime' => '2026-09-13T22:00:00+09:00'],
                        'end' => ['dateTime' => '2026-09-14T01:00:00+09:00'],
                    ],
                    [
                        'status' => 'confirmed',
                        'transparency' => 'transparent',
                        'start' => ['date' => '2026-09-16'],
                        'end' => ['date' => '2026-09-17'],
                    ],
                ],
            ]),
        ]);

        $count = app(GoogleCalendarSyncService::class)->sync(
            CarbonImmutable::parse('2026-09-01'),
            CarbonImmutable::parse('2026-09-30'),
        );

        $this->assertSame(5, $count);

        $manualBlock = Availability::query()->whereDate('date', '2026-09-10')->firstOrFail();
        $this->assertSame('2026-09-10', $manualBlock->date->toDateString());
        $this->assertSame('manual_blocked', $manualBlock->status);
        $this->assertNull($manualBlock->source);
        $this->assertSame('Owner block', $manualBlock->note);

        foreach (['2026-09-11', '2026-09-13', '2026-09-14', '2026-09-16'] as $date) {
            $googleBlock = Availability::query()->whereDate('date', $date)->firstOrFail();
            $this->assertSame($date, $googleBlock->date->toDateString());
            $this->assertSame('manual_blocked', $googleBlock->status);
            $this->assertSame('google_calendar', $googleBlock->source);
        }

        $this->assertFalse(Availability::query()->whereDate('date', '2026-09-15')->exists());

        Http::assertSentCount(2);
    }

    public function test_it_sends_admin_email_when_google_event_conflicts_with_confirmed_reservation(): void
    {
        Mail::fake();

        Admin::create([
            'name' => '管理者',
            'email' => 'admin@elbosque.jp',
            'password' => 'secret',
            'role' => 'system_admin',
        ]);

        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);

        $user = User::factory()->create([
            'name' => 'テスト宿泊者',
            'email' => 'guest@example.com',
        ]);

        Reservation::create([
            'reservation_code' => 'RSV-001',
            'user_id' => $user->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
            'google_calendar_event_id' => 'existing-reservation-event',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/*' => Http::response([
                'items' => [
                    [
                        'status' => 'confirmed',
                        'start' => ['date' => '2026-09-23'],
                        'end' => ['date' => '2026-09-24'],
                    ],
                ],
            ]),
        ]);

        app(GoogleCalendarSyncService::class)->sync(
            CarbonImmutable::parse('2026-09-01'),
            CarbonImmutable::parse('2026-09-30'),
        );

        Mail::assertSent(GoogleCalendarReservationConflictMail::class, function ($mail) {
            return $mail->dates === ['2026-09-23'];
        });
    }

    public function test_it_ignores_el_bosque_reservation_events_for_conflict_alerts(): void
    {
        Mail::fake();

        Admin::create([
            'name' => '管理者',
            'email' => 'admin@elbosque.jp',
            'password' => 'secret',
            'role' => 'system_admin',
        ]);

        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);

        $user = User::factory()->create();
        Reservation::create([
            'reservation_code' => 'RSV-ELBOSQUE',
            'user_id' => $user->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
            'google_calendar_event_id' => 'el-bosque-reservation-event',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/*' => Http::response([
                'items' => [
                    [
                        'id' => 'el-bosque-reservation-event',
                        'status' => 'confirmed',
                        'start' => ['date' => '2026-09-21'],
                        'end' => ['date' => '2026-09-22'],
                    ],
                ],
            ]),
        ]);

        $calendar = app(GoogleCalendarSyncService::class);
        $calendar->sync(
            CarbonImmutable::parse('2026-09-01'),
            CarbonImmutable::parse('2026-09-30'),
        );

        $this->assertSame([], $calendar->lastConflictDates());
        Mail::assertNothingSent();
        $this->assertSame(
            'manual_blocked',
            Availability::query()->whereDate('date', '2026-09-21')->firstOrFail()->status,
        );
    }

    public function test_it_creates_a_reservation_event_and_stores_its_id(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
            'timezone' => 'Asia/Tokyo',
        ]);

        $user = User::factory()->create(['name' => '予約者']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-CREATE',
            'user_id' => $user->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'pending',
        ]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access-token']);
            }

            return $request->method() === 'POST'
                ? Http::response(['id' => 'google-event-1'])
                : Http::response(['items' => []]);
        });

        app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
        Http::assertNothingSent();
        $this->assertNull($reservation->fresh()->google_calendar_event_id);

        $reservation->update(['status' => 'confirmed']);
        app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
        $reservation->refresh();
        $this->assertSame('google-event-1', $reservation->google_calendar_event_id);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/calendars/')
            && $request['summary'] === 'エルボスケ予約'
            && $request['start']['date'] === '2026-09-20'
            && $request['end']['date'] === '2026-09-24');
    }

    public function test_it_deletes_a_stored_reservation_event(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);

        $user = User::factory()->create();
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-DELETE',
            'user_id' => $user->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
            'google_calendar_event_id' => 'google-event-2',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events/*' => Http::response([], 204),
        ]);

        app(GoogleCalendarSyncService::class)->deleteReservationEvent($reservation);

        $reservation->refresh();
        $this->assertNull($reservation->google_calendar_event_id);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/events/google-event-2'));
    }

    #[DataProvider('deletedEventResponseCases')]
    public function test_admin_cancellation_handles_deleted_reservation_events(int $status): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-DELETE-STATUS',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-09-20',
            'check_out' => '2026-09-23',
            'guests' => 2,
            'status' => 'confirmed',
            'google_calendar_event_id' => 'google-event-2',
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events/*' => Http::response([], $status),
        ]);

        $response = $this->withSession(['admin_user' => $admin->id])
            ->patch("/admin/reservations/{$reservation->id}", ['status' => 'cancelled']);

        if ($status === 500) {
            $response->assertStatus(500);
            $this->assertSame('confirmed', $reservation->fresh()->status);
            $this->assertSame('google-event-2', $reservation->fresh()->google_calendar_event_id);
        } else {
            $response->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('cancelled', $reservation->fresh()->status);
            $this->assertNull($reservation->fresh()->google_calendar_event_id);
        }
    }

    #[DataProvider('deletedEventResponseCases')]
    public function test_day_use_deletion_handles_deleted_events(int $status): void
    {
        config()->set('services.google_calendar.calendar_id', 'primary');
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-DELETE-STATUS',
            'user_id' => User::factory()->create()->id,
            'guest_name' => '会員',
            'use_date' => '2026-09-20',
            'plan' => 'morning',
            'status' => 'confirmed',
            'google_calendar_event_id' => 'day-use-event-1',
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events/*' => Http::response([], $status),
        ]);

        try {
            app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
            $this->assertNotSame(500, $status);
            $this->assertNull($reservation->fresh()->google_calendar_event_id);
        } catch (RequestException $exception) {
            $this->assertSame(500, $status);
            $this->assertSame(500, $exception->response->status());
            $this->assertSame('day-use-event-1', $reservation->fresh()->google_calendar_event_id);
        }
    }

    public static function deletedEventResponseCases(): array
    {
        return [
            'not found' => [404],
            'already deleted' => [410],
            'server error' => [500],
        ];
    }

    public function test_it_creates_and_deletes_a_day_use_reservation_event(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
            'timezone' => 'Asia/Tokyo',
        ]);

        $user = User::factory()->create(['nickname' => '時間貸し会員']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events' => Http::response([
                'id' => 'day-use-event-1',
            ]),
            'www.googleapis.com/calendar/v3/calendars/*/events/*' => Http::response([], 204),
        ]);

        foreach ([
            'full_day' => 'エルボスケ 時間貸し 1日',
            'morning' => 'エルボスケ 時間貸し 午前',
            'afternoon' => 'エルボスケ 時間貸し 午後',
        ] as $plan => $summary) {
            $reservation = DayUseReservation::create([
                'reservation_code' => 'DAY-CALENDAR-'.strtoupper($plan),
                'user_id' => $user->id,
                'guest_name' => $user->nickname,
                'use_date' => '2026-09-20',
                'plan' => $plan,
                'status' => 'confirmed',
            ]);

            app(GoogleCalendarSyncService::class)->createDayUseReservationEvent($reservation);

            $reservation->refresh();
            $this->assertSame('day-use-event-1', $reservation->google_calendar_event_id);
            Http::assertSent(fn ($request) => $request->method() === 'POST'
                && str_contains($request->url(), '/calendar/v3/calendars/')
                && $request['summary'] === $summary
                && $request['start']['date'] === '2026-09-20'
                && $request['end']['date'] === '2026-09-21');
        }

        app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
        $this->assertNull($reservation->fresh()->google_calendar_event_id);
    }
}
