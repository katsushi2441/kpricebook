#!/usr/bin/env bash
# Kurage Price Book の公開デモを proto.exbridge.jp/kpricebook/ に置く（2026-12-01・Kurage BI Base のデモと同じ形）。
#   本体: KPRICEBOOK_DEMO_APP_DIR（公開フォルダの外。本番とは別）
#   入口: KPRICEBOOK_DEMO_PUBLIC_DIR（public/ の中身＋ demo/img → demo-img/）
# 置き場所・PHP の場所・SSH の接続先は KPRICEBOOK_ENV_FILE のファイル（既定は ~/.kpricebook-ssh.env）に書く。
# データは架空のメーカー3社と架空の通販サイト「くらげストア」。毎時 `kpricebook:demo-seed --fresh` で元に戻す（kdeck のゴールで毎時動かす）。
# 通販サイト（kvcart）のデータベースは使わない（KPRICEBOOK_KVCART_DB は空。掲載は見本のデータを直接入れる）。
# デモのログイン（公開する）は aixec/.env の KPRICEBOOK_DEMO_EMAIL・KPRICEBOOK_DEMO_PASSWORD。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . "${KPRICEBOOK_ENV_FILE:-$HOME/.kpricebook-ssh.env}"; set +a
: "${KPRICEBOOK_DEMO_APP_DIR:?KPRICEBOOK_DEMO_APP_DIR が無い}" "${KPRICEBOOK_DEMO_PUBLIC_DIR:?KPRICEBOOK_DEMO_PUBLIC_DIR が無い}"
UP=$(printf '../%.0s' $(seq $(echo "$KPRICEBOOK_DEMO_PUBLIC_DIR" | tr '/' '\n' | grep -c .)))
: "${KPRICEBOOK_DEMO_PASSWORD:?aixec/.env に KPRICEBOOK_DEMO_PASSWORD が無い}"
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
PHP=${KPRICEBOOK_PHP:-php}
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:$KPRICEBOOK_DEMO_APP_DIR/"
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/$UP$KPRICEBOOK_DEMO_APP_DIR/#g" "$TMP/index.php"
# デモの説明ページ（/kpricebook/）は検索に載せる。管理画面（/kpricebook/admin…）だけ noindex
python3 - "$TMP/.htaccess" <<'PY'
import sys
p = sys.argv[1]; s = open(p).read()
s = s.replace('  Header always set X-Robots-Tag "noindex, nofollow"\n',
              '  <If "%{THE_REQUEST} =~ m#^[A-Z]+ /kpricebook/(admin|livewire)#">\n    Header always set X-Robots-Tag "noindex, nofollow"\n  </If>\n')
assert '/kpricebook/(admin|livewire)#' in s
# 説明ページのアクセス計測（kurage.exbridge.jp/simpletrack.php）だけは読み込めるようにする
s = s.replace("script-src 'self' 'unsafe-inline' 'unsafe-eval';", "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://kurage.exbridge.jp;")
assert 'https://kurage.exbridge.jp;' in s
open(p, 'w').write(s)
PY
mkdir -p "$TMP/demo-img"; cp -a ../demo/img/. "$TMP/demo-img/" 2>/dev/null || true
rsync -az -e "$SSH" "$TMP/" "$DEST:$KPRICEBOOK_DEMO_PUBLIC_DIR/"
rm -rf "$TMP"
# サーバーによっては、送った直後に別のホストからファイルが見えないことがある（2026-12-01 に vendor の一部が見えず Fatal）。失敗したら少し待って1回だけやり直す
remote() {
$SSH "$DEST" bash -s <<REMOTE
set -e
cd ~/$KPRICEBOOK_DEMO_APP_DIR
mkdir -p storage/logs storage/framework/sessions storage/framework/cache/data storage/framework/views bootstrap/cache
if [ ! -f .env ]; then
  cat > .env <<ENV
APP_NAME="Kurage Price Book"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://proto.exbridge.jp/kpricebook
APP_TIMEZONE=Asia/Tokyo
APP_LOCALE=ja
APP_FALLBACK_LOCALE=ja
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=sqlite
SESSION_DRIVER=file
SESSION_PATH=/kpricebook
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
KPRICEBOOK_DEMO=true
KPRICEBOOK_ADMIN_EMAILS=
KPRICEBOOK_MCP_TOKEN=
KPRICEBOOK_KVCART_DB=
KPRICEBOOK_KVCART_URL=
ENV
fi
grep -q '^APP_KEY=base64:' .env || $PHP artisan key:generate --force >/dev/null
# デモのログインと販売ページの URL は毎回 aixec/.env の値に合わせる
grep -v -E '^(KPRICEBOOK_DEMO_EMAIL|KPRICEBOOK_DEMO_PASSWORD|KPRICEBOOK_STORE_URL)=' .env > .env.tmp
printf 'KPRICEBOOK_DEMO_EMAIL=%s\nKPRICEBOOK_DEMO_PASSWORD=%s\nKPRICEBOOK_STORE_URL="%s"\n' '${KPRICEBOOK_DEMO_EMAIL:-demo@example.com}' '${KPRICEBOOK_DEMO_PASSWORD}' '${KPRICEBOOK_STORE_URL:-https://kappstore.exbridge.jp/app.php?id=c0afc3190603bc2e#ref=kpricebook-demo}' >> .env.tmp
mv .env.tmp .env; chmod 600 .env
touch database/database.sqlite
$PHP artisan migrate --force >/dev/null
$PHP artisan kpricebook:demo-seed --fresh
$PHP artisan optimize >/dev/null
REMOTE
}
remote || { echo "やり直す（20秒後）" >&2; sleep 20; remote; }
code=$(curl -s -o /dev/null -w '%{http_code}' https://proto.exbridge.jp/kpricebook/)
echo "published: https://proto.exbridge.jp/kpricebook/ (HTTP $code)"
