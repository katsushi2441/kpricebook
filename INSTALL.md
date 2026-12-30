# Kurage Price Book 導入の手順

メーカーの価格表（Excel・CSV）と、メーカーごとに決めた売価の式で、自社の値付けを点検する価格表・価格設定の管理システムです。
点検で見つけた直すところは「値付けの案」（下書き）になり、人が承認したものだけを CSV で書き出します。
Laravel 13 と Filament 5（どちらも MIT ライセンス）で作っています。

## 動作環境

- PHP 8.3 以上（pdo_sqlite・mbstring・openssl・intl・fileinfo・zip）
- 共有レンタルサーバーで動きます。Java や Node.js のサーバーは要りません
- データ（メーカー・価格表・掲載・値付けの案・記録）は SQLite に入ります

配布物の `app/` には、本番に必要な部品（vendor・画面の css と js）が入っています。composer は要りません。

GitHub から取ったときは、部品が入っていません。先に `app/` の中で次を動かします（Composer 2 が要ります。画面の css と js も、ここで入ります）。

```sh
composer install --no-dev --optimize-autoloader
```

## 1. 置く

`app/` の中身を、公開フォルダの**外**に置きます（例: `~/kpricebook_app`）。

公開フォルダには `app/public/` の中身だけを置きます（例: `~/www/kpricebook/`）。その `index.php` の中の `__DIR__.'/../` を、本体の場所に書き換えます。

```php
// 例: 公開フォルダが ~/www/kpricebook/ で、本体が ~/kpricebook_app のとき
require __DIR__.'/../../kpricebook_app/vendor/autoload.php';
$app = require_once __DIR__.'/../../kpricebook_app/bootstrap/app.php';
```

サーバーのドキュメントルートを `app/public` にできる場合は、書き換えは要りません。

## 2. 設定

```sh
cd ~/kpricebook_app
cp .env.example .env
php artisan key:generate
```

`.env` で次を決めます。

| 項目 | 内容 |
|---|---|
| `APP_URL` | 公開するURL（例: `https://example.com/kpricebook`） |
| `SESSION_PATH` | 公開するパス（例: `/kpricebook`）。同じドメインのほかのページと Cookie を分けます |
| `KPRICEBOOK_ADMIN_EMAILS` | 管理画面に入れる人のメールアドレス（カンマ区切り） |
| `KPRICEBOOK_MCP_TOKEN` | HTTP で MCP を使うときの合言葉（使わないなら空のまま） |
| `KPRICEBOOK_KVCART_DB`・`KPRICEBOOK_KVCART_URL` | 通販システム kvcart の SQLite を読むときだけ（使わないなら空のまま） |

```sh
touch database/database.sqlite
php artisan migrate --force
php artisan make:filament-user        # 管理者を作る（メールは KPRICEBOOK_ADMIN_EMAILS に入れたもの）
php artisan optimize
```

`https://example.com/kpricebook/admin` を開いてログインします。

## 3. 見本で試す（任意）

```sh
php artisan kpricebook:demo-seed
```

架空のメーカー3社（工具・化学品・梱包資材）の価格表と、架空の通販サイトの掲載が入り、点検を流して値付けの案の見本ができます。売価の式・掛け率・送料は見本のための数字です。
消すときは、管理画面でメーカーを消すか、`--fresh`（メーカー・価格表・掲載・案・AIの操作記録をすべて消してから入れ直す）を使います。**`--fresh` は自社のデータも消すので、本番では使わないでください。**

`demo/sample_kurage_koki_202701.csv` は、見本のメーカー「（架空）くらげ工機」の値上げの価格表です。「価格表を取り込む」で取り込み、もう一度点検すると、値上げを反映していない売価が案に出ます。

## 4. メーカーと売価の式

「メーカーと売価の式」でメーカーを足します。

- 記号: 通販サイトの型番の頭に付ける記号（`ABC-1001` の `ABC`）。頭の記号が複数あるときは「型番の頭の記号（複数）」にカンマで並べます
- 売価の式: `売価（税抜）= 仕切 × 掛ける数 ＋ 足す額`、丸め方（四捨五入・切り捨て・切り上げ）
- 掛け率: 価格表の区分（仕切区分 A・B など）ごとの掛け率。区分の無い品は「区分の無い品の掛け率」
- 価格表の定価が税抜か税込か
- 送料と利益率の下限（他店に合わせて下げるときに、これを割る案は出しません）
- ずれの幅（売価が式からこれ以上安ければ知らせる）・高い方も知らせるか・載せる品の定価の下限

既定の数字は仮の値です。必ず自社の式に直してください。

## 5. 価格表を取り込む

「価格表」の「価格表を取り込む」で、Excel（.xlsx）か CSV を選びます。コマンドでも取り込めます。

```sh
php artisan kpricebook:import ABC 価格表.xlsx --title="2026年4月 価格表" --date=2026-04-01
```

