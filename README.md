# Kurage Price Book（kpricebook）

メーカーの価格表と売価の式で、自社の値付けを点検し、AI と人で直していく価格表・値付けの管理システムです。
Laravel 13 ＋ Filament 5（どちらも MIT）で作り、PHP のレンタルサーバーで動きます（Kurage BI Base と同じ作り）。

- 本番（社内用・ログイン必須・noindex）: https://exbridge.jp/kpricebook/admin
- 作り始め: 2026-12-01（ユーザー指示「価格表・値付け管理…順番につくって」。名前はユーザーが kpricebook／Kurage Price Book に決定）

## できること

| | |
|---|---|
| メーカーと売価の式 | メーカーごとに「売価（税抜）= 仕切 × 掛ける数 ＋ 足す額」・丸め方・価格表の定価が税抜か税込か・掛け率の区分（仕切区分 A・A3・P など）・送料と利益率の下限・載せる品の定価の下限 |
| 価格表 | Excel（.xlsx）・CSV を取り込む。見出しの行と列（品番・品名・定価・区分・掛け率）を言葉で見つけ、シートを選ばなければ行のいちばん多いシートを使う。「新定価」と「現定価」があれば新定価。半角カナは全角に |
| 掲載 | 通販サイトで売っている商品。kvcart（X-Direct）の SQLite を読むだけで開き、型番「記号-品番」でメーカーごとに取り込む。他店の相場（税込）は CSV で入れる。他店に合わせて下げた商品は「固定」にして点検で戻さない |
| 点検 | いまの価格表と掲載を突き合わせ、値付けの案（下書き）を作る: 未掲載の品を載せる・式より安い・定価を出しているのに売価（税込）が定価以上・価格表に無い（廃番の疑い）・他店の相場より高く、利益率の下限を守って下げられる |
| 値付けの案 | 人が承認・見送りを決める（売価を直してから承認もできる）。承認した案を CSV で書き出す（書き出し済みになる） |
| MCP | AI が価格表・式・掲載を調べ、値付けの案を出す。**AI は売価を変えられない。案は下書きで入り、利益率の下限を下回る案は受け付けない** |

## 守っている線

- 価格表と掲載は読むだけ。通販サイトのデータベースには書き込まない（売価を変えるのは、承認した案の CSV を見て人が行う）
- 点検と AI は下書きしか作れない。点検をやり直すと、そのメーカーの点検の下書きだけ作り直す（承認・見送りにした案と同じものは出さない）
- 式からのずれは、既定では「式より安い」ものだけを知らせる（他店に合わせて高く・安く付けた商品があるため。メーカーの設定で高い方も知らせられる）

## コマンド

```sh
php artisan kpricebook:import SWA 価格表.xlsx --title="2025年11月 新価格リスト" --date=2025-11-01   # 価格表を取り込む
php artisan kpricebook:sync-kvcart          # 通販サイト（kvcart）の掲載を読む（KPRICEBOOK_KVCART_DB）
php artisan kpricebook:benchmarks 相場.csv  # 他店の相場（1列目 商品番号か「記号-品番」、2列目 税込）
php artisan kpricebook:check [SWA]          # 点検して値付けの案を作る
php artisan kpricebook:record-applied 反映.json  # 通販サイトに反映した変更を「書き出し済み」の案として記録（何度流しても二重にならない）
```

## 反映したら必ず記録する

通販サイト（kvcart）の値段・定価・掲載を変えたら、点検の案を経ていない変更も `kpricebook:record-applied` で記録する（品番・案の種類・いまの売価・新しい売価・理由・だれの指示か）。
点検は「点検が作った下書き」を作り直すので、反映済みにしないまま点検を流すと記録が消える。案を反映済みにするときに tinker の1行で書くと引用符で壊れやすい（2026-12-01 に失敗して記録が抜けた）ので、JSON のファイルで渡す。

## 置き方（heteml）

- 本体 `~/kpricebook_app`（公開フォルダの外）、入口 `~/web/exbridge_jp/kpricebook/`。`bash deploy/deploy.sh` で送る（.env・storage の中身・データベースは送らない）
- 部品は手元の Docker（`composer:2`）で揃える。手元の PHP は 8.1 なので、artisan も `docker run … composer:2 php artisan …` で動かす
- 画面の確認: `/usr/bin/python3 scripts/screens.py`（使い捨てのブラウザでログインして主な画面を撮る → outputs/screens/）
- CSP は Kurage BI Base と同じく `public/.htaccess` でこの下だけ置き換えている

## MCP（Claude Code）

```sh
claude mcp add kpricebook -s user -- php /home/kojima/work/kpricebook/mcp/kpricebook_mcp_ssh.php
```

道具: list_makers・search_items・price_check・list_proposals・propose_price。SSH で heteml の `php artisan kpricebook:mcp-call` を呼ぶ。AI の操作は「AIの操作記録」に残る。

## いまのデータ（2026-12-01）

- 精和産業（SWA）: 式 仕切×1.09＋1,000円・ずれ 0%・載せる品は定価2,000円以上。価格表「2025年11月 新価格リスト rev5」5,915行（シート date）。掲載 3,936品
- 12/1 の反映をすべて記録済み: 式に合わせる 964・未掲載を載せる 865・定価を出さない 765・取り下げ 227・重複 5。残る下書きは 未掲載 1（RG-1）・価格表に無い 77（公式でも決めきれない品。精和には問い合わせない）
- 2つ目の価格表「公式サイト・総合カタログで確認（機械・各種）」18行
