# Googleカレンダー複数カレンダー対応 実装ガイド

## 概要

エルボスケ予約システムで、以下2つの異なるGoogleカレンダーを入力・出力で分けて運用するための実装が完了しました。

- **入力用（読み取り）**: `` - ログハウスオーナーのプライベート予定確認
- **出力用（書き込み）**: `` - エルボスケ予約の書き込み

---

## 実装内容

### 1. 環境設定（.env）

**変更点：**

- `GOOGLE_CALENDAR_ID` → 削除（廃止）
- `GOOGLE_CALENDAR_INPUT_ID` → 追加（入力用）
- `GOOGLE_CALENDAR_OUTPUT_ID` → 追加（出力用）

**現在の設定：**

```env
GOOGLE_CALENDAR_CLIENT_ID=
GOOGLE_CALENDAR_CLIENT_SECRET=
GOOGLE_CALENDAR_REFRESH_TOKEN=
GOOGLE_CALENDAR_SYNC_DAYS=
GOOGLE_CALENDAR_TIMEZONE=
GOOGLE_CALENDAR_INPUT_ID=
GOOGLE_CALENDAR_OUTPUT_ID=
```

### 2. 設定ファイル（config/services.php）

**変更点：**

```php
'google_calendar' => [
    'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    'refresh_token' => env('GOOGLE_CALENDAR_REFRESH_TOKEN'),
    'input_id' => env('GOOGLE_CALENDAR_INPUT_ID', 'primary'),      // 追加
    'output_id' => env('GOOGLE_CALENDAR_OUTPUT_ID', 'primary'),    // 追加
    'timezone' => env('GOOGLE_CALENDAR_TIMEZONE', 'Asia/Tokyo'),
],
```

### 3. GoogleCalendarSyncService.php

**修正内容：**

#### 3-1. 予約枠管理（同期処理）での読み取り

`calendarDates()` メソッドで入力用カレンダーから予定を読み取り：

```php
$this->calendarRequest()->get(
    'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($this->inputCalendarId()).'/events',
    // ...
);
```

#### 3-2. 予約イベント作成での書き込み

`eventsUrl()` メソッドで出力用カレンダーに予定を書き込み：

```php
private function eventsUrl(): string
{
    return 'https://www.googleapis.com/calendar/v3/calendars/'
        .rawurlencode($this->outputCalendarId()).'/events';
}
```

#### 3-3. ヘルパーメソッド

```php
// 入力用カレンダーID（予約枠管理で使用）
private function inputCalendarId(): string

// 出力用カレンダーID（予約書き込みで使用）
private function outputCalendarId(): string
```

---

## 動作フロー

### 1. 予約枠管理（同期処理）

#### 1-1. 管理画面のGoogleカレンダー同期ボタン（手動実行）

```
管理画面 > マスタ管理 > 予約枠管理
↓
「Googleカレンダーを同期する」ボタンをクリック
↓
AvailabilityController::syncGoogleCalendar() 実行
↓
GoogleCalendarSyncService::sync() 実行
↓
入力用カレンダー (deepjapan.niino@gmail.com) から読み取り
↓
オーナーの予定有無を確認
↓
availabilities テーブルに反映
↓
画面に結果を表示
```

**実装コード：** AvailabilityController::syncGoogleCalendar()

#### 1-2. 毎日0時の自動同期処理

```
毎日 00:00（日本時間）
↓
Laravel Schedule実行
↓
calendar:sync-google コマンド実行
↓
GoogleCalendarSyncService::sync() 実行
↓
入力用カレンダー から読み取り
↓
availabilities テーブルに反映
↓
ログ出力
```

**実装コード：** routes/console.php

### 2. 宿泊予約の確定

```
エンドユーザー / 管理画面で予約確定
↓
Reservation::create() または update()
↓
GoogleCalendarSyncService::createReservationEvent() 実行
↓
出力用カレンダー に書き込み
↓
「エルボスケ予約」として登録
```

### 3. 時間貸し予約の確定

```
エンドユーザー / 管理画面で予約確定
↓
DayUseReservation::create()
↓
GoogleCalendarSyncService::createDayUseReservationEvent() 実行
↓
出力用カレンダー に書き込み
↓
「エルボスケ 時間貸し [プラン]」として登録
```

---

## テスト方法

### 環境での確認

```bash
# コンテナ内で実行
docker-compose exec app bash

# 設定確認
php artisan tinker
> config('services.google_calendar')

# 手動同期テスト
php artisan calendar:sync-google

# 同期ボタンテスト
# 管理画面 > マスタ管理 > 予約枠管理 > 「Googleカレンダーを同期する」をクリック
```