- 見出しの行と、品番・品名・定価・区分・掛け率の列を見出しの言葉で見つけます。見つからないときは見出しの言葉を指定します
- シートを選ばなければ、見出しが見つかったシートのうち行のいちばん多いシートを使います
- 「新定価」と「現定価」があれば新定価を使います。品名の半角カナは全角に直します
- 「仕切」の列があれば、仕切の金額をそのまま使います。価格表の品番と通販サイトの型番が違う品は「照合用型式」の列を入れます
- 価格表が複数あるメーカーは合わせて使い、同じ品番は適用日の新しい価格表の行を使います
- .xls は Excel で .xlsx に保存し直してください

## 6. 掲載（自社で売っている商品）

点検は、価格表と「掲載している商品」を突き合わせます。掲載の入れ方は2つです。

- kvcart の SQLite を読む: `.env` の `KPRICEBOOK_KVCART_DB` を決めて、画面の「通販サイトから読み込む」か `php artisan kpricebook:sync-kvcart`。読むだけで開き、型番が「記号-品番」の商品をメーカーごとに取り込みます
- そのほかの通販システム: 掲載の表（`listings`）に、メーカー・品番・品名・売価（税抜）・表示している定価・商品番号を入れます。書き出した CSV から入れる取り込みを、お使いの通販システムに合わせて足してください

他店の相場（税込）は CSV で入れます（1列目 商品番号か「記号-品番」、2列目 税込）。

```sh
php artisan kpricebook:benchmarks 相場.csv
```

他店に合わせて下げた商品・別の式で付けた商品は「固定」にすると、点検で式に戻す案を出しません（画面の掲載の編集か `php artisan kpricebook:lock 固定.json`）。

## 7. 点検と値付けの案

メーカーの一覧の「点検する」か、`php artisan kpricebook:check [記号]` で点検します。作る案は次のとおりです。

| 案 | 内容 |
|---|---|
| 未掲載の品を載せる | 価格表にあって掲載していない（定価が下限以上の品だけ） |
| 売価を式に合わせる | 売価が式より決めた幅以上安い（高い方も知らせる設定にできます） |
| 定価を出さない | 定価を出しているのに、売価（税込）が定価以上 |
| 価格表から消えた | 掲載しているのに、いまの価格表のどれにも品番が無い |
| 同じ品番が2つ掲載 | 同じ品番の商品が2つ以上載っている |
| 他店の相場に合わせる | 他店の相場より高く、利益率の下限を守ったまま相場の1円下にできる |

案は「下書き」で入ります。「値付けの案」で承認・見送りを決め（売価を直してから承認もできます。利益率の下限を下回る売価は止まり、確かめた印を付けたときだけ承認できます）、「承認した案を CSV で書き出す」で書き出します（書き出した案は「書き出し済み」になります）。
点検をやり直すと、そのメーカーの点検の下書きだけを作り直します。承認・見送りにした案と同じものは出しません。書き出した案は、そのあとに掲載を読み直してもまだ直っていなければ「反映し忘れの疑い」としてもう一度出ます。

通販サイトに反映した変更を、案を経ずに記録するときは `php artisan kpricebook:record-applied 反映.json` を使います（何度流しても二重になりません）。

## 8. AI をつなぐ（MCP）

道具は5つです（メーカーの一覧・価格表を探す・1品の値付けを調べる・案の一覧・案を出す）。AI は売価を変えられません。AI が出した案も下書きで入り、利益率の下限を下回る案は受け付けません。AI の操作は「AIの操作記録」にすべて残ります。

- **SSH で（おすすめ）**: 手元のパソコンで `mcp/kpricebook_mcp_ssh.php` を MCP のサーバーとして登録します。SSH でサーバーに入り `php artisan kpricebook:mcp-call` を動かします。接続先は環境変数 `KPRICEBOOK_ENV_FILE` のファイル（`HETEML_SSH_HOST`・`HETEML_SSH_PORT`・`HETEML_SSH_USER`・`HETEML_SSH_PASS` を書いたもの。既定は `~/.kpricebook-ssh.env`）、本体の場所は `KPRICEBOOK_APP_DIR`、サーバーの PHP は `KPRICEBOOK_PHP` で渡します。手元に `sshpass` が要ります
  ```sh
  claude mcp add kpricebook -s user -- php /path/to/mcp/kpricebook_mcp_ssh.php
  ```
- **HTTP で**: `POST https://example.com/kpricebook/mcp`（`Authorization: Bearer <KPRICEBOOK_MCP_TOKEN>`）

## レンタルサーバーで気をつけること

- サイト全体の Content-Security-Policy が `unsafe-eval` を許さないと、管理画面（Livewire・Alpine.js）が動きません。`public/.htaccess` でこのフォルダだけ置き換えています。お使いのサーバーに合わせて直してください
- `public/.htaccess` は検索エンジンに載せない設定（noindex）にしています
- 大きな価格表（数千行）の取り込みと点検には時間がかかります。サーバーの PHP の実行時間の上限に気をつけてください

## ライセンス

MIT ライセンス（`LICENSE`）。Laravel・Filament ほか同梱の部品は、それぞれのライセンスに従います。
