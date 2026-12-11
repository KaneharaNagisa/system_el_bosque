Copilotへの基本指示（ルール）

# Copilot共通ルール

## 回答方針

- 日本語で回答してください。
- ファイル全体のコードは出力せず、**変更が必要な箇所のみ（差分）** を提示してください。
- 仕様にない機能を勝手に追加しないでください。
- 不要なリファクタリングや、関係のないコードの書き換えは禁止です。
- 最初にコードを変更せず、変更方針と変更範囲を提示し、問題ないことを質問してください。

## 実装・技術制約

- 変更は最小限にしてください。
- 仕様にない機能を勝手に追加しないでください。追加する際は必要かを質問してください。
- 不明点や仕様の矛盾があれば、コードを書く前に必ず質問してください。
- 既存の命名規則やディレクトリ構造を最優先してください。
- anyの使用は避けてください。
- 大幅な変更が必要な場合は実行する前に、設計方針を説明し、実行の有無を質問してください。
- なるべくクレジットを節約できる内容を提案してください。
- コマンド実行など依頼した方がクレジットを節約できる場合は、ユーザーに依頼してください。
- メール送信に関する箇所はmailpitを使って送信確認できるようにしてください。
- 数値入力フィールドでは、`type="number"` を `type="text"` に変更し、`inputMode="numeric"` と `pattern="[0-9]*"` を設定してください。これにより、数値入力に限定しながら前置ゼロ（例：「05000」）の問題を排除します。
- バリエーションメッセージはすべて日本語に設定してください。

## 禁止事項

- 不要な大規模リファクタリングは禁止です。
- 勝手なライブラリ追加は禁止です。
- ファイル構成の大幅変更は禁止です。
- 関係ないコード整形は禁止です。

## 出力形式

基本的に以下の順番で回答してください。

1. 変更方針
2. 変更対象ファイル
3. 変更箇所
4. 確認ポイント

## コマンド

docker-compose exec app php artisan storage:link
docker compose exec app php artisan migrate
docker compose exec app npm run build

## デザイン更新

### プロンプトの頭に「デザイン更新 管理画面」と記載があった場合

- system_el_bosque\figma_temp内のソースは変更しないでください。
- エンドユーザー画面側のソースは変更しないでください。
- system_el_bosque\figma_temp\src内のReactソースをsystem_el_bosque\src内に反映してください。
- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\adminの仕様を書き換えてください。

### プロンプトの頭に「デザイン更新 エンドユーザー画面」と記載があった場合

- system_el_bosque\figma_temp内のソースは変更しないでください。
- 管理画面側のソースは変更しないでください。
- system_el_bosque\figma_temp\src内のReactソースをsystem_el_bosque\src内に反映してください。
- エンドユーザー側のレスポンシブ対応（ブレイクポイント）も反映してください。
- DBなどは管理画面側の情報を利用してください。すでにDB接続している箇所は変更しないでください。
- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\enduserの仕様を書き換えてください。

### プロンプトの頭に「仕様追加 エンドユーザー画面 時間貸し」と記載があった場合

- system_el_bosque\design_temp内のソースは変更しないでください。
- 管理画面側のソースは変更しないでください。
- system_el_bosque\design_temp内のソースをsystem_el_bosque\src内に反映してください。
- エンドユーザー側のレスポンシブ対応（ブレイクポイント）も反映してください。
- DBなどは管理画面側の情報を利用してください。すでにDB接続している箇所は変更しないでください。
- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\dayuseの仕様を書き換えてください。

### プロンプトの頭に「仕様追加 管理画面」と記載があった場合

- 既存の管理画面構成・コンポーネント・DB接続方式を優先して利用してください。
- 管理画面一覧は1ページ最大15件とし、16件以上ではページネーションを表示してください。
- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\adminの仕様を書き換えてください。

## 仕様変更

### プロンプトの頭に「仕様変更」と記載があった場合

- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\adminの仕様を書き換えてください。
- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\enduserの仕様を書き換えてください。

### プロンプトの頭に「仕様変更 時間貸し」と記載があった場合

- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\adminの仕様を書き換えてください。
- 変更内容に合わせてsystem_el_bosque\obsidian_system_el_bosque\01_project_spec\dayuseの仕様を書き換えてください。
