# line-ai-bot

LINE Messaging APIを使用したAIボットアプリケーションです。Google Cloud Functions上で動作し、Firestoreを永続化層として使用します。

## 機能内容

1.  **LINE Bot機能**
    - ユーザーからのテキストメッセージに対して、Gemini `gemini-3.5-flash-lite` を使用して応答を生成します。
    - LINEのクイックリプライを使用して、タイマートリガーの設定などのアクションを促します。
    - 回答生成リクエストに Google 検索 grounding を設定し、Gemini が必要に応じて検索結果を回答に反映します。検索クエリと出典が返された場合は回答に表示します。

2.  **スケジューリング機能（タイマートリガー）**
    - 特定の日時にボットからメッセージを送信するように予約できます。
    - Cloud Scheduler等の外部トリガーにより `main_event` が呼び出され、期限が来たトリガーが実行されます。

3.  **設定エディタ（Web CRUD）**
    - `/config` エンドポイント（環境により `/{関数名}/config`）にて、Firestore上のボット設定およびトリガーを管理できる管理画面を提供します。
    - 各ボットのメイン設定（JSON）の編集、およびタイマートリガーの一覧表示・追加・編集・削除が可能です。
    - テンプレートエンジンにBladeOne、スタイルにBootstrap 5を使用しています。

## 実装方針

### 構成レイヤー
ドメイン駆動設計（DDD）の考え方を取り入れたレイヤー構造を採用しています。

- **Domain**: ボットのエンティティ、バリューオブジェクト、リポジトリインターフェース、ドメインサービス（プロンプト生成、コマンド判定など）を定義します。
- **Application**: 外部からの入力（LINE Webhook、HTTPリクエスト）を処理し、ドメイン層を調整して結果を返却するアプリケーションサービスを配置します。
- **Infrastructure**: Firestoreへの保存、Gemini APIとの通信、LINE Messaging APIのクライアントなど、外部技術に依存する具体的な実装を配置します。

### 技術スタック
- **Language**: PHP 8.3/8.4
- **Framework**: Google Cloud Functions Framework for PHP
- **Database**: Google Cloud Firestore
- **AI Integration**: Gemini API (`gemini-3.5-flash-lite`, Google 検索 grounding)
- **Messaging**: LINE Messaging API
- **View**: BladeOne, Bootstrap 5
- **DI**: 独自実装の `Container` クラスによる依存注入

### エントリポイント
- `index.php`: `main_http` (HTTPリクエスト処理) と `main_event` (CloudEvent/タイマー処理) のエントリポイントです。

Gemini API キーは Google Cloud Secret Manager の `GEMINI_API_KEY_LINE_AI_BOT` からデプロイ時に環境変数として設定します。キーが未設定の場合、Gemini クライアントの初期化時にエラーになります。

Google Search grounding は [`gemini-3.5-flash-lite`](https://ai.google.dev/gemini-api/docs/models/gemini-3.5-flash-lite) と `v1beta` の `generateContent` API で利用します。Gemini が必要と判断した場合に検索が実行され、検索クエリごとに料金が発生します。Google の料金情報では、無料利用枠で grounding は利用できず、有料枠では Gemini 3 以降のモデル間で共有される月5,000件の無料検索リクエストを超えると、1,000件あたり14米ドルです。1回の回答リクエストで複数クエリが実行される場合もあるため、最新の[料金表](https://ai.google.dev/gemini-api/docs/pricing)を確認してください。

## 開発・検証

```bash
# 静的解析
./vendor/bin/phpstan analyze -c phpstan.neon

# テスト
./vendor/bin/phpunit tests --testdox
```

## Julesへの指示
- タスクを行う前に、AGENTS.mdを参照して、指示に従ってください。

## file_structure.txt について
`file_structure.txt` ファイルは、プロジェクトのファイル構造のスナップショットです。このファイルは `ls -R` コマンドの出力を保存しており、プロジェクト内のファイルとディレクトリの構成を理解するのに役立ちます。
