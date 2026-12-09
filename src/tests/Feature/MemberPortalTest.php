<?php

namespace Tests\Feature;

use App\Mail\RegistrationConfirmationMail;
use App\Models\Admin;
use App\Models\Availability;
use App\Models\Billing;
use App\Models\DayUseReservation;
use App\Models\DayUseSetting;
use App\Models\Experience;
use App\Models\News;
use App\Models\Page;
use App\Models\PendingRegistration;
use App\Models\Reservation;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MemberPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_mypage_to_member_login(): void
    {
        $this->get('/mypage')->assertRedirect('/login');
    }

    public function test_active_member_can_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'password123',
            'status' => 'active',
        ]);

        $this->post('/login', [
            'email' => 'member@example.com',
            'password' => 'password123',
            'redirect' => '/mypage',
        ])->assertRedirect('/mypage');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_guest_can_register_as_an_active_member(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'new-member@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession(['pending_registration_id' => $pendingRegistration->id])->from('/register')->post('/register', [
            'nickname' => 'たろう',
            'email' => 'new-member@example.com',
            'password' => 'Abcdef1!',
            'password_confirmation' => 'Abcdef1!',
            'phone' => '090-1234-5678',
            'prefecture' => '長野県',
            'city' => '阿南町',
            'birthDate' => '1990-01-01',
            'hasPet' => 'none',
            'hasFamily' => 'family',
            'familyBirthYears' => ['2010', '2013'],
            'concerns' => '虫が苦手です',
            'howFound' => 'search',
            'expectations' => '自然の中で静かに過ごしたいです',
            'redirect' => '/reservation',
        ])->assertRedirect('/register')->assertSessionHasNoErrors();

        $user = User::where('email', 'new-member@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('active', $user->status);
        $this->assertSame('たろう', $user->nickname);
        $this->assertSame('たろう', $user->name);
        $this->assertNull($user->last_name);
        $this->assertNull($user->first_name);
        $this->assertSame('none', $user->has_pet);
        $this->assertSame('虫が苦手です', $user->concerns);
        $this->assertSame('search', $user->how_found);
        $this->assertSame('自然の中で静かに過ごしたいです', $user->expectations);
        $this->assertSame('長野県', $user->prefecture);
        $this->assertSame('阿南町', $user->city);
        $this->assertSame(['2010', '2013'], $user->family_birth_years);
        $this->assertNull($user->line_id);
        $this->assertNotNull($pendingRegistration->fresh()->used_at);
    }

    public function test_nickname_must_be_unique_during_member_registration(): void
    {
        User::factory()->create(['nickname' => 'たろう']);
        User::factory()->create(['nickname' => 'ﾃｽﾄA']);
        $pendingRegistration = PendingRegistration::create([
            'email' => 'new-member@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession(['pending_registration_id' => $pendingRegistration->id])
            ->from('/register')
            ->post('/register', [
                'nickname' => 'たろう',
                'password' => 'ValidPass1!',
                'password_confirmation' => 'ValidPass1!',
                'phone' => '090-1234-5678',
                'hasPet' => 'none',
            ])
            ->assertSessionHasErrors('nickname');

        $this->withSession(['pending_registration_id' => $pendingRegistration->id])
            ->from('/register')
            ->post('/register', [
                'nickname' => 'テストA',
                'password' => 'ValidPass1!',
                'password_confirmation' => 'ValidPass1!',
                'phone' => '090-1234-5678',
                'hasPet' => 'none',
            ])
            ->assertSessionHasErrors('nickname');

        $this->withSession(['pending_registration_id' => $pendingRegistration->id])
            ->from('/register')
            ->post('/register', [
                'nickname' => 'ﾃｽﾄＡ',
                'password' => 'ValidPass1!',
                'password_confirmation' => 'ValidPass1!',
                'phone' => '090-1234-5678',
                'hasPet' => 'none',
            ])
            ->assertSessionHasErrors('nickname');

        $this->assertDatabaseMissing('users', ['email' => 'new-member@example.com']);
    }

    public function test_member_registration_converts_katakana_to_full_width_and_alphabet_to_half_width(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'new-member@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession(['pending_registration_id' => $pendingRegistration->id])
            ->from('/register')
            ->post('/register', [
                'nickname' => 'ｶﾅａＢc',
                'password' => 'ValidPass1!',
                'password_confirmation' => 'ValidPass1!',
                'phone' => '090-1234-5678',
                'hasPet' => 'none',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasNoErrors();

        $member = User::where('email', 'new-member@example.com')->firstOrFail();
        $this->assertSame('カナABC', $member->nickname);
        $this->assertSame('カナABC', $member->name);
    }

    public function test_member_registration_requires_password_with_mixed_case_number_symbol_and_minimum_length(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'new-member@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        foreach (['password1!', 'PASSWORD1!', 'Password!', 'Password1', 'Pass1!'] as $weakPassword) {
            $this->withSession(['pending_registration_id' => $pendingRegistration->id])
                ->from('/register')
                ->post('/register', [
                    'nickname' => 'たろう',
                    'password' => $weakPassword,
                    'password_confirmation' => $weakPassword,
                    'phone' => '090-1234-5678',
                    'hasPet' => 'none',
                ])
                ->assertSessionHasErrors('password');
        }

        $this->assertDatabaseMissing('users', ['email' => 'new-member@example.com']);
    }

    public function test_member_password_change_requires_the_new_password_format(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass1!']);

        $this->actingAs($user)->patch('/mypage/password', [
            'currentPassword' => 'CurrentPass1!',
            'newPassword' => 'password123',
            'newPassword_confirmation' => 'password123',
        ])->assertSessionHasErrors('newPassword');

        $this->actingAs($user)->patch('/mypage/password', [
            'currentPassword' => 'CurrentPass1!',
            'newPassword' => 'Abcdef1!',
            'newPassword_confirmation' => 'Abcdef1!',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Abcdef1!', $user->fresh()->password));
    }

    public function test_guest_can_receive_a_registration_confirmation_email(): void
    {
        Mail::fake();

        $this->from('/register')->post('/register/email', [
            'email' => 'new-member@example.com',
        ])->assertRedirect('/register')->assertSessionHasNoErrors();

        $pendingRegistration = PendingRegistration::where('email', 'new-member@example.com')->firstOrFail();

        Mail::assertSent(RegistrationConfirmationMail::class, function ($mail) use ($pendingRegistration) {
            return $mail->hasTo('new-member@example.com')
                && $mail->recipientEmail === 'new-member@example.com'
                && str_contains($mail->registrationUrl, "/register/verify/{$pendingRegistration->id}/");
        });
    }

    public function test_existing_email_cannot_receive_a_registration_confirmation_email(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'member@example.com']);

        $this->from('/register')->post('/register/email', [
            'email' => 'member@example.com',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('pending_registrations', [
            'email' => 'member@example.com',
        ]);
        Mail::assertNothingSent();
    }

    public function test_valid_registration_link_starts_main_registration(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'new-member@example.com',
            'token' => Hash::make('valid-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->get("/register/verify/{$pendingRegistration->id}/valid-token")
            ->assertRedirect('/register')
            ->assertSessionHas('pending_registration_id', $pendingRegistration->id);
    }

    public function test_expired_registration_link_returns_to_provisional_registration(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'new-member@example.com',
            'token' => Hash::make('expired-token'),
            'expires_at' => now()->subSecond(),
        ]);

        $this->get("/register/verify/{$pendingRegistration->id}/expired-token")
            ->assertRedirect('/register?expired=1')
            ->assertSessionMissing('pending_registration_id');
    }

    public function test_member_can_update_own_profile(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'nickname' => '既存ニックネーム',
        ]);

        $this->actingAs($user)->patch('/mypage', [
            'nickname' => '変更不可ニックネーム',
            'email' => 'changed@example.com',
            'phone' => '090-9876-5432',
            'prefecture' => '東京都',
            'city' => '新宿区',
            'birthDate' => '1992-03-04',
            'hasPet' => 'none',
            'petBreed' => '',
            'petBreed2' => '',
            'hasFamily' => 'family',
            'familyBirthYears' => ['2010', '2013'],
            'concerns' => 'アレルギーがあります',
            'howFound' => '検索',
            'expectations' => '犬とゆっくり過ごしたいです',
        ])->assertSessionHasNoErrors();

        $updatedUser = $user->fresh();
        $this->assertSame('既存ニックネーム', $updatedUser->nickname);
        $this->assertSame($user->email, $updatedUser->email);
        $this->assertSame('090-9876-5432', $updatedUser->phone);
        $this->assertSame('東京都', $updatedUser->prefecture);
        $this->assertSame('新宿区', $updatedUser->city);
        $this->assertSame('1992-03-04', $updatedUser->birth_date->format('Y-m-d'));
        $this->assertSame(['2010', '2013'], $updatedUser->family_birth_years);
        $this->assertSame('アレルギーがあります', $updatedUser->concerns);
        $this->assertSame('検索', $updatedUser->how_found);
        $this->assertSame('犬とゆっくり過ごしたいです', $updatedUser->expectations);

        $this->actingAs($user)->patch('/mypage', [
            'phone' => $updatedUser->phone,
            'hasPet' => 'none',
            'birthDate' => null,
        ])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->birth_date);
    }

    public function test_member_reservation_creates_pending_reservation_and_server_calculated_billing(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $user = User::factory()->create(['status' => 'active']);
        $checkin = '2026-10-23';
        $checkout = '2026-10-25';
        Availability::create(['date' => $checkin, 'status' => 'available']);
        Availability::create(['date' => now()->parse($checkin)->addDay()->toDateString(), 'status' => 'available']);
        Experience::create([
            'name' => 'DB体験',
            'description' => 'テスト用体験',
            'price' => 4500,
            'price_note' => '¥4,500/人',
            'pricing_type' => 'per_person',
            'requires_reservation' => true,
            'is_active' => true,
        ]);
        $this->mock(GoogleCalendarSyncService::class, function ($mock) {
            $mock->shouldReceive('createReservationEvent')
                ->once()
                ->andThrow(new RuntimeException('Google Calendar unavailable'));
        });

        $this->actingAs($user)->post('/reservations', [
            'checkin' => $checkin,
            'checkout' => $checkout,
            'guests' => 2,
            'pets' => 'none',
            'petDetail' => '',
            'supportPlan' => 'no',
            'experiences' => ['DB体験'],
            'message' => '',
            'grandTotal' => 1,
            'breakdown' => ['fake' => 1],
        ])->assertRedirectContains('/reservation/confirm?reservation=')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('reservationHoldId');

        $reservation = Reservation::firstOrFail();
        $billing = Billing::firstOrFail();

        $this->assertSame($user->id, $reservation->user_id);
        $this->assertSame('pending', $reservation->status);
        $this->assertSame($reservation->id, $billing->reservation_id);
        $this->assertSame(71000, $billing->amount);
        $this->assertSame(10000, $billing->breakdown['deposit']);
        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", ['hold_token' => $reservation->hold_token])
            ->assertRedirect('/reservation/complete')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('reservationComplete.bookingRef', $reservation->reservation_code);
        $this->assertSame('confirmed', $reservation->fresh()->status);
    }

    public function test_confirmation_uses_the_newly_selected_dates_when_an_older_hold_exists(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09'));
        $user = User::factory()->create(['status' => 'active']);
        $details = [
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'yes',
            'experiences' => [],
        ];

        $this->actingAs($user)->post('/reservations', $details + [
            'checkin' => '2026-12-25',
            'checkout' => '2026-12-28',
        ])->assertSessionHasNoErrors();
        $olderReservation = Reservation::firstOrFail();

        $response = $this->post('/reservations', $details + [
            'checkin' => '2027-03-05',
            'checkout' => '2027-03-06',
        ])->assertSessionHasNoErrors();
        $newReservation = Reservation::query()->whereDate('check_in', '2027-03-05')->firstOrFail();

        $this->assertNotSame($olderReservation->id, $newReservation->id);
        $response->assertRedirect('/reservation/confirm?reservation='.$newReservation->id);
        $this->getJson("/reservations/{$newReservation->id}/confirmation")
            ->assertOk()
            ->assertJsonPath('checkin', '2027-03-05')
            ->assertJsonPath('checkout', '2027-03-06')
            ->assertJsonPath('nights', 1);
    }

    public function test_confirmation_details_are_only_available_for_the_owners_active_hold(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-TESTHOLD',
            'user_id' => $owner->id,
            'check_in' => today()->addWeek(),
            'check_out' => today()->addWeek()->addDay(),
            'guests' => 2,
            'has_pet' => 'small2',
            'pet_breed' => '柴犬 / プードル',
            'support_fee' => true,
            'experiences' => [],
            'note' => '確認用',
            'status' => 'pending',
            'hold_expires_at' => now()->addMinutes(30),
            'hold_token' => '550e8400-e29b-41d4-a716-446655440000',
        ]);
        $url = "/reservations/{$reservation->id}/confirmation";

        $this->actingAs($owner)->getJson($url)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('reservationId', $reservation->id)
            ->assertJsonPath('holdToken', $reservation->hold_token)
            ->assertJsonPath('form.petDetail', '柴犬 / プードル')
            ->assertJsonPath('form.message', '確認用');

        $this->actingAs($other)->getJson($url)->assertNotFound();
        $this->actingAs($owner);
        $reservation->update(['hold_expires_at' => now()->subSecond()]);
        $this->getJson($url)->assertNotFound();
        $reservation->update(['hold_expires_at' => now()->addMinute(), 'status' => 'cancelled']);
        $this->getJson($url)->assertNotFound();
        $reservation->update(['status' => 'pending', 'hold_token' => null]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_confirmed_member_reservation_marks_the_following_weekend_for_cleaning(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $user = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2026-10-22', 'status' => 'available']);
        Availability::create(['date' => '2026-10-24', 'status' => 'available']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-10-22',
            'checkout' => '2026-10-23',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", [
            'hold_token' => $reservation->hold_token,
        ])->assertRedirect('/reservation/complete')->assertSessionHasNoErrors();

        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-10-24')->value('status'));
        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-10-25')->value('status'));
        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-10-26')->value('status'));

        $anotherUser = User::factory()->create(['status' => 'active']);
        $this->actingAs($anotherUser)->post('/reservations', [
            'checkin' => '2026-10-24',
            'checkout' => '2026-10-25',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasErrors('checkin');
    }

    public function test_confirmed_member_reservation_marks_a_monday_holiday_for_cleaning(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $user = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2026-10-10', 'status' => 'available']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-10-10',
            'checkout' => '2026-10-11',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", [
            'hold_token' => $reservation->hold_token,
        ])->assertRedirect('/reservation/complete')->assertSessionHasNoErrors();

        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-10-12')->value('status'));
    }

    public function test_sunday_checkout_marks_the_following_non_holiday_monday_for_cleaning(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));
        $user = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-12-26',
            'checkout' => '2026-12-27',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", [
            'hold_token' => $reservation->hold_token,
        ])->assertRedirect('/reservation/complete')->assertSessionHasNoErrors();

        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-12-28')->value('status'));
        $this->assertFalse(Availability::query()->whereDate('date', '2027-01-02')->exists());
    }

    public function test_member_reservation_cannot_confirm_when_monday_cleaning_conflicts_with_another_reservation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));
        $user = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldNotReceive('createReservationEvent'));

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-12-26',
            'checkout' => '2026-12-27',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        Reservation::create([
            'reservation_code' => 'RSV-MONDAY',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-12-28',
            'check_out' => '2026-12-29',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);

        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", [
            'hold_token' => $reservation->hold_token,
        ])->assertSessionHasErrors('reservation');

        $this->assertSame('pending', $reservation->fresh()->status);
        $this->assertFalse(Availability::query()->whereDate('date', '2026-12-28')->exists());
    }

    public function test_monday_checkout_marks_the_following_thursday_for_cleaning(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));
        $user = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2026-12-31', 'status' => 'closed']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-12-27',
            'checkout' => '2026-12-28',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", [
            'hold_token' => $reservation->hold_token,
        ])->assertRedirect('/reservation/complete')->assertSessionHasNoErrors();

        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-12-31')->value('status'));
        $this->assertFalse(Availability::query()->whereDate('date', '2027-01-02')->exists());
        $this->assertFalse(Availability::query()->whereDate('date', '2027-01-03')->exists());
        $this->assertFalse(Availability::query()->whereDate('date', '2027-01-04')->exists());
    }

    public function test_monday_checkout_cannot_confirm_when_thursday_cleaning_conflicts_with_another_reservation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));
        $user = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldNotReceive('createReservationEvent'));

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-12-27',
            'checkout' => '2026-12-28',
            'guests' => 2,
            'pets' => 'none',
            'supportPlan' => 'no',
            'experiences' => [],
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        Reservation::create([
            'reservation_code' => 'RSV-THURSDAY',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2026-12-31',
            'check_out' => '2027-01-01',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);

        $this->actingAs($user)->patch("/reservations/{$reservation->id}/confirm", [
            'hold_token' => $reservation->hold_token,
        ])->assertSessionHasErrors('reservation');

        $this->assertSame('pending', $reservation->fresh()->status);
        $this->assertFalse(Availability::query()->whereDate('date', '2026-12-31')->exists());
    }

    public function test_member_reservation_allows_default_available_dates_without_availability_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $user = User::factory()->create(['status' => 'active']);

        $this->mock(GoogleCalendarSyncService::class, function ($mock) {
            $mock->shouldNotReceive('createReservationEvent');
        });

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-10-23',
            'checkout' => '2026-10-24',
            'guests' => 2,
            'pets' => 'none',
            'petDetail' => '',
            'supportPlan' => 'yes',
            'experiences' => [],
            'message' => '',
            'grandTotal' => 44000,
            'breakdown' => ['fake' => 1],
        ])->assertRedirectContains('/reservation/confirm?reservation=')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('reservationHoldId');

        $this->assertDatabaseHas('reservations', [
            'user_id' => $user->id,
            'check_in' => '2026-10-23 00:00:00',
            'check_out' => '2026-10-24 00:00:00',
            'status' => 'pending',
        ]);
    }

    public function test_existing_pending_reservation_blocks_new_hold_for_same_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $user = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2026-10-09', 'status' => 'booked']);

        $reservation = Reservation::create([
            'reservation_code' => 'RSV-TEST0001',
            'user_id' => $user->id,
            'check_in' => '2026-10-09',
            'check_out' => '2026-10-10',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => true,
            'experiences' => [],
            'status' => 'pending',
        ]);

        Billing::create([
            'billing_code' => 'BIL-TEST0001',
            'reservation_id' => $reservation->id,
            'amount' => 44000,
            'breakdown' => ['deposit' => 10000],
            'status' => 'unpaid',
            'due_date' => '2026-10-16',
        ]);

        $this->mock(GoogleCalendarSyncService::class, function ($mock) {
            $mock->shouldNotReceive('createReservationEvent');
        });

        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-10-09',
            'checkout' => '2026-10-10',
            'guests' => 2,
            'pets' => 'none',
            'petDetail' => '',
            'supportPlan' => 'yes',
            'experiences' => [],
            'message' => '',
            'grandTotal' => 44000,
            'breakdown' => ['fake' => 1],
        ])->assertSessionHasErrors('checkin');

        $this->assertSame(1, Reservation::count());
        $this->assertSame(1, Billing::count());
    }

    public function test_temporary_hold_expires_after_thirty_minutes_and_cannot_be_confirmed(): void
    {
        $this->travelTo(Carbon::parse('2026-10-22 08:00:00', 'Asia/Tokyo'));
        $user = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $payload = [
            'checkin' => '2026-10-23', 'checkout' => '2026-10-24', 'guests' => 2,
            'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ];
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldNotReceive('createReservationEvent'));

        $this->actingAs($user)->post('/reservations', $payload)
            ->assertRedirectContains('/reservation/confirm?reservation=')->assertSessionHasNoErrors();
        $hold = Reservation::firstOrFail();
        $this->assertTrue($hold->hold_expires_at->equalTo(now()->addMinutes(30)));
        $this->actingAs($other)->post('/reservations', $payload)->assertSessionHasErrors('checkin');
        $this->actingAs($other)->patch("/reservations/{$hold->id}/confirm")->assertForbidden();

        $this->travel(30)->minutes();
        $this->actingAs($user)->patch("/reservations/{$hold->id}/confirm", ['hold_token' => $hold->hold_token])->assertSessionHasErrors('reservation');
        $this->actingAs($other)->post('/reservations', $payload)
            ->assertRedirectContains('/reservation/confirm?reservation=')->assertSessionHasNoErrors();
        Reservation::expireHolds();
        $this->assertSame('cancelled', $hold->fresh()->status);
    }

    public function test_cleaning_dates_are_held_for_lodging_and_dayuse_until_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-10-22 08:00:00', 'Asia/Tokyo'));
        config()->set('app.dayuse_enabled', true);
        $member = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $payload = [
            'checkin' => '2026-10-23', 'checkout' => '2026-10-24', 'guests' => 2,
            'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ];
        $this->actingAs($member)->post('/reservations', $payload)->assertSessionHasNoErrors();

        $this->get('/reservation')->assertInertia(fn (Assert $page) => $page
            ->where('availability', fn ($availability) => collect($availability)->contains(
                fn ($item) => $item['date'] === '2026-10-25' && $item['status'] === 'cleaning'
            )));
        $otherPayload = array_merge($payload, ['checkin' => '2026-10-25', 'checkout' => '2026-10-26']);
        $this->actingAs($other)->post('/reservations', $otherPayload)->assertSessionHasErrors('checkin');
        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $other->id, 'check_in' => '2026-10-25', 'check_out' => '2026-10-26',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasErrors('check_in');
        $this->withSession(['admin_user' => $admin->id])->post('/admin/day-use/reservations', [
            'member_db_id' => $other->id, 'use_date' => '2026-10-25', 'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('use_date');

        $this->travel(30)->minutes();
        $this->actingAs($other)->post('/reservations', $otherPayload)
            ->assertRedirectContains('/reservation/confirm?reservation=')->assertSessionHasNoErrors();
    }

    public function test_cleaning_conflict_is_rejected_before_a_hold_is_created(): void
    {
        $this->travelTo(Carbon::parse('2026-10-22 08:00:00', 'Asia/Tokyo'));
        $member = User::factory()->create(['status' => 'active']);
        DayUseReservation::create([
            'reservation_code' => 'DAY-CLEANING',
            'guest_name' => '利用者',
            'use_date' => '2026-10-25',
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);

        $this->actingAs($member)->post('/reservations', [
            'checkin' => '2026-10-23', 'checkout' => '2026-10-24', 'guests' => 2,
            'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ])->assertSessionHasErrors('checkin');
        $this->assertSame(0, Reservation::count());
    }

    public function test_monday_checkout_holds_thursday_and_cancellation_releases_it(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01 08:00:00', 'Asia/Tokyo'));
        $member = User::factory()->create(['status' => 'active']);
        $this->actingAs($member)->post('/reservations', [
            'checkin' => '2026-10-25', 'checkout' => '2026-10-26', 'guests' => 2,
            'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ])->assertSessionHasNoErrors();
        $hold = Reservation::firstOrFail();

        $this->assertContains('2026-10-29', Reservation::activeCleaningHoldDates()->all());
        $this->assertNotContains('2026-10-31', Reservation::activeCleaningHoldDates()->all());
        $this->actingAs($member)->delete("/reservations/{$hold->id}/cancel")->assertSessionHasNoErrors();
        $this->assertNotContains('2026-10-29', Reservation::activeCleaningHoldDates()->all());
    }

    public function test_admin_and_public_dayuse_cannot_book_a_temporary_lodging_hold(): void
    {
        $this->travelTo(Carbon::parse('2026-10-23 01:00:00', 'UTC'));
        config()->set('app.dayuse_enabled', true);
        $member = User::factory()->create(['status' => 'active']);
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        Reservation::create([
            'reservation_code' => 'RSV-HOLD-DAYUSE', 'user_id' => $member->id,
            'check_in' => '2026-10-23', 'check_out' => '2026-10-24', 'guests' => 2,
            'status' => 'pending', 'hold_token' => 'test-hold', 'hold_expires_at' => now()->addMinutes(30),
        ]);

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => '2026-10-23', 'check_out' => '2026-10-24',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasErrors('check_in');
        $this->withSession(['admin_user' => $admin->id])->post('/admin/day-use/reservations', [
            'member_db_id' => $member->id, 'use_date' => '2026-10-23', 'plan' => 'morning',
            'status' => 'confirmed',
        ])->assertSessionHasErrors('use_date');
        $this->actingAs($member, 'dayuse')->post('/dayuse/reservations', [
            'plan' => 'afternoon', 'termsAccepted' => true,
        ])->assertSessionHasErrors('plan');
    }

    public function test_revising_a_hold_invalidates_the_previous_confirmation_screen_without_extending_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-10-22 01:00:00', 'UTC'));
        $user = User::factory()->create(['status' => 'active']);
        $payload = [
            'checkin' => '2026-10-23', 'checkout' => '2026-10-24', 'guests' => 2,
            'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ];
        $this->actingAs($user)->post('/reservations', $payload)->assertSessionHasNoErrors();
        $hold = Reservation::firstOrFail();
        $oldToken = $hold->hold_token;
        $expiresAt = $hold->hold_expires_at->copy();
        $this->travel(10)->minutes();
        $this->actingAs($user)->post('/reservations', array_merge($payload, ['guests' => 3]))->assertSessionHasNoErrors();
        $this->assertSame(1, Reservation::count());
        $this->assertTrue($hold->fresh()->hold_expires_at->equalTo($expiresAt));
        $this->actingAs($user)->patch("/reservations/{$hold->id}/confirm", ['hold_token' => $oldToken])
            ->assertSessionHasErrors('reservation');
        $this->assertSame('pending', $hold->fresh()->status);
    }

    public function test_admin_pending_reservation_has_no_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-10-22 08:00:00', 'Asia/Tokyo'));
        $user = User::factory()->create(['status' => 'active']);
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->actingAs($user)->post('/reservations', [
            'checkin' => '2026-10-23', 'checkout' => '2026-10-24', 'guests' => 2,
            'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ])->assertSessionHasNoErrors();
        $hold = Reservation::firstOrFail();
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('deleteReservationEvent')->once());
        $this->withSession(['admin_user' => $admin->id])
            ->patch("/admin/reservations/{$hold->id}", ['status' => 'pending'])
            ->assertSessionHasNoErrors();
        $this->travel(31)->minutes();
        Reservation::expireHolds();
        $this->assertSame('pending', $hold->fresh()->status);
        $this->assertNull($hold->fresh()->hold_expires_at);
        $this->assertTrue(Reservation::blocking()->whereKey($hold->id)->exists());
    }

    public function test_admin_confirmed_reservation_marks_the_day_after_checkout_for_cleaning(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id,
            'check_in' => '2026-10-23',
            'check_out' => '2026-10-24',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
            'payment' => 'unpaid',
            'pet_fee' => 0,
            'support_fee_amount' => 0,
            'transfer_surcharge' => 0,
            'experiences_total' => 0,
            'deposit' => 10000,
        ])->assertSessionHasNoErrors();

        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-10-25')->value('status'));
    }

    #[DataProvider('adminWeekdayCheckouts')]
    public function test_admin_new_reservation_marks_thursday_for_weekday_checkout(string $checkout): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2027-03-11', 'status' => 'closed']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => Carbon::parse($checkout)->subDay()->toDateString(),
            'check_out' => $checkout, 'guests' => 2, 'has_pet' => 'none', 'support_fee' => false,
            'experiences' => [], 'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasNoErrors();

        $this->assertSame('cleaning', Availability::whereDate('date', '2027-03-11')->value('status'));
        if ($checkout !== '2027-03-10') {
            $this->assertFalse(Availability::query()
                ->whereDate('date', Carbon::parse($checkout)->addDay())
                ->where('status', 'cleaning')
                ->exists());
        }
    }

    public static function adminWeekdayCheckouts(): array
    {
        return [
            'monday' => ['2027-03-08'],
            'tuesday' => ['2027-03-09'],
            'wednesday' => ['2027-03-10'],
        ];
    }

    #[DataProvider('adminReactivationCases')]
    public function test_admin_status_change_marks_the_cleaning_date(string $checkout, string $status, string $cleaningDate): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-REACTIVATE',
            'user_id' => User::factory()->create()->id,
            'check_in' => Carbon::parse($checkout)->subDay()->toDateString(),
            'check_out' => $checkout,
            'guests' => 2,
            'status' => 'cancelled',
        ]);
        Availability::create([
            'date' => $cleaningDate,
            'status' => $checkout === '2027-03-07' ? 'available' : 'closed',
        ]);
        $this->mock(GoogleCalendarSyncService::class, function ($mock) use ($status) {
            $mock->shouldReceive($status === 'pending' ? 'deleteReservationEvent' : 'createReservationEvent')->once();
        });

        $this->withSession(['admin_user' => $admin->id])
            ->patch("/admin/reservations/{$reservation->id}", ['status' => $status])
            ->assertSessionHasNoErrors();

        $this->assertSame($status, $reservation->fresh()->status);
        $this->assertSame('cleaning', Availability::whereDate('date', $cleaningDate)->value('status'));
    }

    public static function adminReactivationCases(): array
    {
        return [
            'monday pending' => ['2027-03-08', 'pending', '2027-03-11'],
            'tuesday confirmed' => ['2027-03-09', 'confirmed', '2027-03-11'],
            'wednesday pending' => ['2027-03-10', 'pending', '2027-03-11'],
            'sunday confirmed' => ['2027-03-07', 'confirmed', '2027-03-08'],
        ];
    }

    public function test_admin_new_reservation_rejects_a_thursday_cleaning_conflict(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        Reservation::create([
            'reservation_code' => 'RSV-CONFLICT', 'user_id' => $member->id,
            'check_in' => '2027-03-11', 'check_out' => '2027-03-12', 'guests' => 2, 'status' => 'confirmed',
        ]);

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => '2027-03-08', 'check_out' => '2027-03-09',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasErrors('check_out');

        $this->assertSame(1, Reservation::count());
    }

    public function test_admin_status_change_rejects_a_thursday_dayuse_cleaning_conflict(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-REACTIVATE', 'user_id' => $member->id,
            'check_in' => '2027-03-08', 'check_out' => '2027-03-09', 'guests' => 2, 'status' => 'cancelled',
        ]);
        DayUseReservation::create([
            'reservation_code' => 'DAY-CONFLICT', 'user_id' => $member->id, 'guest_name' => '会員',
            'use_date' => '2027-03-11', 'plan' => 'morning', 'status' => 'confirmed',
        ]);

        $this->withSession(['admin_user' => $admin->id])
            ->patch("/admin/reservations/{$reservation->id}", ['status' => 'pending'])
            ->assertSessionHasErrors('status');

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertFalse(Availability::query()->whereDate('date', '2027-03-11')->where('status', 'cleaning')->exists());
    }

    public function test_admin_reservation_succeeds_when_google_event_creation_fails(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock
            ->shouldReceive('createReservationEvent')->once()->andThrow(new RuntimeException('Google Calendar unavailable')));

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => '2027-10-22', 'check_out' => '2027-10-23',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasNoErrors()->assertSessionHas('message', '予約を登録しました');

        $reservation = Reservation::firstOrFail();
        $this->assertSame('confirmed', $reservation->status);
        $this->assertNull($reservation->google_calendar_event_id);
        $this->assertNotNull($reservation->billing);
        $this->assertSame('cleaning', Availability::whereDate('date', '2027-10-24')->value('status'));
    }

    public function test_admin_can_confirm_a_reservation_when_google_event_creation_fails(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $reservation = Reservation::create([
            'reservation_code' => 'RSV-ADMIN-RETRY',
            'user_id' => User::factory()->create()->id,
            'check_in' => '2027-10-22',
            'check_out' => '2027-10-23',
            'guests' => 2,
            'status' => 'cancelled',
        ]);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock
            ->shouldReceive('createReservationEvent')->once()->andThrow(new RuntimeException('Google Calendar unavailable')));

        $this->withSession(['admin_user' => $admin->id])
            ->patch("/admin/reservations/{$reservation->id}", ['status' => 'confirmed'])
            ->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertNull($reservation->fresh()->google_calendar_event_id);
    }

    public function test_admin_can_register_a_multi_night_reservation_including_weekdays(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id,
            'check_in' => '2026-12-13',
            'check_out' => '2026-12-18',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
            'payment' => 'unpaid',
            'pet_fee' => 0,
            'support_fee_amount' => 0,
            'transfer_surcharge' => 0,
            'experiences_total' => 0,
            'deposit' => 10000,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Reservation::query()
            ->whereDate('check_in', '2026-12-13')
            ->whereDate('check_out', '2026-12-18')
            ->where('status', 'confirmed')
            ->exists());
        $this->assertSame('cleaning', Availability::query()->whereDate('date', '2026-12-19')->value('status'));
    }

    public function test_admin_reservation_cannot_start_on_a_cleaning_date(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2026-10-24', 'status' => 'cleaning']);

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id,
            'check_in' => '2026-10-24',
            'check_out' => '2026-10-25',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
            'payment' => 'unpaid',
            'pet_fee' => 0,
            'support_fee_amount' => 0,
            'transfer_surcharge' => 0,
            'experiences_total' => 0,
            'deposit' => 10000,
        ])->assertSessionHasErrors('check_in');

        $this->assertSame(0, Reservation::count());
    }

    public function test_admin_reservation_cannot_schedule_cleaning_on_another_reservation(): void
    {
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        Reservation::create([
            'reservation_code' => 'RSV-EXISTING1',
            'user_id' => $member->id,
            'check_in' => '2026-10-25',
            'check_out' => '2026-10-26',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id,
            'check_in' => '2026-10-23',
            'check_out' => '2026-10-24',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
            'payment' => 'unpaid',
            'pet_fee' => 0,
            'support_fee_amount' => 0,
            'transfer_surcharge' => 0,
            'experiences_total' => 0,
            'deposit' => 10000,
        ])->assertSessionHasErrors('check_out');

        $this->assertSame(1, Reservation::count());
    }

    public function test_reservation_page_marks_existing_member_reservations_as_booked(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $user = User::factory()->create(['status' => 'active']);
        Availability::create(['date' => '2026-10-09', 'status' => 'available']);
        Reservation::create([
            'reservation_code' => 'RSV-TEST0001',
            'user_id' => $user->id,
            'check_in' => '2026-10-09',
            'check_out' => '2026-10-10',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'pending',
        ]);

        $this->get('/reservation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'reservation')
                ->where('availability.0.date', '2026-10-09')
                ->where('availability.0.status', 'booked')
                ->where('availability.1.date', '2026-10-10')
                ->where('availability.1.status', 'booked'));
    }

    #[DataProvider('bookingPeriodCases')]
    public function test_reservation_page_uses_japan_time_for_booking_period(
        string $now,
        string $start,
        string $end,
    ): void {
        $this->travelTo(Carbon::parse($now, 'UTC'));

        $this->get('/reservation')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookingPeriod.start', $start)
                ->where('bookingPeriod.end', $end));
    }

    public static function bookingPeriodCases(): array
    {
        return [
            'year boundary' => ['2026-12-09 07:00:00', '2026-12-10', '2027-06-30'],
            'leap year month end' => ['2027-08-31 12:00:00', '2027-09-01', '2028-02-29'],
            'japan date after midnight' => ['2026-12-31 15:30:00', '2027-01-02', '2027-07-31'],
            'last day before midnight' => ['2026-12-31 14:30:00', '2027-01-01', '2027-06-30'],
        ];
    }

    public function test_member_reservation_enforces_booking_period_in_japan_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-06 15:30:00', 'UTC'));
        $user = User::factory()->create(['status' => 'active']);
        $payload = ['guests' => 2, 'pets' => 'none', 'supportPlan' => 'no', 'experiences' => []];

        $this->actingAs($user)->post('/reservations', $payload + [
            'checkin' => '2026-11-06', 'checkout' => '2026-11-07',
        ])->assertSessionHasErrors('checkin');
        $this->post('/reservations', $payload + [
            'checkin' => '2026-11-07', 'checkout' => '2026-11-08',
        ])->assertSessionHasErrors('checkin');
        $this->post('/reservations', $payload + [
            'checkin' => '2026-11-08', 'checkout' => '2026-11-09',
        ])->assertSessionHasNoErrors();
        $this->post('/reservations', $payload + [
            'checkin' => '2027-05-30', 'checkout' => '2027-05-31',
        ])->assertSessionHasNoErrors();
        $this->post('/reservations', $payload + [
            'checkin' => '2027-05-31', 'checkout' => '2027-06-01',
        ])->assertSessionHasErrors('checkout');
        $this->post('/reservations', $payload + [
            'checkin' => '2027-06-01', 'checkout' => '2027-06-02',
        ])->assertSessionHasErrors(['checkin', 'checkout']);

        $this->assertSame(2, Reservation::count());
    }

    public function test_admin_can_create_reservation_with_checkin_today(): void
    {
        $this->travelTo(Carbon::parse('2026-11-07 10:00:00', 'Asia/Tokyo'));
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        $member = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('createReservationEvent')->once());

        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => '2026-11-07', 'check_out' => '2026-11-08',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', ['user_id' => $member->id, 'check_in' => '2026-11-07 00:00:00']);
    }

    public function test_lodging_reservations_cannot_overlap_on_a_checkout_date(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $member = User::factory()->create(['status' => 'active']);
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        Availability::create(['date' => '2026-10-22', 'status' => 'available']);
        Reservation::create([
            'reservation_code' => 'RSV-BOUNDARY',
            'user_id' => $member->id,
            'check_in' => '2026-10-23',
            'check_out' => '2026-10-24',
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);
        $payload = ['guests' => 2, 'pets' => 'none', 'supportPlan' => 'no', 'experiences' => []];

        $this->actingAs($member)->post('/reservations', $payload + [
            'checkin' => '2026-10-24', 'checkout' => '2026-10-25',
        ])->assertSessionHasErrors('checkin');
        $this->actingAs($member)->post('/reservations', $payload + [
            'checkin' => '2026-10-22', 'checkout' => '2026-10-23',
        ])->assertSessionHasErrors('checkin');
        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => '2026-10-24', 'check_out' => '2026-10-25',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasErrors('check_in');
        $this->assertSame(1, Reservation::count());
    }

    public function test_lodging_checkout_cannot_overlap_a_day_use_reservation(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01'));
        $member = User::factory()->create(['status' => 'active']);
        $admin = Admin::create(['name' => '管理者', 'email' => 'admin@example.com', 'password' => 'password']);
        DayUseReservation::create([
            'reservation_code' => 'DAY-CHECKOUT',
            'user_id' => $member->id,
            'guest_name' => '時間貸し利用者',
            'use_date' => '2026-10-24',
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);

        $this->actingAs($member)->post('/reservations', [
            'checkin' => '2026-10-23', 'checkout' => '2026-10-24',
            'guests' => 2, 'pets' => 'none', 'supportPlan' => 'no', 'experiences' => [],
        ])->assertSessionHasErrors('checkin');
        $this->withSession(['admin_user' => $admin->id])->post('/admin/reservations', [
            'member_db_id' => $member->id, 'check_in' => '2026-10-23', 'check_out' => '2026-10-24',
            'guests' => 2, 'has_pet' => 'none', 'support_fee' => false, 'experiences' => [],
            'status' => 'confirmed', 'payment' => 'unpaid', 'pet_fee' => 0,
            'support_fee_amount' => 0, 'transfer_surcharge' => 0, 'experiences_total' => 0, 'deposit' => 10000,
        ])->assertSessionHasErrors('check_in');

        $this->assertSame(0, Reservation::count());
    }

    public function test_guest_news_list_hides_member_only_announcements(): void
    {
        $topNews = News::create([
            'title' => '公開のお知らせ',
            'content' => '公開内容',
            'target' => 'top',
            'status' => 'published',
            'publish_date' => today()->subDay(),
        ]);
        $bothNews = News::create([
            'title' => '共通のお知らせ',
            'content' => '共通内容',
            'target' => 'both',
            'status' => 'published',
            'publish_date' => today(),
        ]);
        News::create([
            'title' => '会員向けのお知らせ',
            'content' => '会員向け内容',
            'target' => 'mypage',
            'status' => 'published',
            'publish_date' => today(),
        ]);

        $this->get('/news')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->has('news', 2)
                ->where('news.0.id', $bothNews->id)
                ->where('news.1.id', $topNews->id));
    }

    public function test_dayuse_page_reports_today_lodging_reservation(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        Reservation::create([
            'reservation_code' => 'RSV-TEST0002',
            'user_id' => $user->id,
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDay()->toDateString(),
            'guests' => 2,
            'has_pet' => 'none',
            'support_fee' => false,
            'experiences' => [],
            'status' => 'confirmed',
        ]);

        $this->get('/dayuse')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'dayuse')
                ->where('dayUseIsLodgingBooked', true));
    }

    public function test_dayuse_member_pages_use_a_separate_login_guard(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'web')
            ->get('/dayuse/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'dayuse-login')
                ->where('auth.user', null));

        $this->get('/mypage')->assertOk();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertGuest('dayuse');
    }

    public function test_lodging_login_page_does_not_use_dayuse_login_state(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'dayuse')
            ->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'login')
                ->where('auth.user', null));

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($user, 'dayuse');
    }

    public function test_active_member_can_log_in_only_to_dayuse_guard(): void
    {
        $user = User::factory()->create([
            'email' => 'dayuse@example.com',
            'password' => 'password123',
            'status' => 'active',
        ]);

        $this->post('/dayuse/login', [
            'email' => 'dayuse@example.com',
            'password' => 'password123',
            'redirect' => '/mypage',
        ])->assertRedirect('/dayuse/mypage');

        $this->assertAuthenticatedAs($user, 'dayuse');
        $this->assertGuest('web');
    }

    public function test_dayuse_login_redirects_to_selected_reservation_plan(): void
    {
        $user = User::factory()->create([
            'email' => 'dayuse-redirect@example.com',
            'password' => 'password123',
            'status' => 'active',
        ]);

        $this->post('/dayuse/login', [
            'email' => 'dayuse-redirect@example.com',
            'password' => 'password123',
            'redirect' => '/dayuse/reservation?plan=afternoon',
        ])->assertRedirect('/dayuse/reservation?plan=afternoon');

        $this->assertAuthenticatedAs($user, 'dayuse');
    }

    public function test_dayuse_registration_keeps_selected_reservation_plan(): void
    {
        Mail::fake();
        $redirect = '/dayuse/reservation?plan=afternoon';
        $registrationUrl = null;

        $this->from('/dayuse/register')->post('/dayuse/register/email', [
            'email' => 'dayuse-redirect-new@example.com',
            'redirect' => $redirect,
        ])->assertRedirect('/dayuse/register');

        $pendingRegistration = PendingRegistration::where(
            'email',
            'dayuse-redirect-new@example.com',
        )->firstOrFail();

        Mail::assertSent(RegistrationConfirmationMail::class, function ($mail) use ($redirect, &$registrationUrl) {
            $registrationUrl = $mail->registrationUrl;

            return str_contains(
                $mail->registrationUrl,
                'redirect='.urlencode($redirect),
            );
        });

        $this->get("/dayuse/register/verify/{$pendingRegistration->id}/invalid-token?redirect=".urlencode($redirect))
            ->assertRedirect(route('dayuse.register', [
                'expired' => 1,
                'redirect' => $redirect,
            ]));
        $this->get($registrationUrl)
            ->assertRedirect(route('dayuse.register', [
                'redirect' => $redirect,
            ]))
            ->assertSessionHas(
                'dayuse_pending_registration_id',
                $pendingRegistration->id,
            );
    }

    public function test_dayuse_registration_authenticates_only_the_dayuse_guard(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'dayuse-new@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession([
            'dayuse_pending_registration_id' => $pendingRegistration->id,
        ])->from('/dayuse/register')->post('/dayuse/register', [
            'nickname' => '時間貸し会員',
            'password' => 'Abcdef1!',
            'password_confirmation' => 'Abcdef1!',
            'phone' => '090-1234-5678',
            'hasPet' => 'none',
            'privacyAccepted' => true,
        ])->assertRedirect('/dayuse/mypage')
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'dayuse-new@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user, 'dayuse');
        $this->assertGuest('web');
    }

    public function test_dayuse_registration_rejects_nickname_used_by_a_lodging_member(): void
    {
        User::factory()->create(['nickname' => 'ﾃｽﾄA']);
        $pendingRegistration = PendingRegistration::create([
            'email' => 'dayuse-duplicate-nickname@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession([
            'dayuse_pending_registration_id' => $pendingRegistration->id,
        ])->from('/dayuse/register')->post('/dayuse/register', [
            'nickname' => 'テストＡ',
            'password' => 'ValidPass1!',
            'password_confirmation' => 'ValidPass1!',
            'phone' => '090-1234-5678',
            'hasPet' => 'none',
            'privacyAccepted' => true,
        ])->assertSessionHasErrors('nickname');

        $this->assertDatabaseMissing('users', [
            'email' => 'dayuse-duplicate-nickname@example.com',
        ]);
    }

    public function test_dayuse_registration_rejects_email_used_by_a_lodging_member(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'shared-member@example.com']);

        $this->from('/dayuse/register')->post('/dayuse/register/email', [
            'email' => 'shared-member@example.com',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('pending_registrations', [
            'email' => 'shared-member@example.com',
        ]);
        Mail::assertNothingSent();
    }

    public function test_dayuse_registration_redirects_to_selected_reservation_plan(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'dayuse-register-redirect@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession([
            'dayuse_pending_registration_id' => $pendingRegistration->id,
        ])->from('/dayuse/register')->post('/dayuse/register', [
            'nickname' => '時間貸し遷移会員',
            'password' => 'Abcdef1!',
            'password_confirmation' => 'Abcdef1!',
            'phone' => '090-1234-5678',
            'hasPet' => 'none',
            'privacyAccepted' => true,
            'redirect' => '/dayuse/reservation?plan=afternoon',
        ])->assertRedirect('/dayuse/reservation?plan=afternoon')
            ->assertSessionHasNoErrors();
    }

    public function test_dayuse_registration_validation_messages_are_japanese(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'dayuse-validation@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $response = $this->withSession([
            'dayuse_pending_registration_id' => $pendingRegistration->id,
        ])->from('/dayuse/register')->post('/dayuse/register', [
            'nickname' => '',
            'password' => '',
            'password_confirmation' => '',
            'phone' => '',
            'hasPet' => 'none',
        ]);

        $response->assertSessionHasErrors([
            'nickname' => 'ニックネームを入力してください。',
            'password' => 'パスワードを入力してください。',
            'phone' => '電話番号を入力してください。',
        ]);
    }

    public function test_dayuse_registration_requires_privacy_consent(): void
    {
        $pendingRegistration = PendingRegistration::create([
            'email' => 'dayuse-privacy-consent@example.com',
            'token' => Hash::make('test-token'),
            'expires_at' => now()->addHour(),
        ]);

        $this->withSession([
            'dayuse_pending_registration_id' => $pendingRegistration->id,
        ])->from('/dayuse/register')->post('/dayuse/register', [
            'nickname' => '個人情報同意なし',
            'password' => 'Abcdef1!',
            'password_confirmation' => 'Abcdef1!',
            'phone' => '090-1234-5678',
            'hasPet' => 'none',
        ])->assertSessionHasErrors([
            'privacyAccepted' => '個人情報の取り扱いに同意してください。',
        ]);

        $this->assertDatabaseMissing('users', [
            'email' => 'dayuse-privacy-consent@example.com',
        ]);
    }

    public function test_dayuse_terms_page_uses_the_published_fixed_page(): void
    {
        Page::create([
            'title' => '時間貸し利用規約',
            'slug' => 'dayuse-terms',
            'content' => '# 時間貸し利用規約',
            'status' => 'published',
        ]);

        $this->get('/dayuse/terms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'dayuse-terms')
                ->where('fixedPage.title', '時間貸し利用規約'));
    }

    #[DataProvider('logoutEndpoints')]
    public function test_logout_destroys_old_database_session_and_preserves_other_logins(
        string $logoutUrl,
        string $protectedUrl,
        string $expectedRedirect,
        string $loggedOutGuard,
    ): void {
        config(['session.driver' => 'database']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');

        $user = User::factory()->create(['status' => 'active']);
        $session = app('session.store');
        app('auth')->forgetGuards();
        $session->start();
        app('auth')->guard('web')->login($user);
        app('auth')->guard('dayuse')->login($user);
        $session->put('admin_user', ['id' => 1]);
        $oldId = $session->getId();
        $session->save();
        $this->assertDatabaseHas('sessions', ['id' => $oldId]);

        app('auth')->forgetGuards();
        $this->withCookie(config('session.cookie'), $oldId)->post($logoutUrl)->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => $oldId]);
        if ($loggedOutGuard !== 'web') {
            $this->assertAuthenticatedAs($user, 'web');
        }
        if ($loggedOutGuard !== 'dayuse') {
            $this->assertAuthenticatedAs($user, 'dayuse');
        }
        if ($loggedOutGuard !== 'admin') {
            $this->assertSame(['id' => 1], session('admin_user'));
        }

        app('auth')->forgetGuards();
        $this->withCookie(config('session.cookie'), $oldId)
            ->get($protectedUrl)
            ->assertRedirect($expectedRedirect);
    }

    public static function logoutEndpoints(): array
    {
        return [
            'lodging' => ['/logout', '/mypage', '/login', 'web'],
            'dayuse' => ['/dayuse/logout', '/dayuse/mypage', '/dayuse/login?redirect=%2Fdayuse%2Fmypage', 'dayuse'],
            'admin' => ['/admin/logout', '/admin/accounts', '/admin', 'admin'],
        ];
    }

    public function test_dayuse_logout_preserves_lodging_login_state(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'web')
            ->actingAs($user, 'dayuse')
            ->post('/dayuse/logout')
            ->assertRedirect('/dayuse');

        $this->assertGuest('dayuse');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_dayuse_mypage_shows_only_dayuse_reservations_for_the_member(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $otherUser = User::factory()->create(['status' => 'active']);
        $ownReservation = DayUseReservation::create([
            'reservation_code' => 'DAY-OWN0001',
            'user_id' => $user->id,
            'guest_name' => $user->nickname ?: '時間貸し会員',
            'use_date' => today(),
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        DayUseReservation::create([
            'reservation_code' => 'DAY-OTHER01',
            'user_id' => $otherUser->id,
            'guest_name' => $otherUser->nickname ?: '別の会員',
            'use_date' => today(),
            'plan' => 'afternoon',
            'status' => 'confirmed',
        ]);

        $this->actingAs($user, 'dayuse')
            ->get('/dayuse/mypage')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'dayuse-mypage')
                ->has('reservations', 1)
                ->where('reservations.0.id', $ownReservation->reservation_code));
    }

    public function test_dayuse_cancel_deadline_is_returned_in_japan_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:00:00', 'UTC'));
        $user = User::factory()->create(['status' => 'active']);

        try {
            DayUseReservation::create([
                'reservation_code' => 'DAY-JST0001',
                'user_id' => $user->id,
                'guest_name' => $user->nickname ?: '時間貸し会員',
                'use_date' => today(),
                'plan' => 'morning',
                'status' => 'confirmed',
            ]);

            $this->actingAs($user, 'dayuse')
                ->get('/dayuse/mypage')
                ->assertInertia(fn (Assert $page) => $page
                    ->where('reservations.0.cancelDeadline', '2026-12-07 19:00'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_authenticated_dayuse_member_can_open_selected_plan_reservation_page(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'dayuse')
            ->get('/dayuse/reservation?plan=afternoon')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->where('page', 'dayuse-reservation')
                ->where('reservationPlan', 'afternoon'));
    }

    public function test_dayuse_reservation_requires_terms_consent(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'dayuse')
            ->post('/dayuse/reservations', ['plan' => 'morning'])
            ->assertSessionHasErrors([
                'termsAccepted' => '時間貸し利用規約に同意してください。',
            ]);

        $this->assertSame(0, DayUseReservation::count());
    }

    public function test_dayuse_reservation_page_rejects_guests_and_unknown_plans(): void
    {
        $this->get('/dayuse/reservation?plan=morning')
            ->assertRedirect('/dayuse/login?redirect=%2Fdayuse%2Freservation%3Fplan%3Dmorning');

        $user = User::factory()->create(['status' => 'active']);
        $this->actingAs($user, 'dayuse')
            ->get('/dayuse/reservation?plan=unknown')
            ->assertNotFound();
    }

    public function test_dayuse_member_can_confirm_only_one_reservation_for_today(): void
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
                'id' => 'day-use-member-event',
            ]),
        ]);
        DayUseSetting::current()->update([
            'winter_start_month' => 1,
            'winter_end_month' => 3,
        ]);
        $user = User::factory()->create(['status' => 'active']);
        Carbon::setTestNow(Carbon::parse('2026-12-06 23:00:00', 'UTC'));

        try {
            $this->actingAs($user, 'dayuse')
                ->post('/dayuse/reservations', ['plan' => 'morning', 'termsAccepted' => true])
                ->assertRedirect('/dayuse/mypage')
                ->assertSessionHasNoErrors();

            $this->actingAs($user, 'dayuse')
                ->post('/dayuse/reservations', ['plan' => 'afternoon', 'termsAccepted' => true])
                ->assertSessionHasErrors('plan');

            $reservation = DayUseReservation::where('user_id', $user->id)->firstOrFail();
            $this->assertSame('confirmed', $reservation->status);
            $this->assertSame('2026-12-07', $reservation->use_date->toDateString());
            $this->assertSame('day-use-member-event', $reservation->google_calendar_event_id);
            $this->assertDatabaseCount('day_use_reservations', 1);
            Http::assertSent(fn ($request) => $request->method() === 'POST'
                && str_contains($request->url(), '/calendar/v3/calendars/')
                && $request['summary'] === 'エルボスケ 時間貸し 午前'
                && $request['start']['date'] === '2026-12-07');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dayuse_morning_and_full_day_close_at_nine_in_japan_time(): void
    {
        DayUseSetting::current()->update([
            'winter_start_month' => 1,
            'winter_end_month' => 3,
        ]);
        $user = User::factory()->create(['status' => 'active']);
        Carbon::setTestNow(Carbon::parse('2026-12-07 00:00:00', 'UTC'));

        try {
            $this->actingAs($user, 'dayuse')
                ->post('/dayuse/reservations', ['plan' => 'morning', 'termsAccepted' => true])
                ->assertSessionHasErrors('plan');

            $this->assertSame(0, DayUseReservation::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dayuse_all_plans_close_at_thirteen_in_japan_time(): void
    {
        DayUseSetting::current()->update([
            'winter_start_month' => 1,
            'winter_end_month' => 3,
        ]);
        $user = User::factory()->create(['status' => 'active']);
        Carbon::setTestNow(Carbon::parse('2026-12-07 04:00:00', 'UTC'));

        try {
            $this->actingAs($user, 'dayuse')
                ->post('/dayuse/reservations', ['plan' => 'afternoon', 'termsAccepted' => true])
                ->assertSessionHasErrors('plan');

            $this->assertSame(0, DayUseReservation::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    #[DataProvider('dayuseBookingCutoffs')]
    public function test_dayuse_booking_cutoffs_use_japan_time(string $time, string $plan, bool $allowed): void
    {
        $this->travelTo(Carbon::parse('2026-10-23 '.$time, 'Asia/Tokyo'));
        DayUseSetting::current()->update(['winter_start_month' => 1, 'winter_end_month' => 3]);
        $user = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, function ($mock) use ($allowed) {
            $expectation = $mock->shouldReceive('createDayUseReservationEvent');
            $allowed ? $expectation->once() : $expectation->never();
        });

        $response = $this->actingAs($user, 'dayuse')->post('/dayuse/reservations', [
            'plan' => $plan, 'termsAccepted' => true,
        ]);
        if ($allowed) {
            $response->assertRedirect('/dayuse/mypage')->assertSessionHasNoErrors();
        } else {
            $response->assertSessionHasErrors('plan');
        }
    }

    public static function dayuseBookingCutoffs(): array
    {
        return [
            'morning before 9' => ['08:59:00', 'morning', true],
            'morning at 9' => ['09:00:00', 'morning', false],
            'full day at 9' => ['09:00:00', 'full_day', false],
            'afternoon before 13' => ['12:59:00', 'afternoon', true],
            'afternoon at 13' => ['13:00:00', 'afternoon', false],
        ];
    }

    #[DataProvider('dayuseWinterBoundaryCases')]
    public function test_dayuse_winter_month_uses_japan_date(string $date, bool $allowed): void
    {
        $this->travelTo(Carbon::parse($date.' 08:00:00', 'Asia/Tokyo'));
        DayUseSetting::current()->update(['winter_start_month' => 12, 'winter_end_month' => 3]);
        $user = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, function ($mock) use ($allowed) {
            $expectation = $mock->shouldReceive('createDayUseReservationEvent');
            $allowed ? $expectation->once() : $expectation->never();
        });

        $response = $this->actingAs($user, 'dayuse')->post('/dayuse/reservations', [
            'plan' => 'morning', 'termsAccepted' => true,
        ]);
        if ($allowed) {
            $response->assertRedirect('/dayuse/mypage')->assertSessionHasNoErrors();
        } else {
            $response->assertSessionHasErrors(['plan' => '冬季休業期間のため予約できません。']);
        }
    }

    public static function dayuseWinterBoundaryCases(): array
    {
        return [
            'winter begins' => ['2026-12-01', false],
            'winter ends' => ['2027-04-01', true],
        ];
    }

    public function test_dayuse_reservation_blocks_lodging_reservation_on_same_date(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        DayUseReservation::create([
            'reservation_code' => 'DAY-BLOCK01',
            'user_id' => $user->id,
            'guest_name' => $user->nickname ?: '時間貸し会員',
            'use_date' => today()->addDay(),
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        Availability::create([
            'date' => today()->addDay()->toDateString(),
            'status' => 'available',
            'source' => null,
        ]);
        Availability::create([
            'date' => today()->addDays(2)->toDateString(),
            'status' => 'available',
            'source' => null,
        ]);

        $this->actingAs($user, 'web')
            ->post('/reservations', [
                'checkin' => today()->addDay()->toDateString(),
                'checkout' => today()->addDays(2)->toDateString(),
                'guests' => 2,
                'pets' => 'none',
                'supportPlan' => 'no',
                'experiences' => [],
                'message' => '',
            ])
            ->assertSessionHasErrors('checkin');
    }

    public function test_dayuse_member_can_cancel_within_two_hours(): void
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
        DayUseSetting::current()->update([
            'winter_start_month' => 1,
            'winter_end_month' => 3,
        ]);
        $user = User::factory()->create(['status' => 'active']);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-CANCEL01',
            'user_id' => $user->id,
            'guest_name' => $user->nickname ?: '時間貸し会員',
            'use_date' => today(),
            'plan' => 'morning',
            'status' => 'confirmed',
            'google_calendar_event_id' => 'day-use-member-event',
            'created_at' => now()->subMinutes(90),
            'updated_at' => now()->subMinutes(90),
        ]);

        $this->actingAs($user, 'dayuse')
            ->delete("/dayuse/reservations/{$reservation->id}")
            ->assertRedirect('/dayuse/mypage');

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertNull($reservation->fresh()->google_calendar_event_id);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/events/day-use-member-event'));
    }

    public function test_dayuse_member_cannot_cancel_after_two_hours(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-CANCEL02',
            'user_id' => $user->id,
            'guest_name' => $user->nickname ?: '時間貸し会員',
            'use_date' => today(),
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        $reservation->forceFill([
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(3),
        ])->save();

        $this->actingAs($user, 'dayuse')
            ->delete("/dayuse/reservations/{$reservation->id}")
            ->assertSessionHasErrors('cancel');

        $this->assertSame('confirmed', $reservation->fresh()->status);
    }

    public function test_cancelled_morning_reservation_reopens_only_afternoon_before_thirteen(): void
    {
        $this->travelTo(Carbon::parse('2026-10-23 08:30:00', 'Asia/Tokyo'));
        DayUseSetting::current()->update([
            'winter_start_month' => 1,
            'winter_end_month' => 3,
        ]);
        $user = User::factory()->create(['status' => 'active']);
        $this->mock(GoogleCalendarSyncService::class, function ($mock) {
            $mock->shouldReceive('createDayUseReservationEvent')->twice();
            $mock->shouldReceive('deleteDayUseReservationEvent')->once();
        });

        $this->actingAs($user, 'dayuse')
            ->post('/dayuse/reservations', ['plan' => 'morning', 'termsAccepted' => true])
            ->assertRedirect('/dayuse/mypage')->assertSessionHasNoErrors();

        $morning = DayUseReservation::firstOrFail();
        $this->assertSame('2026-10-23', $morning->use_date->toDateString());
        $this->get('/dayuse')->assertInertia(fn (Assert $page) => $page->where('dayUseIsBooked', true));
        $this->actingAs($user, 'dayuse')
            ->delete("/dayuse/reservations/{$morning->id}")
            ->assertRedirect('/dayuse/mypage');

        $this->get('/dayuse')->assertInertia(fn (Assert $page) => $page->where('dayUseAfternoonOnly', true));
        $this->actingAs($user, 'dayuse')
            ->post('/dayuse/reservations', ['plan' => 'full_day', 'termsAccepted' => true])
            ->assertSessionHasErrors(['plan' => '午前予約のキャンセル後は午後プランのみ予約できます。']);

        $this->travel(45)->minutes();
        $this->actingAs($user, 'dayuse')
            ->post('/dayuse/reservations', ['plan' => 'afternoon', 'termsAccepted' => true])
            ->assertRedirect('/dayuse/mypage')
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-10-23', DayUseReservation::where('plan', 'afternoon')->firstOrFail()->use_date->toDateString());
    }

    #[DataProvider('dayuseCancellationTimes')]
    public function test_dayuse_cancellation_message_and_page_use_japan_time(
        string $time,
        string $message,
        bool $afternoonOnly,
    ): void {
        $this->travelTo(Carbon::parse('2026-10-23 '.$time, 'Asia/Tokyo'));
        $user = User::factory()->create(['status' => 'active']);
        $reservation = DayUseReservation::create([
            'reservation_code' => 'DAY-JAPAN-TIME',
            'user_id' => $user->id,
            'guest_name' => '時間貸し会員',
            'use_date' => '2026-10-23',
            'plan' => 'morning',
            'status' => 'confirmed',
        ]);
        $this->mock(GoogleCalendarSyncService::class, fn ($mock) => $mock->shouldReceive('deleteDayUseReservationEvent')->once());

        $this->actingAs($user, 'dayuse')->delete("/dayuse/reservations/{$reservation->id}")
            ->assertRedirect('/dayuse/mypage')->assertSessionHas('message', $message);
        $this->get('/dayuse')->assertInertia(fn (Assert $page) => $page
            ->where('dayUseAfternoonOnly', $afternoonOnly)
            ->where('dayUseAfterCancellationClosed', ! $afternoonOnly));
    }

    public static function dayuseCancellationTimes(): array
    {
        return [
            'before 13' => ['12:59:00', '予約をキャンセルしました。13:00前のため、午後枠を再度予約できます。', true],
            'at 13' => ['13:00:00', '予約をキャンセルしました。本日は13:00を過ぎているため、新規予約はできません。', false],
        ];
    }

    public function test_dayuse_respects_lodging_booking_on_japan_date_before_utc_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-10-23 08:30:00', 'Asia/Tokyo'));
        DayUseSetting::current()->update(['winter_start_month' => 1, 'winter_end_month' => 3]);
        $user = User::factory()->create(['status' => 'active']);
        Reservation::create([
            'reservation_code' => 'RSV-JAPAN-DATE',
            'user_id' => $user->id,
            'check_in' => '2026-10-23',
            'check_out' => '2026-10-24',
            'guests' => 2,
            'status' => 'confirmed',
        ]);

        $this->get('/dayuse')->assertInertia(fn (Assert $page) => $page->where('dayUseIsLodgingBooked', true));
        $this->actingAs($user, 'dayuse')->post('/dayuse/reservations', [
            'plan' => 'morning', 'termsAccepted' => true,
        ])->assertSessionHasErrors(['plan' => '本日は既に予約が入っているため、時間貸しを予約できません。']);
    }

    public function test_dayuse_respects_cleaning_hold_on_japan_date_before_utc_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-10-29 08:30:00', 'Asia/Tokyo'));
        DayUseSetting::current()->update(['winter_start_month' => 1, 'winter_end_month' => 3]);
        $user = User::factory()->create(['status' => 'active']);
        Reservation::create([
            'reservation_code' => 'RSV-JAPAN-CLEANING',
            'user_id' => $user->id,
            'check_in' => '2026-10-25',
            'check_out' => '2026-10-26',
            'guests' => 2,
            'status' => 'pending',
            'hold_expires_at' => now()->addMinutes(30),
        ]);

        $this->get('/dayuse')->assertInertia(fn (Assert $page) => $page->where('dayUseIsLodgingBooked', true));
        $this->actingAs($user, 'dayuse')->post('/dayuse/reservations', [
            'plan' => 'morning', 'termsAccepted' => true,
        ])->assertSessionHasErrors(['plan' => '本日は既に予約が入っているため、時間貸しを予約できません。']);
    }

    public function test_dayuse_withdrawal_disables_lodging_and_dayuse_login(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'web')
            ->actingAs($user, 'dayuse')
            ->delete('/dayuse/mypage')
            ->assertRedirect('/dayuse');

        $this->assertSame('withdrawn', $user->fresh()->status);
        $this->assertGuest('web');
        $this->assertGuest('dayuse');
    }

    public function test_lodging_withdrawal_disables_lodging_and_dayuse_login(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user, 'web')
            ->actingAs($user, 'dayuse')
            ->delete('/mypage')
            ->assertRedirect('/');

        $this->assertSame('withdrawn', $user->fresh()->status);
        $this->assertGuest('web');
        $this->assertGuest('dayuse');
    }

    public function test_authenticated_news_list_includes_member_only_announcements(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $memberNews = News::create([
            'title' => '会員向けのお知らせ',
            'content' => '会員向け内容',
            'target' => 'mypage',
            'status' => 'published',
            'publish_date' => today(),
        ]);

        $this->actingAs($user)->get('/news')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Page')
                ->has('news', 1)
                ->where('news.0.id', $memberNews->id));
    }
}
