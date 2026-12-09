<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Availability;
use App\Models\DayUseReservation;
use App\Models\News;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDayUseManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_lists_the_five_most_recent_day_use_reservations(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create([
            'nickname' => '時間貸し会員',
        ]);

        foreach (range(1, 6) as $index) {
            $reservation = DayUseReservation::create([
                'reservation_code' => "DAY-DASHBOARD-{$index}",
                'user_id' => $member->id,
                'guest_name' => $member->nickname,
                'use_date' => "2027-07-0{$index}",
                'plan' => 'morning',
                'status' => 'confirmed',
                'payment_status' => $index === 6 ? 'paid' : 'unpaid',
            ]);
            $reservation->forceFill([
                'created_at' => now()->subDays(6 - $index),
            ])->save();
        }

        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentDayUseReservations', 5)
                ->where('recentDayUseReservations.0.id', 'DAY-DASHBOARD-6')
                ->where('recentDayUseReservations.0.memberName', '時間貸し会員')
                ->where('recentDayUseReservations.0.useDate', '2027-07-06')
                ->where('recentDayUseReservations.0.plan', 'morning')
                ->where('recentDayUseReservations.0.status', 'confirmed')
                ->where('recentDayUseReservations.0.payment', 'paid'));
    }

    public function test_admin_creates_and_deletes_calendar_event_when_status_changes(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
            'timezone' => 'Asia/Tokyo',
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events' => Http::response([
                'id' => 'day-use-admin-event',
            ]),
            'www.googleapis.com/calendar/v3/calendars/*/events/*' => Http::response([], 204),
        ]);

        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-ADMIN01',
            'guest_name' => '管理画面利用者',
            'use_date' => '2027-07-15',
            'plan' => 'full_day',
            'status' => 'noshow',
        ]);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->patch("/admin/day-use/reservations/{$reservation->id}/status", [
            'status' => 'confirmed',
        ])->assertSessionHasNoErrors();

        $this->assertSame('day-use-admin-event', $reservation->fresh()->google_calendar_event_id);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendar/v3/calendars/')
            && $request['summary'] === 'エルボスケ 時間貸し 1日');

        $session->patch("/admin/day-use/reservations/{$reservation->id}/status", [
            'status' => 'cancelled',
        ])->assertSessionHasNoErrors();

        $this->assertNull($reservation->fresh()->google_calendar_event_id);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/events/day-use-admin-event'));
    }

    public function test_admin_manages_day_use_payment_status_separately_from_reservation_status(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-PAYMENT1',
            'guest_name' => '支払い確認',
            'use_date' => '2027-07-16',
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->get('/admin/day-use/reservations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservations.0.paymentStatus', 'unpaid'));

        $session->patch("/admin/day-use/reservations/{$reservation->id}/payment-status", [
            'payment_status' => 'paid',
        ])->assertSessionHasNoErrors();

        $this->assertSame('paid', $reservation->fresh()->payment_status);
        $this->assertSame('confirmed', $reservation->fresh()->status);

        $session->patch("/admin/day-use/reservations/{$reservation->id}/payment-status", [
            'payment_status' => 'refunded',
        ])->assertSessionHasNoErrors();

        $this->assertSame('refunded', $reservation->fresh()->payment_status);
        $session->patch("/admin/day-use/reservations/{$reservation->id}/status", [
            'status' => 'completed',
        ])->assertSessionHasErrors('status');
    }

    public function test_admin_requires_a_registered_member_for_day_use_reservations(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->post('/admin/day-use/reservations', [
                'guest_name' => '未登録利用者',
                'use_date' => '2027-07-15',
                'plan' => 'morning',
                'status' => 'confirmed',
            ])
            ->assertSessionHasErrors([
                'member_db_id' => '会員を選択してください。',
            ]);

        $this->assertDatabaseCount('day_use_reservations', 0);
    }

    public function test_admin_day_use_validation_messages_are_japanese(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create();

        $this->withSession(['admin_user' => $admin->id])
            ->post('/admin/day-use/reservations', [
                'member_db_id' => $member->id,
                'use_date' => '',
                'plan' => 'morning',
                'status' => 'confirmed',
            ])
            ->assertSessionHasErrors([
                'use_date' => '利用日を選択してください。',
            ]);
    }

    public function test_admin_cannot_change_existing_day_use_date_and_links_member(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create(['nickname' => '会員ニックネーム']);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-DATELOCK',
            'user_id' => $member->id,
            'guest_name' => $member->nickname,
            'use_date' => '2027-07-15',
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->get('/admin/day-use/reservations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservations.0.memberId', $member->id)
                ->where('reservations.0.memberLabel', '会員ニックネーム'));

        $session->patch("/admin/day-use/reservations/{$reservation->id}", [
            'member_db_id' => $member->id,
            'use_date' => '2027-07-16',
            'plan' => 'afternoon',
            'status' => 'confirmed',
        ])->assertSessionHasErrors([
            'use_date' => '既存予約の利用日は変更できません。',
        ]);

        $this->assertSame('2027-07-15', $reservation->fresh()->use_date->toDateString());

        $session->get("/admin/members?member_id={$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedMemberId', $member->id));
    }

    public function test_admin_day_use_calendar_exposes_availability_and_reservation_blocks(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create();
        Availability::create([
            'date' => '2027-07-16',
            'status' => 'manual_blocked',
        ]);
        Reservation::create([
            'reservation_code' => 'RSV-DAYUSE-BLOCK',
            'user_id' => $member->id,
            'check_in' => '2027-07-17',
            'check_out' => '2027-07-18',
            'guests' => 2,
            'status' => 'confirmed',
        ]);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->get('/admin/day-use/reservations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('availabilities.2027-07-16', 'manual_blocked')
                ->where('bookedDates.0', '2027-07-17')
                ->has('dayUseSetting.winterStartMonth')
                ->has('dayUseSetting.winterEndMonth'));

        $session->post('/admin/day-use/reservations', [
            'member_db_id' => $member->id,
            'use_date' => '2027-07-16',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('use_date');
    }

    public function test_admin_can_register_day_use_on_weekday_without_lodging_reservation(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events' => Http::response([
                'id' => 'weekday-day-use-event',
            ]),
        ]);

        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create();

        $this->withSession(['admin_user' => $admin->id])
            ->post('/admin/day-use/reservations', [
                'member_db_id' => $member->id,
                'use_date' => '2027-07-13',
                'plan' => 'morning',
                'status' => 'confirmed',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('day_use_reservations', [
            'user_id' => $member->id,
            'status' => 'confirmed',
        ]);
        $this->assertSame(
            '2027-07-13',
            DayUseReservation::where('user_id', $member->id)->firstOrFail()->use_date->toDateString(),
        );
    }

    public function test_admin_can_delete_day_use_reservation_and_calendar_event(): void
    {
        config()->set('services.google_calendar', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'refresh_token' => 'refresh-token',
            'calendar_id' => 'primary',
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token']),
            'www.googleapis.com/calendar/v3/calendars/*/events/*' => Http::response([], 204),
        ]);

        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-DELETE01',
            'guest_name' => '削除確認',
            'use_date' => '2027-07-16',
            'plan' => 'morning',
            'status' => 'confirmed',
            'google_calendar_event_id' => 'day-use-delete-event',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->delete("/admin/day-use/reservations/{$reservation->id}")
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($reservation);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/events/day-use-delete-event'));
    }

    public function test_admin_rejects_multiple_day_use_reservations_on_the_same_date(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create(['nickname' => '午前利用者']);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->post('/admin/day-use/reservations', [
            'member_db_id' => $member->id,
            'guest_phone' => '090-0000-0000',
            'use_date' => '2027-07-15',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasNoErrors();

        $session->post('/admin/day-use/reservations', [
            'member_db_id' => $member->id,
            'guest_phone' => '090-1111-1111',
            'use_date' => '2027-07-15',
            'plan' => 'afternoon',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('plan');

        $this->assertDatabaseCount('day_use_reservations', 1);
    }

    public function test_admin_rejects_full_day_overlap_and_lodging_overlap(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $user = User::factory()->create(['status' => 'active']);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->post('/admin/day-use/reservations', [
            'member_db_id' => $user->id,
            'use_date' => '2027-07-15',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasNoErrors();

        $session->post('/admin/day-use/reservations', [
            'member_db_id' => $user->id,
            'use_date' => '2027-07-15',
            'plan' => 'full_day',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('plan');

        Reservation::create([
            'reservation_code' => 'RSV-LODGE-001',
            'user_id' => $user->id,
            'check_in' => '2027-07-20',
            'check_out' => '2027-07-21',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);

        $session->post('/admin/day-use/reservations', [
            'member_db_id' => $user->id,
            'use_date' => '2027-07-20',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('use_date');
    }

    public function test_day_use_cannot_be_booked_on_a_lodging_checkout_date(): void
    {
        config()->set('app.dayuse_enabled', true);
        $this->travelTo(Carbon::parse('2026-10-24 08:00:00', 'Asia/Tokyo'));
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        Reservation::create([
            'reservation_code' => 'RSV-DAYUSE-CHECKOUT',
            'user_id' => $member->id,
            'check_in' => '2026-10-23',
            'check_out' => '2026-10-24',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/day-use/reservations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('bookedDates.1', '2026-10-24'));
        $this->withSession(['admin_user' => $admin->id])->post('/admin/day-use/reservations', [
            'member_db_id' => $member->id,
            'use_date' => '2026-10-24',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('use_date');
        $this->get('/dayuse')->assertInertia(fn (Assert $page) => $page->where('dayUseIsLodgingBooked', true));
        $this->actingAs($member, 'dayuse')->post('/dayuse/reservations', [
            'plan' => 'morning',
            'termsAccepted' => true,
        ])->assertSessionHasErrors('plan');
    }

    public function test_admin_day_use_settings_and_member_usage_counts_are_returned(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create([
            'nickname' => '利用回数テスト',
            'status' => 'active',
            'lodging_usage_count' => 99,
            'day_use_usage_count' => 99,
        ]);

        foreach (['confirmed', 'confirmed', 'cancelled', 'pending'] as $index => $status) {
            Reservation::create([
                'reservation_code' => 'RSV-COUNT-'.($index + 1),
                'user_id' => $member->id,
                'check_in' => "2027-07-0".($index + 1),
                'check_out' => "2027-07-0".($index + 2),
                'guests' => 2,
                'has_pet' => 'none',
                'support_fee' => false,
                'experiences' => [],
                'status' => $status,
            ]);
        }

        foreach (['confirmed', 'confirmed', 'noshow', 'cancelled'] as $index => $status) {
            DayUseReservation::create([
                'reservation_code' => 'DAY-COUNT-'.($index + 1),
                'user_id' => $member->id,
                'guest_name' => $member->nickname,
                'use_date' => "2027-08-0".($index + 1),
                'plan' => 'morning',
                'status' => $status,
            ]);
        }

        $session = $this->withSession(['admin_user' => $admin->id]);
        $session->patch('/admin/master/day-use/pricing', [
            'morning_ticket_count' => 1,
            'afternoon_ticket_count' => 1,
            'full_day_ticket_count' => 3,
            'ticket_unit_price' => 2300,
            'winter_start_month' => 1,
            'winter_end_month' => 3,
        ])->assertSessionHasNoErrors();

        $session->get('/admin/master/day-use/pricing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/DayUseSetting')
                ->where('setting.morningTicketCount', 1)
                ->where('setting.afternoonTicketCount', 1)
                ->where('setting.fullDayTicketCount', 3)
                ->where('setting.ticketUnitPrice', 2300)
                ->where('setting.winterStartMonth', 1)
                ->where('setting.winterEndMonth', 3));

        $session->get('/admin/members')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('members.0.lodgingUsageCount', 2)
                ->where('members.0.dayUseUsageCount', 3));
    }

    public function test_admin_day_use_winter_months_must_be_valid_month_numbers(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->patch('/admin/master/day-use/pricing', [
                'morning_ticket_count' => 1,
                'afternoon_ticket_count' => 1,
                'full_day_ticket_count' => 2,
                'ticket_unit_price' => 2000,
                'winter_start_month' => 13,
                'winter_end_month' => 0,
            ])
            ->assertSessionHasErrors([
                'winter_start_month' => '冬季休業開始月は1月から12月の間で選択してください。',
                'winter_end_month' => '冬季休業終了月は1月から12月の間で選択してください。',
            ]);
    }

    public function test_day_use_news_and_hero_image_are_exposed_to_public_and_admin(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        News::create([
            'title' => '時間貸しのお知らせ',
            'content' => '時間貸しサイト向け',
            'target' => 'top',
            'is_day_use_target' => true,
            'status' => 'published',
            'publish_date' => today(),
        ]);

        $this->get('/dayuse')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->has('news', 1)
                ->where('news.0.title', '時間貸しのお知らせ'));

        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/images')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('images.16.key', 'dayuse.hero')
                ->where('images.16.label', '時間貸し：トップヒーロー背景'));
    }

    public function test_day_use_reservations_are_blocked_dates_in_admin_and_lodging_forms(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-BLOCK01',
            'guest_name' => '時間貸し利用者',
            'guest_phone' => '090-0000-0000',
            'use_date' => today()->addDay(),
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        $date = $reservation->use_date->toDateString();

        $this->get('/reservation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('availability.0.date', $date)
                ->where('availability.0.status', 'booked'));

        $session = $this->withSession(['admin_user' => $admin->id]);
        $session->get('/admin/reservations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookedDates.0', $date));

        $session->get('/admin/master/availability')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where("bookedReservations.{$date}.id", $reservation->reservation_code)
                ->where("bookedReservations.{$date}.reservationType", 'dayuse'));
    }
}
