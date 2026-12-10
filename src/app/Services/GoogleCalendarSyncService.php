<?php

namespace App\Services;

use App\Mail\GoogleCalendarReservationConflictMail;
use App\Models\Admin;
use App\Models\Availability;
use App\Models\DayUseReservation;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class GoogleCalendarSyncService
{
    private const SOURCE = 'google_calendar';

    private array $lastConflictDates = [];

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function defaultSyncPeriod(): array
    {
        $timezone = config('services.google_calendar.timezone') ?: 'Asia/Tokyo';
        $start = CarbonImmutable::today($timezone)->startOfMonth();

        return [$start, $start->addMonths(6)->endOfMonth()];
    }

    public function sync(CarbonImmutable $start, CarbonImmutable $end): int
    {
        if ($end->isBefore($start)) {
            throw new RuntimeException('同期終了日は開始日以降にしてください。');
        }

        $failedReservations = $this->retryMissingReservationEvents($start, $end);
        [$blockedDates, $conflictCandidateDates] = $this->calendarDates($start, $end);
        $this->lastConflictDates = $this->conflictedReservationDates($conflictCandidateDates);
        $conflictedDates = $this->lastConflictDates;

        DB::transaction(function () use ($start, $end, $blockedDates) {
            Reservation::lockBooking();
            Availability::query()
                ->where('source', self::SOURCE)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->lockForUpdate()
                ->get()
                ->each(function (Availability $availability) {
                    if ($availability->google_cleaning_backup !== null) {
                        $availability->update([
                            'status' => 'cleaning',
                            'note' => $availability->google_cleaning_backup['note'],
                            'source' => $availability->google_cleaning_backup['source'],
                            'google_cleaning_backup' => null,
                        ]);
                    } else {
                        $availability->delete();
                    }
                });

            foreach ($blockedDates as $date) {
                $availability = Availability::query()
                    ->whereDate('date', $date)
                    ->first();

                if ($availability?->status === 'manual_blocked' && $availability->source !== self::SOURCE) {
                    continue;
                }

                $values = [
                    'status' => 'manual_blocked',
                    'note' => 'Googleカレンダーの予定により予約不可',
                    'source' => self::SOURCE,
                    'google_cleaning_backup' => $availability?->status === 'cleaning'
                        ? ['note' => $availability->note, 'source' => $availability->source]
                        : null,
                ];

                if ($availability) {
                    $availability->update($values);
                } else {
                    Availability::create(['date' => $date] + $values);
                }
            }
        });

        if (! empty($conflictedDates)) {
            $adminEmails = Admin::query()
                ->whereNotNull('email')
                ->pluck('email')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (! empty($adminEmails)) {
                Mail::to($adminEmails)->send(new GoogleCalendarReservationConflictMail($conflictedDates));
            }
        }

        if ($failedReservations > 0) {
            throw new RuntimeException("Googleカレンダーへの予約予定の再登録に{$failedReservations}件失敗しました。");
        }

        return count($blockedDates);
    }

    /**
     * @return array<int, string>
     */
    public function lastConflictDates(): array
    {
        return $this->lastConflictDates;
    }

    public function createReservationEvent(Reservation $reservation): void
    {
        if ($reservation->google_calendar_event_id || in_array($reservation->status, ['pending', 'cancelled'], true)) {
            return;
        }

        $request = $this->calendarRequest();
        $existingEventId = $this->findReservationEventId($reservation, $request);
        if ($existingEventId) {
            $reservation->update(['google_calendar_event_id' => $existingEventId]);

            return;
        }

        $reservation->loadMissing('user');
        $timezone = config('services.google_calendar.timezone') ?: 'Asia/Tokyo';
        $guestName = $reservation->user?->name ?: $reservation->user?->email ?: '会員';
        $eventData = [
            'summary' => 'エルボスケ予約',
            'description' => "予約番号: {$reservation->reservation_code}\n利用者: {$guestName}",
            'start' => [
                'date' => $reservation->check_in->toDateString(),
                'timeZone' => $timezone,
            ],
            'end' => [
                'date' => $reservation->check_out->copy()->addDay()->toDateString(),
                'timeZone' => $timezone,
            ],
            'extendedProperties' => [
                'private' => ['reservation_code' => $reservation->reservation_code],
            ],
        ];

        // Deleted events can retain their IDs; deterministic alternatives keep retries idempotent.
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $idInput = $attempt === 0 ? $reservation->reservation_code : $reservation->reservation_code.':'.$attempt;
            $eventId = 'elb'.hash('sha256', $idInput);
            $response = $request->post($this->eventsUrl(), ['id' => $eventId] + $eventData);
            if ($response->status() === 409) {
                $event = $request->get($this->eventsUrl().'/'.rawurlencode($eventId))->throw()->json();
                if (($event['id'] ?? null) !== $eventId) {
                    throw new RuntimeException('Googleカレンダーの既存予定と予約番号が一致しません。');
                }
                if (($event['status'] ?? null) === 'cancelled') {
                    continue;
                }
                if (($event['extendedProperties']['private']['reservation_code'] ?? null) !== $reservation->reservation_code) {
                    throw new RuntimeException('Googleカレンダーの既存予定と予約番号が一致しません。');
                }
            } else {
                $event = $response->throw()->json();
            }

            if (empty($event['id'])) {
                throw new RuntimeException('Google Calendarの予約予定IDを取得できませんでした。');
            }

            $reservation->update(['google_calendar_event_id' => $event['id']]);

            return;
        }

        throw new RuntimeException('Googleカレンダーに予約予定を登録できませんでした。');
    }

    private function retryMissingReservationEvents(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $reservationIds = Reservation::query()
            ->where('status', 'confirmed')
            ->whereNull('google_calendar_event_id')
            ->whereDate('check_in', '<=', $end->toDateString())
            ->whereDate('check_out', '>=', $start->toDateString())
            ->pluck('id');
        $failed = 0;

        foreach ($reservationIds as $id) {
            try {
                DB::transaction(function () use ($id) {
                    Reservation::lockBooking();
                    $reservation = Reservation::findOrFail($id);
                    if ($reservation->status !== 'confirmed' || $reservation->google_calendar_event_id) {
                        return;
                    }

                    $this->createReservationEvent($reservation);
                });
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        return $failed;
    }

    private function findReservationEventId(Reservation $reservation, PendingRequest $request): ?string
    {
        $pageToken = null;
        $eventIds = [];

        do {
            $response = $request->get($this->eventsUrl(), array_filter([
                'privateExtendedProperty' => 'reservation_code='.$reservation->reservation_code,
                'pageToken' => $pageToken,
            ]))->throw()->json();

            foreach ($response['items'] ?? [] as $event) {
                if (($event['status'] ?? null) === 'cancelled') {
                    continue;
                }
                if (($event['extendedProperties']['private']['reservation_code'] ?? null) !== $reservation->reservation_code
                    || empty($event['id'])) {
                    throw new RuntimeException('Googleカレンダーの予約予定を確認できませんでした。');
                }
                $eventIds[] = $event['id'];
            }
            $pageToken = $response['nextPageToken'] ?? null;
        } while ($pageToken);

        if (count($eventIds) > 1) {
            throw new RuntimeException('同じ予約番号のGoogleカレンダー予定が複数存在します。');
        }

        return $eventIds[0] ?? null;
    }

    public function deleteReservationEvent(Reservation $reservation): void
    {
        if (! $reservation->google_calendar_event_id) {
            return;
        }

        $response = $this->calendarRequest()->delete(
            $this->eventsUrl().'/'.rawurlencode($reservation->google_calendar_event_id),
        );

        if (! $response->successful() && ! in_array($response->status(), [404, 410], true)) {
            $response->throw();
        }

        $reservation->update(['google_calendar_event_id' => null]);
    }

    public function createDayUseReservationEvent(DayUseReservation $reservation): void
    {
        if ($reservation->google_calendar_event_id || $reservation->status !== 'confirmed') {
            return;
        }

        $reservation->loadMissing('user');
        $timezone = config('services.google_calendar.timezone') ?: 'Asia/Tokyo';
        $guestName = $reservation->user?->nickname ?: $reservation->guest_name;
        [$summary, $planLabel] = match ($reservation->plan) {
            'morning' => ['エルボスケ 時間貸し 午前', '午前 9:00〜12:00'],
            'afternoon' => ['エルボスケ 時間貸し 午後', '午後 13:00〜16:00'],
            'full_day' => ['エルボスケ 時間貸し 1日', '1日 9:00〜16:00'],
            default => ['エルボスケ 時間貸し', $reservation->plan],
        };
        $event = $this->calendarRequest()->post($this->eventsUrl(), [
            'summary' => $summary,
            'description' => "予約番号: {$reservation->reservation_code}\n利用者: {$guestName}\nプラン: {$planLabel}",
            'start' => [
                'date' => $reservation->use_date->toDateString(),
                'timeZone' => $timezone,
            ],
            'end' => [
                'date' => $reservation->use_date->copy()->addDay()->toDateString(),
                'timeZone' => $timezone,
            ],
            'extendedProperties' => [
                'private' => [
                    'day_use_reservation_code' => $reservation->reservation_code,
                ],
            ],
        ])->throw()->json();

        if (empty($event['id'])) {
            throw new RuntimeException('Google Calendarの時間貸し予約予定IDを取得できませんでした。');
        }

        $reservation->update(['google_calendar_event_id' => $event['id']]);
    }

    public function deleteDayUseReservationEvent(DayUseReservation $reservation): void
    {
        if (! $reservation->google_calendar_event_id) {
            return;
        }

        $response = $this->calendarRequest()->delete(
            $this->eventsUrl().'/'.rawurlencode($reservation->google_calendar_event_id),
        );

        if (! $response->successful() && ! in_array($response->status(), [404, 410], true)) {
            $response->throw();
        }

        $reservation->update(['google_calendar_event_id' => null]);
    }

    /**
     * @param  array<int, string>  $blockedDates
     * @return array<int, string>
     */
    private function conflictedReservationDates(array $blockedDates): array
    {
        if (empty($blockedDates)) {
            return [];
        }

        $calendarDates = collect($blockedDates)->unique()->values();
        $confirmedReservations = Reservation::query()
            ->where('status', 'confirmed')
            ->get();

        $conflicts = $calendarDates
            ->filter(function (string $date) use ($confirmedReservations) {
                return $confirmedReservations->contains(
                    fn (Reservation $reservation): bool => $reservation->check_in->lte($date)
                        && $reservation->check_out->gte($date)
                );
            })
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $conflicts;
    }

    private function calendarDates(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $events = [];
        $pageToken = null;

        do {
            $response = $this->calendarRequest()->get(
                'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($this->inputCalendarId()).'/events',
                array_filter([
                    'timeMin' => $start->startOfDay()->toIso8601String(),
                    'timeMax' => $end->addDay()->startOfDay()->toIso8601String(),
                    'singleEvents' => 'true',
                    'orderBy' => 'startTime',
                    'pageToken' => $pageToken,
                ]),
            )->throw()->json();

            $events = array_merge($events, $response['items'] ?? []);
            $pageToken = $response['nextPageToken'] ?? null;
        } while ($pageToken);

        $reservationEventIds = Reservation::query()
            ->whereNotNull('google_calendar_event_id')
            ->pluck('google_calendar_event_id')
            ->merge(
                DayUseReservation::query()
                    ->whereNotNull('google_calendar_event_id')
                    ->pluck('google_calendar_event_id')
            )
            ->all();
        $activeEvents = collect($events)
            ->reject(fn (array $event) => ($event['status'] ?? null) === 'cancelled');
        $conflictEvents = $activeEvents
            ->reject(fn (array $event) => isset($event['id'])
                && in_array($event['id'], $reservationEventIds, true));

        $datesForEvents = fn ($calendarEvents) => $calendarEvents
            ->flatMap(fn (array $event) => $this->eventDates($event, $start, $end))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            $datesForEvents($activeEvents),
            $datesForEvents($conflictEvents),
        ];
    }

    private function eventDates(array $event, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $timezone = config('services.google_calendar.timezone') ?: 'Asia/Tokyo';
        $isAllDay = isset($event['start']['date']);
        $eventStart = CarbonImmutable::parse($event['start']['date'] ?? $event['start']['dateTime'])->setTimezone($timezone);
        $eventEnd = CarbonImmutable::parse($event['end']['date'] ?? $event['end']['dateTime'])->setTimezone($timezone);
        $lastDate = $isAllDay || $eventEnd->isStartOfDay() ? $eventEnd->subDay() : $eventEnd;
        $start = $eventStart->startOfDay()->max($rangeStart->startOfDay());
        $end = $lastDate->startOfDay()->min($rangeEnd->startOfDay());

        if ($end->isBefore($start)) {
            return [];
        }

        return collect(CarbonPeriod::create($start, $end))
            ->map(fn ($date) => $date->format('Y-m-d'))
            ->all();
    }

    private function calendarRequest(): PendingRequest
    {
        $tokenResponse = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google_calendar.client_id'),
            'client_secret' => config('services.google_calendar.client_secret'),
            'refresh_token' => config('services.google_calendar.refresh_token'),
            'grant_type' => 'refresh_token',
        ])->throw()->json();

        if (empty($tokenResponse['access_token'])) {
            throw new RuntimeException('Google Calendarのアクセストークンを取得できませんでした。');
        }

        return Http::withToken($tokenResponse['access_token'])->acceptJson();
    }

    private function eventsUrl(): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'
            .rawurlencode($this->outputCalendarId()).'/events';
    }

    private function inputCalendarId(): string
    {
        $calendarId = config('services.google_calendar.input_id');

        if (! $calendarId) {
            throw new RuntimeException('入力用Google Calendar IDが設定されていません。');
        }

        return $calendarId;
    }

    private function outputCalendarId(): string
    {
        $calendarId = config('services.google_calendar.output_id');

        if (! $calendarId) {
            throw new RuntimeException('出力用Google Calendar IDが設定されていません。');
        }

        return $calendarId;
    }

    private function calendarId(): string
    {
        $calendarId = config('services.google_calendar.input_id');

        if (! $calendarId) {
            throw new RuntimeException('Google Calendar IDが設定されていません。');
        }

        return $calendarId;
    }
}
