#!/usr/bin/env bash
# Kurage Price Book をサーバーに置く。
#   本体: KPRICEBOOK_APP_DIR（公開フォルダの外）
#   入口: KPRICEBOOK_PUBLIC_DIR（public/ の中身。index.php だけ本体の場所を指すように書き換える）
# 置き場所と SSH の接続先は KPRICEBOOK_ENV_FILE のファイル（既定は ~/.kpricebook-ssh.env）に書く。
# .env・storage の中身・データベースは送らない（サーバー側のものを使う）。
# --delete で消さないよう、データベースの控え・取り込んだファイル・起動用の控え（bootstrap/cache）も外す。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . "${KPRICEBOOK_ENV_FILE:-$HOME/.kpricebook-ssh.env}"; set +a
: "${KPRICEBOOK_APP_DIR:?KPRICEBOOK_APP_DIR が無い}" "${KPRICEBOOK_PUBLIC_DIR:?KPRICEBOOK_PUBLIC_DIR が無い}"
UP=$(printf '../%.0s' $(seq $(echo "$KPRICEBOOK_PUBLIC_DIR" | tr '/' '\n' | grep -c .)))
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.*' \
  --exclude 'storage/app/*' --exclude 'storage/import' --exclude 'bootstrap/cache/*' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:$KPRICEBOOK_APP_DIR/"
# 入口（public の中身）。index.php は本体を公開フォルダからの相対の場所で読む
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/$UP$KPRICEBOOK_APP_DIR/#g" "$TMP/index.php"
rsync -az -e "$SSH" "$TMP/" "$DEST:$KPRICEBOOK_PUBLIC_DIR/"
rm -rf "$TMP"
echo "deployed"
