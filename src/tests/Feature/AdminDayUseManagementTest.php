<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DayUseReservation;
use App\Models\News;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDayUseManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_rejects_multiple_day_use_reservations_on_the_same_date(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $session = $this->withSession(['admin_user' => $admin->id]);

        $session->post('/admin/day-use/reservations', [
            'guest_name' => '午前利用者',
            'guest_phone' => '090-0000-0000',
            'use_date' => '2027-07-15',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasNoErrors();

        $session->post('/admin/day-use/reservations', [
            'guest_name' => '午後利用者',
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
            'guest_name' => '午前利用者',
            'use_date' => '2027-07-15',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasNoErrors();

        $session->post('/admin/day-use/reservations', [
            'guest_name' => '1日利用者',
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
            'guest_name' => '重複利用者',
            'use_date' => '2027-07-20',
            'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('use_date');
    }

    public function test_admin_day_use_settings_and_member_usage_counts_are_returned(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        User::factory()->create([
            'status' => 'active',
            'lodging_usage_count' => 3,
            'day_use_usage_count' => 2,
        ]);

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
                ->where('members.0.lodgingUsageCount', 3)
                ->where('members.0.dayUseUsageCount', 2));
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
