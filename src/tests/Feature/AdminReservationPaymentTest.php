<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Billing;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminReservationPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_paid_reservation_reflects_deposit_refund_in_reservation_and_billing_lists(): void
    {
        $billing = $this->registerReservation('paid');

        $this->assertSame(26000, $billing->amount);
        $this->assertTrue($billing->breakdown['depositRefunded']);
        $this->assertSame(10000, $billing->breakdown['depositRefundAmount']);

        $admin = Admin::firstOrFail();
        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/reservations')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->where('reservations.0.totalAmount', 26000)
                ->where('reservations.0.breakdown.depositRefunded', true));

        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/billing')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->where('billings.0.amount', 26000)
                ->where('billings.0.breakdown.depositRefunded', true));
    }

    public function test_new_unpaid_reservation_keeps_full_amount_without_deposit_refund(): void
    {
        $billing = $this->registerReservation('unpaid');

        $this->assertSame(36000, $billing->amount);
        $this->assertFalse($billing->breakdown['depositRefunded'] ?? false);
    }

    public function test_reservation_list_receives_stay_period_filters(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/reservations?stay_from=2026-10-01&stay_to=2026-10-31&payment=paid')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->component('Admin/Reservations')
                ->where('filters.stayFrom', '2026-10-01')
                ->where('filters.stayTo', '2026-10-31')
                ->where('filters.payment', 'paid'));
    }

    public function test_admin_can_register_day_use_ticket_purchase_in_billing_management(): void
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create([
            'nickname' => 'チケット購入者',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->post('/admin/billing/day-use-tickets', [
                'member_db_id' => $member->id,
                'ticket_count' => 6,
                'amount' => 12000,
                'paid_at' => '2026-12-08',
                'note' => '現地購入',
            ])
            ->assertSessionHasNoErrors();

        $billing = Billing::firstOrFail();
        $this->assertSame('day_use_ticket', $billing->billing_type);
        $this->assertNull($billing->reservation_id);
        $this->assertSame($member->id, $billing->user_id);
        $this->assertSame(6, $billing->ticket_count);
        $this->assertSame(12000, $billing->amount);
        $this->assertSame('2026-12-08', $billing->purchase_date->toDateString());
        $this->assertSame('paid', $billing->status);
        $this->assertSame('2026-12-08', $billing->paid_at->toDateString());

        $this->withSession(['admin_user' => $admin->id])
            ->get('/admin/billing')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->where('billings.0.billingType', 'day_use_ticket')
                ->where('billings.0.memberName', 'チケット購入者')
                ->where('billings.0.ticketCount', 6)
                ->where('billings.0.amount', 12000)
                ->where('billings.0.purchaseDate', '2026-12-08'));
    }

    private function registerReservation(string $payment): Billing
    {
        $admin = Admin::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
        $member = User::factory()->create();

        $this->mock(GoogleCalendarSyncService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createReservationEvent')->once();
        });

        $this->withSession(['admin_user' => $admin->id])
            ->post('/admin/reservations', [
                'member_db_id' => $member->id,
                'check_in' => '2027-01-10',
                'check_out' => '2027-01-11',
                'guests' => 2,
                'has_pet' => 'none',
                'support_fee' => false,
                'experiences' => [],
                'status' => 'confirmed',
                'payment' => $payment,
                'pet_fee' => 0,
                'support_fee_amount' => 0,
                'transfer_surcharge' => 0,
                'experiences_total' => 0,
                'deposit' => 10000,
            ])
            ->assertSessionHasNoErrors();

        return Billing::firstOrFail();
    }
}
