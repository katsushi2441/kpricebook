@php
    $url = 'https://proto.exbridge.jp/kpricebook/';
    $title = '価格表・価格設定の管理｜Kurage Price Book デモ（メーカーの価格表で売価を点検）';
    $desc = 'メーカーの価格表（Excel・CSV）を取り込み、メーカーごとの売価の式で自社の売価を点検し、値上げの反映漏れ・定価を超えた売価・廃番の疑い・他店の相場より高い品を値付けの案にまとめる価格表・価格設定の管理システム。案は人が承認してから書き出します。架空のメーカーと通販サイトのデータで実物を触れるデモです。';
    $share = "【Kurage Price Book】メーカーの価格表を取り込み、売価の式で自社の値付けを点検して、値付けの案を人が承認する価格表・価格設定の管理システムです。\n".$url;
    $store = config('kpricebook.store_url', 'https://kappstore.exbridge.jp/');
@endphp
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kurage Price Book">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $url }}demo-img/og.png">
<meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="https://exbridge.jp/images/logo-mark-128.png">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'Kurage Price Book', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'PHP が動くサーバー', 'description' => $desc, 'url' => $url, 'image' => $url.'demo-img/og.png', 'inLanguage' => 'ja', 'publisher' => ['@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>
<style>
:root{--ink:#1f2937;--sub:#4b5563;--line:#e5e7eb;--acc:#d97706;--teal:#0f766e;--bg:#fafaf9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:-apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.8}
a{color:var(--teal)}
header.top{background:#fff;border-bottom:1px solid var(--line)}
.wrap{max-width:1040px;margin:0 auto;padding:0 16px}
header.top .wrap{display:flex;align-items:center;gap:10px;height:58px}
header.top img{width:32px;height:32px}
header.top a.brand{font-weight:700;color:var(--ink);text-decoration:none;font-size:17px}
header.top .by{margin-left:auto;font-size:12.5px;color:var(--sub)}
.hero{background:#fff;border-bottom:1px solid var(--line)}
.hero .wrap{display:grid;grid-template-columns:1fr 200px;gap:24px;align-items:center;padding:34px 16px 30px}
.hero h1{font-size:clamp(23px,4vw,34px);line-height:1.35;margin:0 0 12px}
.hero p{margin:0;color:var(--sub);font-size:15.5px}
.hero img.mascot{width:100%;max-width:200px;height:auto;object-fit:contain}
.share{display:flex;flex-wrap:wrap;gap:8px;padding:12px 0}
.share a,.share button{font:inherit;font-size:13px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 14px;color:var(--ink);text-decoration:none;cursor:pointer}
.login{background:#fff;border:2px solid var(--acc);border-radius:12px;padding:18px 20px;margin:8px 0 26px;display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center}
.login h2{margin:0 0 4px;font-size:18px}
.login dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:6px 0 0;font-size:14.5px}
.login dt{color:var(--sub)} .login dd{margin:0;font-family:ui-monospace,Menlo,monospace;word-break:break-all}
.btn{display:inline-block;background:var(--acc);color:#fff;font-weight:700;border-radius:8px;padding:12px 22px;text-decoration:none;white-space:nowrap}
section.s{margin:0 0 34px}
section.s h2{font-size:21px;margin:0 0 12px;padding-left:10px;border-left:5px solid var(--acc);line-height:1.4}
.shot{background:#fff;border:1px solid var(--line);border-radius:10px;padding:8px;margin:12px 0}
.shot img{width:100%;height:auto;display:block;border-radius:6px}
.shot figcaption{font-size:13px;color:var(--sub);padding:6px 4px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.card h3{margin:0 0 6px;font-size:16px}
.card p{margin:0;font-size:14.5px;color:var(--sub)}
ol.steps{padding-left:1.3em;margin:0} ol.steps li{margin:0 0 6px}
.note{font-size:13.5px;color:var(--sub)}
code{font-family:ui-monospace,Menlo,monospace;font-size:.92em;background:#f3f4f6;border-radius:4px;padding:1px 5px}
footer{border-top:1px solid var(--line);background:#fff;font-size:13px;color:var(--sub);padding:18px 0;margin-top:20px}
@media (max-width:720px){header.top .by{display:none}header.top a.brand{white-space:nowrap}.hero .wrap{grid-template-columns:1fr}.hero img.mascot{max-width:120px}.login{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <img src="https://exbridge.jp/images/logo-mark-128.png" alt="エクスブリッジ" width="32" height="32">
  <a class="brand" href="{{ $url }}">Kurage Price Book</a>
  <span class="by">株式会社エクスブリッジ（名古屋）</span>
</div></header>

<div class="hero"><div class="wrap">
  <div>
    <h1>メーカーの価格表で、自社の売価を点検する価格表・価格設定の管理システム</h1>
    <p>Kurage Price Book は、メーカーの価格表（Excel・CSV）を取り込み、メーカーごとに決めた売価の式と、通販サイトに載せている売価を突き合わせます。値上げを反映していない品、売価が定価を超えているのに定価を出している品、価格表から消えた品、他店の相場より高い品を「値付けの案」にまとめ、人が承認したものだけを書き出します。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png" alt="Kurage のマスコット" width="200" height="200">
</div></div>

<main class="wrap">
  <div class="share">
    <a href="https://x.com/intent/post?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">Xで共有</a>
    <button type="button" data-copy="{{ $share }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='コピーしました'})">紹介文とURLをコピー</button>
  </div>

  <div class="login">
    <div>
      <h2>デモを触る</h2>
      <div class="note">架空のメーカー3社（工具・化学品・梱包資材）の価格表と、架空の通販サイト「くらげストア」の掲載が入っています。売価の式・掛け率・送料も見本のために作った数字です。中身は1時間ごとに元に戻ります。</div>
      <dl><dt>メール</dt><dd>{{ config('kpricebook.demo_email') }}</dd><dt>パスワード</dt><dd>{{ config('kpricebook.demo_password') }}</dd></dl>
    </div>
    <a class="btn" href="{{ url('/admin') }}">デモを開く</a>
  </div>

  <section class="s">
    <h2>値付けの案：点検が見つけた直すところを、人が承認する</h2>
    <figure class="shot"><img src="demo-img/proposals.png" alt="Kurage Price Book の値付けの案の一覧。状態・案の種類・品番・品名・いまの売価・案の売価・理由が並ぶ" width="1400" height="900"><figcaption>点検が作った案は「下書き」で入ります。理由を見て、承認か見送りを決めます。売価を直してから承認することもできます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>点検で見つけること</h2>
    <div class="grid">
      <div class="card"><h3>式より安い売価</h3><p>新しい価格表で仕切が上がったのに、売価が古いまま。メーカーごとの式（仕切 × 掛ける数 ＋ 足す額）で出した売価と比べ、決めた幅より安いものを知らせます。</p></div>
      <div class="card"><h3>定価を超えた売価</h3><p>売価（税込）が定価以上なのに、商品ページに定価を出している品。「定価を出さない」の案にします。</p></div>
      <div class="card"><h3>価格表から消えた品</h3><p>掲載しているのに、いまの価格表のどれにも品番が無い品。廃番や品番の変更を確かめるきっかけになります。</p></div>
      <div class="card"><h3>まだ載せていない品</h3><p>価格表にあって掲載していない品を、式で出した売価で「載せる」案にします。定価がいくら以上の品だけ、とメーカーごとに絞れます。</p></div>
      <div class="card"><h3>他店の相場より高い品</h3><p>他店の相場（税込）を CSV で入れておくと、利益率の下限を守ったまま相場の1円下にできる品だけを案にします。下限を割る値下げは出しません。</p></div>
      <div class="card"><h3>同じ品番が2つ</h3><p>同じ品番の商品が通販サイトに2つ載っているものを知らせます。値段が違えば、片方は古い値段のままです。</p></div>
    </div>
  </section>

  <section class="s">
    <h2>メーカーごとに、売価の式と掛け率を持つ</h2>
    <figure class="shot"><img src="demo-img/makers.png" alt="メーカーの一覧。記号・売価の式・掛け率の区分・価格表・掲載の数" width="1400" height="900"><figcaption>メーカーごとに、売価の式・丸め方・掛け率の区分・価格表の定価が税抜か税込か・送料・利益率の下限を決めます。「点検する」でそのメーカーを点検します。</figcaption></figure>
    <div class="grid">
      <div class="card"><h3>価格表の取り込み</h3><p>Excel（.xlsx）と CSV。品番・品名・定価・区分・掛け率の列を見出しの言葉で見つけます。「新定価」と「現定価」があれば新定価を使い、半角カナは全角に直します。</p></div>
      <div class="card"><h3>価格表を重ねて使う</h3><p>部品の価格表に、改定の価格表やカタログで確かめた品を足していけます。同じ品番は適用日の新しい価格表の行を使います。</p></div>
      <div class="card"><h3>型番が違っても照合</h3><p>問屋の価格表のように品番と通販サイトの型番が違うときは「照合用型式」の列でつなぎます。</p></div>
      <div class="card"><h3>合わせて下げた品は固定</h3><p>他店に合わせて下げた品は「固定」にしておくと、点検で式に戻す案を出しません。</p></div>
    </div>
  </section>

  <section class="s">
    <h2>AI は案を出すだけ。売価は変えられない</h2>
    <p>Claude などの AI と MCP でつながり、価格表・式・掲載を調べて値付けの案を出せます。AI が出した案も「下書き」で入り、利益率の下限を下回る案は受け付けません。AI の操作は「AIの操作記録」にすべて残ります。デモには、AI（見本）が1品を調べて案を出した記録が入っています。</p>
    <p class="note">通販サイトのデータベースには書き込みません。売価を変えるのは、承認した案の CSV を見て人が行います。</p>
  </section>

  <section class="s">
    <h2>デモで試せること</h2>
    <ol class="steps">
      <li>「ダッシュボード」で、承認を待っている案の数を種類ごとに見る</li>
      <li>「値付けの案」で、理由を読んで承認か見送りを押す。承認した案は「承認した案を CSV で書き出す」で Excel で開ける CSV になります</li>
      <li>「メーカー」で（架空）くらげ工機の「点検する」を押す。承認・見送りにした案は、点検をやり直しても同じものは出ません</li>
      <li>「価格表」で、4月の価格表と10月の改定価格表を開き、品番ごとの定価・区分・仕切を見る</li>
      <li>見本の価格表 <a href="demo-img/sample_kurage_koki_202701.csv" download>sample_kurage_koki_202701.csv</a>（電動工具の値上げ）を「価格表を取り込む」で（架空）くらげ工機に取り込み、もう一度点検する</li>
    </ol>
    <p class="note">デモで取り込めるファイルは 2MB まで。通販サイトからの読み込み（kvcart）は、お使いのサーバーで設定したときに使えます。</p>
  </section>

  <section class="s">
    <h2>動く環境</h2>
    <p>Laravel と Filament（どちらも MIT ライセンス）で作っています。PHP 8.3 と SQLite が使えるレンタルサーバーで動きます。</p>
    <ul>
      <li><a href="{{ $store }}">Kurage Price Book の販売ページ（Kurage App Store・ソースコード一式）</a></li>
    </ul>
  </section>
</main>
<footer><div class="wrap">Kurage Price Book ・ 株式会社エクスブリッジ（名古屋） ・ <a href="https://exbridge.jp/#ref=kpricebook-demo">exbridge.jp</a></div></footer>
</body>
</html>
