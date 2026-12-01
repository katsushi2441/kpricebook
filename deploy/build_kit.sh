#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-12-01・Kurage BI Base と同じ形）。
#   outputs/kpricebook-kit-YYYYMMDD.zip  … app/（vendor は本番用だけ・画面の css と js 入り）・mcp/・demo/（見本の価格表 CSV）・INSTALL.md・LICENSE
# .env・データベース・ログ・テストは入れない。composer は Docker の composer:2 で動かす（PHP 8.3 に固定した platform のまま）。
# 配布物には当社の売価の式・仕入先の名前・当社のサーバーの場所を残さない（下の「配布用に置き換える」で既定値と例を差し替え、最後に grep で確かめる）。
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAMP=$(date +%Y%m%d)
WORK=$(mktemp -d)
KIT="$WORK/kpricebook"
mkdir -p "$KIT" "$ROOT/outputs"
rsync -a --exclude '.env' --exclude 'vendor' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'storage/app/private/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' \
  --exclude 'bootstrap/cache/*.php' --exclude 'CLAUDE.md' --exclude 'AGENTS.md' --exclude '.phpunit*' --exclude 'phpunit.xml' \
  "$ROOT/app/" "$KIT/app/"
# storage の空のフォルダの .gitignore は残す（無いと Laravel が書き込めない）
for d in storage/app/private storage/logs; do mkdir -p "$KIT/app/$d"; cp "$ROOT/app/$d/.gitignore" "$KIT/app/$d/" 2>/dev/null || true; done

# 配布用に置き換える（当社の値付けの既定値・仕入先の例・サーバーの場所）
python3 - "$KIT" <<'PY'
import pathlib, re, sys
kit = pathlib.Path(sys.argv[1])
def sub(rel, pairs):
    p = kit / rel; s = p.read_text(encoding='utf-8')
    for a, b in pairs:
        assert a in s, (rel, a)
        s = s.replace(a, b)
    p.write_text(s, encoding='utf-8')
# 売価の式の既定値（メーカーを足したときの初期値）は、どこの会社の値付けでもない見本の値にする
sub('app/app/Models/Maker.php', [("'mult' => 1.09, 'add_amount' => 1500", "'mult' => 1.2, 'add_amount' => 0"), ("'ship_cost' => 1500,", "'ship_cost' => 0,")])
sub('app/app/Filament/Resources/Makers/MakerResource.php', [("->default(1.09)", "->default(1.2)"), ("->label('足す額（円）')->numeric()->default(1500)", "->label('足す額（円）')->numeric()->default(0)"),
    ("->label('送料（円・1件）')->numeric()->default(1500)", "->label('送料（円・1件）')->numeric()->default(0)"), ('SWA-221640 の SWA', 'ABC-1001 の ABC'), ('KYS,KYS15,KYS16,KNM', 'ABC,ABC2,XYZ')])
sub('app/database/migrations/2026_12_01_001000_create_pricebook_tables.php', [("->default(1.09);", "->default(1.2);"), ("$t->integer('add_amount')->default(1500);", "$t->integer('add_amount')->default(0);"),
    ("$t->integer('ship_cost')->default(1500);", "$t->integer('ship_cost')->default(0);"), ('SWA など', 'ABC など')])
sub('app/database/migrations/2026_12_01_004000_add_alias_and_prefixes.php', [('（2026-12-01 岸保）', '（2026-12-01）'), ('KYS,KYS15,KYS16,KNM', 'ABC,ABC2,XYZ')])
sub('app/app/Services/KvcartSync.php', [('SWA-221640 → 精和産業の 221640', 'ABC-1001 → 記号 ABC のメーカーの 1001'), ('（岸保: KYS・KYS15・KYS16・KNM）', '')])
sub('app/app/Console/Commands/ImportPriceList.php', [('SWA など', 'ABC など')])
sub('app/app/Console/Commands/RecordApplied.php', [('"maker":"SWA","code":"221640"', '"maker":"ABC","code":"1001"')])
sub('app/app/Mcp/Tools.php', [('SWA など', 'ABC など')])
sub('app/app/Mcp/Server.php', [('当社の Claude Code はこちらを使う', 'SSH が使えるサーバーではこちらがおすすめ')])
sub('app/app/Console/Commands/McpCall.php', [('heteml に SSH で入って', 'サーバーに SSH で入って')])
sub('app/public/.htaccess', [('# Kurage Price Book（https://exbridge.jp/kpricebook/）— 2026-11-28\n# exbridge.jp 全体の CSP は', '# Kurage Price Book\n# サイト全体の CSP が')])
# 点検の中の当社の作業メモ（品番の例）を外す
p = kit / 'app/app/Services/Checker.php'; s = p.read_text(encoding='utf-8')
s2 = re.sub(r"\n\s*// （2026-12-01 RG-1 を公式で廃番として取り下げたのに[^\n]*", '', s); assert s2 != s; p.write_text(s2, encoding='utf-8')
PY

