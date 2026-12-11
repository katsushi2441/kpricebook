#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-12-01・Kurage BI Base と同じ形）。
#   outputs/kpricebook-kit-YYYYMMDD.zip  … app/（vendor は本番用だけ・画面の css と js 入り）・mcp/・demo/（見本の価格表 CSV）・INSTALL.md・LICENSE
# .env・データベース・ログ・テストは入れない。composer は Docker の composer:2 で動かす（PHP 8.3 に固定した platform のまま）。
# 配布物に社内の情報を残さない（下の「配布用に置き換える」で初期値と例を差し替え、最後に grep で確かめる）。
# 確かめる言葉の一覧は公開しないので kpricebook-sales/kit_forbidden.txt（手元だけのリポジトリ・1行1つの正規表現）に置く。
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

# 配布用に置き換える（メーカーを足したときの初期値・品番の例・作業メモ・サーバーの場所）。
# 置き換えは形で探す（このファイルにも、元の値や仕入先の名前は書かない）。
python3 - "$KIT" <<'PY'
import pathlib, re, sys
kit = pathlib.Path(sys.argv[1])
def sub(rel, pairs):
    p = kit / rel; s = p.read_text(encoding='utf-8')
    for pat, rep in pairs:
        s2, n = re.subn(pat, rep, s)
        # 2026-12-01 の commit でリポジトリ側から外したものは、もう見つからない。
        # 残っていないことは、最後の kit_forbidden.txt の grep で確かめる（2026-12-11）
        if not n: print(f"  （もう外してある）{rel}: {pat}")
        s = s2
    p.write_text(s, encoding='utf-8')
EX = 'ABC,ABC2,XYZ'
# 初期値は、どこの会社の値付けでもない見本の値（掛ける数 1.2・足す額 0・送料 0）にする
sub('app/app/Models/Maker.php', [(r"'mult' => [0-9.]+", "'mult' => 1.2"), (r"'add_amount' => \d+", "'add_amount' => 0"), (r"'ship_cost' => \d+", "'ship_cost' => 0")])
sub('app/app/Filament/Resources/Makers/MakerResource.php', [(r"(make\('mult'\).*?->default\()[0-9.]+", r"\g<1>1.2"), (r"(make\('add_amount'\).*?->default\()\d+", r"\g<1>0"),
    (r"(make\('ship_cost'\).*?->default\()\d+", r"\g<1>0"), (r"（[A-Z]+-\d+ の [A-Z]+）", "（ABC-1001 の ABC）"), (r"例: [A-Z0-9,]+", "例: " + EX)])
sub('app/database/migrations/2026_12_01_001000_create_pricebook_tables.php', [(r"(\('mult', 6, 4\)->default\()[0-9.]+", r"\g<1>1.2"),
    (r"(\('add_amount'\)->default\()\d+", r"\g<1>0"), (r"(\('ship_cost'\)->default\()\d+", r"\g<1>0"), (r"（[A-Z]+ など）", "（ABC など）")])
