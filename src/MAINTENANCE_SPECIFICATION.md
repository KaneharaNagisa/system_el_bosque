# メンテナンス管理機能 仕様書

## 概要
管理画面にメンテナンス管理機能を追加し、メンテナンス中であることをエンドユーザー画面（宿泊、時間貸し）に表示できるようにした。

## 実装内容

### 1. データベーステーブル（maintenances）
- **is_active**: メンテナンスフラグ（有効/無効）
- **maintenance_type**: メンテナンスタイプ
  - `scheduled`: 期間指定メンテナンス
  - `ongoing`: 常時メンテナンス中
- **start_time**: メンテナンス開始日時（scheduledの場合）
- **end_time**: メンテナンス終了日時（scheduledの場合）
- **reason**: メンテナンス理由（例：サーバー保守、機能改善）
- **message**: メンテナンス中に表示する文言（必須）
- **scope**: 影響範囲
  - `all`: 全体
  - `accommodation`: 宿泊のみ
  - `dayuse`: 時間貸しのみ
- **line_official_account**: LINE公式アカウントURL
- **alert_level**: 警告レベル
  - `info`: 情報（青色）
  - `warning`: 警告（黄色）
  - `error`: エラー（赤色）
- **timestamps**: created_at, updated_at

### 2. 管理画面
#### ルート
- GET /admin/maintenance → Maintenance.tsxを表示
- PATCH /admin/maintenance → メンテナンス設定を更新

#### Maintenanceコントローラー（Admin/MaintenanceController.php）
- **index()**: メンテナンス設定を取得して表示
- **update()**: メンテナンス設定を更新

#### Reactコンポーネント（Maintenance.tsx）
- メンテナンスフラグのON/OFF（トグルスイッチ）
- メンテナンスタイプの選択（期間指定 / 常時）
- 期間指定の場合：開始日時・終了日時の入力フィールド
- メンテナンス理由の入力フィールド
- 表示文言の入力エリア（1000文字制限）
- 影響範囲の選択（全体 / 宿泊のみ / 時間貸しのみ）
- 警告レベルの選択（情報 / 警告 / エラー）
- LINE公式アカウントURLの入力フィールド
- 編集/保存機能

#### ナビゲーション
- Sidebarにメンテナンス管理を追加
  - アイコン: Wrench
  - 位置: お知らせ管理の下

### 3. エンドユーザー画面
#### 対応ページ
- 宿泊予約関連ページ（reservation, reservation-detail, reservation-confirm）
- 時間貸し関連ページ（dayuse, dayuse-reservation）

#### Maintenanceモデル（App/Models/Maintenance.php）
メソッド:
- **isCurrentlyUnderMaintenance()**: 現在メンテナンス中かを判定
  - is_activeがfalseの場合はfalse
  - maintenanceがongoingの場合はtrue
  - scheduledの場合、start_timeがnow()以下かつend_timeがnow()より大きい場合true
- **isInScope(userType)**: ユーザータイプが対象か判定
  - userType: 'accommodation' または 'dayuse'
  - scopeが'all'の場合はtrue
  - scopeとuserTypeが一致する場合はtrue

#### PublicSiteコントローラー（PublicSiteController.php）
- **getMaintenance(page)**: メンテナンス情報を取得
  - ページタイプ（宿泊/時間貸し）から対象スコープを判定
  - 該当するメンテナンス情報をフロントに返す
  - 表示対象外の場合はnull

#### Reactコンポーネント（MaintenanceAlert.tsx）
- 警告レベルに応じたデザイン
  - info: 青色アイコン（Info）
  - warning: 黄色アイコン（AlertTriangle）
  - error: 赤色アイコン（AlertCircle）
- 表示要素
  - タイトル「メンテナンス中」
  - メンテナンス理由（入力されている場合）
  - 予定期間（scheduledの場合）
  - ステータス（ongoingの場合）
  - メンテナンス文言
  - LINE公式アカウントへのリンク（入力されている場合）

#### Page.tsx
- MaintenanceAlertコンポーネントをインポート
- usePage hookで maintenanceプロップを取得
- 宿泊ページ: Layoutの直下に表示
- 時間貸しページ: 最上部に表示

### 4. バリデーション
- **start_time**: scheduledの場合は必須、日時形式
- **end_time**: scheduledの場合は必須、日時形式、start_timeより後の日時
- **message**: 必須、最大1000文字
- **line_official_account**: URL形式（入力されている場合）
- **reason**: 最大255文字
- **scope**: 必須、指定値のいずれか
- **alert_level**: 必須、指定値のいずれか
- **maintenance_type**: 必須、scheduledまたはongoing

### 5. ビジネスロジック
- 一度に1つのメンテナンス設定のみを保持
  - Maintenance::first()で取得
  - 存在しない場合は新規作成
  - 更新時は単一レコードを更新

### 6. UI/UXの特徴
- 管理画面
  - トグルスイッチで直感的なON/OFF
  - 編集モードに切り替えて修正
  - 表示文言の文字数カウント
  - エラーメッセージの表示
  
- エンドユーザー画面
  - 警告レベルに応じたビジュアルハイライト
  - LINE公式アカウントへの直接リンク
  - 予約処理をブロック（表示のみ、予約機能には影響しない）

### 7. テーブル定義
```
CREATE TABLE maintenances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    is_active BOOLEAN DEFAULT FALSE,
    maintenance_type ENUM('scheduled', 'ongoing') DEFAULT 'scheduled',
    start_time DATETIME NULL,
    end_time DATETIME NULL,
    reason VARCHAR(255) NULL,
    message LONGTEXT NULL,
    scope ENUM('all', 'accommodation', 'dayuse') DEFAULT 'all',
    line_official_account VARCHAR(255) NULL,
    alert_level ENUM('info', 'warning', 'error') DEFAULT 'warning',
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);
```

## ファイル一覧
### バックエンド
- `/app/Models/Maintenance.php` - Maintenanceモデル
- `/app/Http/Controllers/Admin/MaintenanceController.php` - 管理コントローラー
- `/app/Http/Controllers/PublicSiteController.php` - メンテナンス情報取得ロジック追加
- `/database/migrations/2026_12_08_035647_create_maintenances_table.php` - マイグレーション

### フロントエンド
- `/resources/js/Pages/Admin/Maintenance.tsx` - 管理画面コンポーネント
- `/resources/js/Components/MaintenanceAlert.tsx` - エンドユーザー画面表示コンポーネント
- `/resources/js/Pages/Public/Page.tsx` - Maintenanceプロップ追加
- `/resources/js/Components/Admin/Sidebar.tsx` - ナビゲーションメニュー追加

### ルート定義
- `/routes/web.php` - admin/maintenance ルート追加

## 動作確認手順
1. 管理画面 → メンテナンス管理にアクセス
2. メンテナンスフラグをONに設定
3. メンテナンスタイプを選択（期間指定 / 常時）
4. 必要な情報を入力して保存
5. 宿泊/時間貸しの予約ページにアクセス
6. メンテナンスアラートが表示されることを確認

## 注意事項
- メンテナンス設定は1件のみ保持される（新規作成時は既存レコードを上書き）
- 予約処理はメンテナンス中でも進行可能（警告表示のみ）
- 期限切れのメンテナンスは自動的に非表示になる（is_activeとend_timeで判定）