docker run --rm -u "$(id -u)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$KIT/app:/app" -w /app composer:2 \
  composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --no-scripts
docker run --rm -u "$(id -u)" -e HOME=/tmp -v "$KIT/app:/app" -w /app composer:2 php artisan package:discover --ansi >/dev/null
rm -f "$KIT/app/bootstrap/cache/"*.php
# MCP の SSH の入口: 接続先・PHP の場所は環境変数で渡す（当社のサーバーの場所は入れない）
mkdir -p "$KIT/mcp"
python3 - "$ROOT/mcp/kpricebook_mcp_ssh.php" "$KIT/mcp/kpricebook_mcp_ssh.php" <<'PY'
import sys
s = open(sys.argv[1], encoding='utf-8').read()
for a, b in [
    (" * Kurage Price Book — MCP（stdio）。heteml に SSH で入って Kurage Price Book を呼ぶ（2026-12-01）", " * Kurage Price Book — MCP（stdio）。サーバーに SSH で入って Kurage Price Book を呼ぶ"),
    (" *   合言葉を HTTP で送らずに済み、heteml の WAF にも止められない。当社が heteml を管理するのと同じ SSH で、\n", " *   合言葉を HTTP で送らずに済み、レンタルサーバーの WAF にも止められない。SSH で\n"),
    ("claude mcp add kpricebook -s user -- php /home/kojima/work/kpricebook/mcp/kpricebook_mcp_ssh.php", "claude mcp add kpricebook -s user -- php /path/to/mcp/kpricebook_mcp_ssh.php"),
    (" * SSH の接続先とパスワードは aixec/.env（HETEML_SSH_HOST・PORT・USER・PASS）から読む。Claude Code の設定には書かない。",
     " * SSH の接続先とパスワードは KPRICEBOOK_ENV_FILE のファイル（HETEML_SSH_HOST・PORT・USER・PASS）から読む。Claude Code の設定には書かない。"),
    ("getenv('KPRICEBOOK_ENV_FILE') ?: '/home/kojima/work/aixec/.env'", "getenv('KPRICEBOOK_ENV_FILE') ?: (getenv('HOME') . '/.kpricebook-ssh.env')"),
    ("getenv('KPRICEBOOK_PHP') ?: '/home/users/1/exbridge/bin/php'", "getenv('KPRICEBOOK_PHP') ?: 'php'"),
    ("/** heteml で kpricebook:mcp-call を動かし", "/** サーバーで kpricebook:mcp-call を動かし"),
    ('"aixec/.env に HETEML_SSH_HOST・USER・PASS がありません', '"KPRICEBOOK_ENV_FILE のファイルに HETEML_SSH_HOST・USER・PASS がありません'),
]:
    assert a in s, a
    s = s.replace(a, b)
open(sys.argv[2], 'w', encoding='utf-8').write(s)
PY
mkdir -p "$KIT/demo"; cp "$ROOT/demo/img/sample_kurage_koki_202701.csv" "$KIT/demo/"
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"

# 確かめる: 当社の式・仕入先・サーバーの場所・秘密が残っていないこと（vendor は除く）
if grep -rn -I -E "1\.09|1\.08|1,500|1500|精和|岸保|ホーヨー|SWA|KYS|KNM|exdirect|X-Direct|heteml|192\.168|/home/kojima|/home/users|aixec|HETEML_SSH_PASS=.|//exbridge\.jp/kpricebook" \
     "$KIT" --exclude-dir=vendor --exclude-dir=css --exclude-dir=js --exclude-dir=fonts --exclude='*.svg' --exclude=welcome.blade.php; then
  echo "！ 配布物に当社の情報が残っている（上の行）。zip を作らない" >&2; rm -rf "$WORK"; exit 1
fi
find "$KIT" \( -name '.env' -o -name '*.sqlite' -o -name '*.log' -o -name '*.key' \) | grep . && { echo "！ .env・DB・ログが入っている" >&2; rm -rf "$WORK"; exit 1; } || true

OUT="$ROOT/outputs/kpricebook-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kpricebook)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
