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
php artisan kpricebook:lock 固定.json         # 他店に合わせた・別の式で付けた掲載を「固定」（点検で式に戻さない）
php artisan kpricebook:record-applied 反映.json  # 通販サイトに反映した変更を「書き出し済み」の案として記録（何度流しても二重にならない）
```

## 問屋の価格表（岸保）

- 価格表の品番（永久品番）と通販サイトの型番が違うときは、価格表の CSV に「照合用型式」の列を入れる（通販サイトの「記号-」のあと）。点検は品番か照合用型式のどちらかで掲載とつなぐ
- 価格表に「仕切」の列があれば、仕切の金額をそのまま使う（掛率から計算し直さない）
- メーカーの「型番の頭の記号（複数）」に KYS,KYS15,KYS16,KNM のように並べる
- 岸保は2つの価格表: kdbagent の記録（品番ごとの最新の定価・仕入れ値・1,657行）と、Vol.118 のうち X-Direct につながった行（730行）。作り方は kvcart-sales/kishiyasu_kpricebook_20261201/（match.py: 型番＝永久品番・名前の永久品番・カタログ番号・型番＝価格表の型式でつなぎ、名前の中の型式でつないだ品は定価が同じときだけ）
- ホーヨー（仕切×1.08＋1,200円）と、他店の相場に合わせて下げた品は固定

## 反映したら必ず記録する

通販サイト（kvcart）の値段・定価・掲載を変えたら、点検の案を経ていない変更も `kpricebook:record-applied` で記録する（品番・案の種類・いまの売価・新しい売価・理由・だれの指示か）。
点検は「点検が作った下書き」を作り直すので、反映済みにしないまま点検を流すと記録が消える。案を反映済みにするときに tinker の1行で書くと引用符で壊れやすい（2026-12-01 に失敗して記録が抜けた）ので、JSON のファイルで渡す。

## 置き方（heteml）

- 本体 `~/kpricebook_app`（公開フォルダの外）、入口 `~/web/exbridge_jp/kpricebook/`。`bash deploy/deploy.sh` で送る（.env・storage の中身・データベースは送らない）
- 部品は手元の Docker（`composer:2`）で揃える。手元の PHP は 8.1 なので、artisan も `docker run … composer:2 php artisan …` で動かす
- 画面の確認: `/usr/bin/python3 scripts/screens.py`（使い捨てのブラウザでログインして主な画面を撮る → outputs/screens/）
- CSP は Kurage BI Base と同じく `public/.htaccess` でこの下だけ置き換えている

## 公開デモと販売（2026-12-01）

- デモ: https://proto.exbridge.jp/kpricebook/ （本体 `~/kpricebook_demo_app`・`bash deploy/deploy_demo.sh`）。架空のメーカー3社と架空の通販サイトのデータ（`kpricebook:demo-seed`）。kvcart のデータベースは使わない
- 毎時の初期化: `cd ~/kpricebook_demo_app && /home/users/1/exbridge/bin/php artisan kpricebook:demo-seed --fresh`（デモのサーバーで。本番の ~/kpricebook_app では絶対に流さない）
- デモのログインは aixec/.env の KPRICEBOOK_DEMO_EMAIL・KPRICEBOOK_DEMO_PASSWORD（デモのページに公開する）
- 画面の確認: `/usr/bin/python3 scripts/demo_screens.py [--check]`（使い捨てのブラウザでログイン・点検を押す・主な画面を撮る → outputs/demo_screens/）
- 配布物: `bash deploy/build_kit.sh` → outputs/kpricebook-kit-YYYYMMDD.zip（.env・DB・ログ・テストは入れない。売価の式の既定値・仕入先の例・サーバーの場所は配布用に置き換え、残っていれば zip を作らない）。導入の手順は INSTALL.md
- Kurage App Store: https://kappstore.exbridge.jp/app.php?id=c0afc3190603bc2e （税抜100,000円。出品の作業は kpricebook-sales/）

## MCP（Claude Code）

```sh
claude mcp add kpricebook -s user -- php /home/kojima/work/kpricebook/mcp/kpricebook_mcp_ssh.php
```

道具: list_makers・search_items・price_check・list_proposals・propose_price。SSH で heteml の `php artisan kpricebook:mcp-call` を呼ぶ。AI の操作は「AIの操作記録」に残る。

## いまのデータ（2026-12-01）

- 精和産業（SWA）: 式 仕切×1.09＋1,000円・ずれ 0%・載せる品は定価2,000円以上。価格表「2025年11月 新価格リスト rev5」5,915行（シート date）。掲載 3,936品
- 12/1 の反映をすべて記録済み: 式に合わせる 964・未掲載を載せる 865・定価を出さない 765・取り下げ 227・重複 5。残る下書きは 価格表に無い 77（公式でも決めきれない品。精和には問い合わせない）
- 2つ目の価格表「公式サイト・総合カタログで確認（機械・各種）」18行