sub('app/database/migrations/2026_12_01_004000_add_alias_and_prefixes.php', [(r"（2026-12-01 [^）]+）", "（2026-12-01）"), (r"（[A-Z0-9,]+ のように", "（" + EX + " のように")])
sub('app/app/Services/KvcartSync.php', [(r"（例: [A-Z]+-\d+ → [^）]+）", "（例: ABC-1001 → 記号 ABC のメーカーの 1001）"), (r"記号が複数あるメーカー（[^）]+）", "記号が複数あるメーカー")])
sub('app/app/Console/Commands/ImportPriceList.php', [(r"（[A-Z]+ など）", "（ABC など）")])
sub('app/app/Console/Commands/RecordApplied.php', [(r'"maker":"[A-Z]+","code":"\d+"', '"maker":"ABC","code":"1001"')])
sub('app/app/Mcp/Tools.php', [(r"（[A-Z]+ など。", "（ABC など。")])
sub('app/app/Mcp/Server.php', [(r"当社の Claude Code はこちらを使う", "SSH が使えるサーバーではこちらがおすすめ")])
sub('app/app/Console/Commands/McpCall.php', [(r"サーバー に SSH で入って", "サーバーに SSH で入って")])
sub('app/public/.htaccess', [(r"# Kurage Price Book（https://[^）]+）— [0-9-]+\n# [a-z.]+ 全体の CSP は", "# Kurage Price Book\n# サイト全体の CSP が")])
# 点検の中の作業メモ（日付つきの括弧書き）を外す
sub('app/app/Services/Checker.php', [(r"\n\s*// （2026-12-01 [^\n]*", "")])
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
    (" * Kurage Price Book — MCP（stdio）。サーバー に SSH で入って Kurage Price Book を呼ぶ（2026-12-01）", " * Kurage Price Book — MCP（stdio）。サーバーに SSH で入って Kurage Price Book を呼ぶ"),
    (" *   合言葉を HTTP で送らずに済み、サーバー の WAF にも止められない。当社が サーバー を管理するのと同じ SSH で、\n", " *   合言葉を HTTP で送らずに済み、レンタルサーバーの WAF にも止められない。SSH で\n"),
    ("claude mcp add kpricebook -s user -- php /path/to/work/kpricebook/mcp/kpricebook_mcp_ssh.php", "claude mcp add kpricebook -s user -- php /path/to/mcp/kpricebook_mcp_ssh.php"),
    (" * SSH の接続先とパスワードは aixec/.env（HETEML_SSH_HOST・PORT・USER・PASS）から読む。Claude Code の設定には書かない。",
     " * SSH の接続先とパスワードは KPRICEBOOK_ENV_FILE のファイル（HETEML_SSH_HOST・PORT・USER・PASS）から読む。Claude Code の設定には書かない。"),
    ("getenv('KPRICEBOOK_ENV_FILE') ?: '/path/to/work/aixec/.env'", "getenv('KPRICEBOOK_ENV_FILE') ?: (getenv('HOME') . '/.kpricebook-ssh.env')"),
    ("getenv('KPRICEBOOK_PHP') ?: '/path/to/home/bin/php'", "getenv('KPRICEBOOK_PHP') ?: 'php'"),
    ("/** サーバー で kpricebook:mcp-call を動かし", "/** サーバーで kpricebook:mcp-call を動かし"),
    ('"aixec/.env に HETEML_SSH_HOST・USER・PASS がありません', '"KPRICEBOOK_ENV_FILE のファイルに HETEML_SSH_HOST・USER・PASS がありません'),
]:
    assert a in s, a
    s = s.replace(a, b)
open(sys.argv[2], 'w', encoding='utf-8').write(s)
PY
mkdir -p "$KIT/demo"; cp "$ROOT/demo/img/sample_kurage_koki_202701.csv" "$KIT/demo/"
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"

# 確かめる: 社内の情報（kit_forbidden.txt の言葉）・サーバーの場所・秘密が残っていないこと（vendor は除く）
FORBID="${KPRICEBOOK_KIT_FORBIDDEN:-/path/to/work/kpricebook-sales/kit_forbidden.txt}"
[ -s "$FORBID" ] || { echo "！ $FORBID が無い（配布物を確かめられないので zip を作らない）" >&2; rm -rf "$WORK"; exit 1; }
if grep -rn -I -E -f "$FORBID" "$KIT" --exclude-dir=vendor --exclude-dir=css --exclude-dir=js --exclude-dir=fonts --exclude='*.svg' --exclude=welcome.blade.php; then
  echo "！ 配布物に社内の情報が残っている（上の行）。zip を作らない" >&2; rm -rf "$WORK"; exit 1
fi
find "$KIT" \( -name '.env' -o -name '*.sqlite' -o -name '*.log' -o -name '*.key' \) | grep . && { echo "！ .env・DB・ログが入っている" >&2; rm -rf "$WORK"; exit 1; } || true

OUT="$ROOT/outputs/kpricebook-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kpricebook)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