### 動作確認チェックリスト

#### 予約枠管理（入力カレンダー）

- [ ] 管理画面の同期ボタンで入力カレンダーから予定を正しく読み取れるか
- [ ] 入力カレンダーの予定がある日は `manual_blocked` ステータスで表示されるか
- [ ] 入力カレンダーの予定がない日は `available` ステータスに戻るか
- [ ] 毎日0時に自動同期が実行されているか（ログ確認）

#### 予約書き込み（出力カレンダー）

- [ ] 宿泊予約確定時に出力カレンダーに「エルボスケ予約」として表示されるか
- [ ] 時間貸し予約確定時に出力カレンダーに「エルボスケ 時間貸し」として表示されるか
- [ ] 予約をキャンセルした場合、出力カレンダーから削除されるか

#### 両カレンダー間の同期

- [ ] 予約枠管理で入力カレンダーの予定がブロックされているか
- [ ] Google Calendarで出力カレンダーに予約が表示されているか
- [ ] 既存の宿泊予約が影響を受けていないか
- [ ] 既存の時間貸し予約が影響を受けていないか

---

## トラブルシューティング

### 入力カレンダーが読み取れない

**原因：** 入力カレンダーIDが誤っているか、アクセス権がない

**確認方法：**

```bash
# Google Calendar APIで確認
curl "https://www.googleapis.com/calendar/v3/calendars/deepjapan%40gmail.com" \
  -H "Authorization: Bearer ${ACCESS_TOKEN}"
```

**対策：**

1. `.env` の `GOOGLE_CALENDAR_INPUT_ID` を確認
2. Google Calendar 設定で、使用されているサービスアカウントに読み取り権限があるか確認
3. ログを確認：`storage/logs/laravel-*.log`

### 出力カレンダーに書き込めない

**原因：** 出力カレンダーIDが誤っているか、書き込み権限がない

**確認方法：**

```bash
# グループカレンダーの共有設定を確認
# Google Calendar UI から確認するのが確実
```

**対策：**

1. `.env` の `GOOGLE_CALENDAR_OUTPUT_ID` を確認
2. Google Calendar 設定で、使用されているサービスアカウントに書き込み権限があるか確認
3. ログを確認：`storage/logs/laravel-*.log`

### 同期処理がエラーになる

**ログを確認：**

```bash
docker-compose exec app tail -f storage/logs/laravel-*.log
```

**よくあるエラー：**

- `入力用Google Calendar IDが設定されていません。` → `.env` の `GOOGLE_CALENDAR_INPUT_ID` を確認
- `出力用Google Calendar IDが設定されていません。` → `.env` の `GOOGLE_CALENDAR_OUTPUT_ID` を確認
- `Google Calendarのアクセストークンを取得できませんでした。` → リフレッシュトークンの有効性を確認

---

## 注意点

1. **認証情報の共有**
   - 入出力両方で同じリフレッシュトークンを使用
   - 両カレンダーのアクセス権が必要

2. **カレンダーの共有設定**
   - 入力カレンダー：読み取り権限が必要
   - 出力カレンダー：書き込み権限が必要

3. **既存データの互換性**
   - 旧システムでの `GOOGLE_CALENDAR_ID` は廃止
   - 新規設定では `GOOGLE_CALENDAR_INPUT_ID` と `GOOGLE_CALENDAR_OUTPUT_ID` を必須設定

4. **エラーハンドリング**
   - 入力カレンダーが読めない場合：同期処理が中断
   - 出力カレンダーへの書き込みが失敗：ログに記録、後の同期で再試行

5. **スケジューラーの実行**
   - 毎日0時の自動同期には、Laravel Scheduler が実行中である必要あり
   - 本番環境では Cron を設定：`* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1`

---

## 関連ファイル

- [.env](../src/.env) - 環境設定
- [config/services.php](../src/config/services.php) - Google Calendar設定
- [app/Services/GoogleCalendarSyncService.php](../src/app/Services/GoogleCalendarSyncService.php) - メイン実装
- [app/Http/Controllers/Admin/AvailabilityController.php](../src/app/Http/Controllers/Admin/AvailabilityController.php) - 管理画面コントローラー
- [routes/console.php](../src/routes/console.php) - コンソールコマンド定義

---

## 変更履歴

**2026年12月10日 - v2.0**

- 管理画面の同期ボタンと毎日0時の自動同期処理を入出力分離対応に統合
- テスト方法とトラブルシューティングを追加

**2026年12月10日 - v1.0**

- 入出力カレンダー分離対応を実装
- 環境設定とサービス層の修正完了
