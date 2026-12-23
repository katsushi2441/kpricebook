<?php
/**
 * Kurage Price Book — MCP（stdio）。サーバーに SSH で入って Kurage Price Book を呼ぶ（2026-12-01）
 *
 * なぜ SSH か:
 *   合言葉を HTTP で送らずに済み、レンタルサーバーの WAF にも止められない。SSH で
 *   サーバーの上のコマンド（php artisan kpricebook:mcp-call）を直接呼ぶ（Kurage BI Base と同じ形）。
 *
 * 登録（Claude Code）:
 *   claude mcp add kpricebook -s user -- php /path/to/mcp/kpricebook_mcp_ssh.php
 *
 * SSH の接続先とパスワードは KPRICEBOOK_ENV_FILE のファイル（既定は ~/.kpricebook-ssh.env。HETEML_SSH_HOST・PORT・USER・PASS と KPRICEBOOK_APP_DIR・KPRICEBOOK_PHP）から読む。Claude Code の設定には書かない。
 * 1回目の呼び出しで SSH の接続を作り、10分間は使い回す（ControlMaster）。2回目からは速い。
 *
 * プロトコル: MCP stdio（JSON-RPC 2.0・1行1メッセージ）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Claude Code は標準入力をソケットでつなぐので、PHP の default_socket_timeout（60秒）で fgets が切れて
// 中継が60秒ごとに終わっていた（2026-12-19 kplaybook で実測）。待ち時間の上限を外す。
ini_set('default_socket_timeout', '-1');
stream_set_timeout(STDIN, 86400 * 365);

$envFile = getenv('KPRICEBOOK_ENV_FILE') ?: (getenv('HOME') . '/.kpricebook-ssh.env');
$env = [];
foreach (@file($envFile, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
    if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $l, $m)) { $env[$m[1]] = trim($m[2], " \t\"'"); }
}
$host = $env['HETEML_SSH_HOST'] ?? ''; $port = $env['HETEML_SSH_PORT'] ?? '22';
$user = $env['HETEML_SSH_USER'] ?? ''; $pass = $env['HETEML_SSH_PASS'] ?? '';
$app = getenv('KPRICEBOOK_APP_DIR') ?: ($env['KPRICEBOOK_APP_DIR'] ?? 'kpricebook_app');
$php = getenv('KPRICEBOOK_PHP') ?: ($env['KPRICEBOOK_PHP'] ?? 'php');
$client = getenv('KPRICEBOOK_MCP_CLIENT') ?: 'Claude Code（SSH）';
$ctl = sys_get_temp_dir() . '/kpricebook-ssh-%r@%h-%p';

function out(array $m): void { fwrite(STDOUT, json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); fflush(STDOUT); }

/** サーバーで kpricebook:mcp-call を動かし、1行送って1行受け取る。 */
function call_remote(string $line): array
{
    global $host, $port, $user, $pass, $app, $php, $client, $ctl;
    $remote = 'cd ' . $app . ' && ' . $php . ' artisan kpricebook:mcp-call --client=' . escapeshellarg($client);
    $cmd = ['sshpass', '-e', 'ssh', '-o', 'StrictHostKeyChecking=no', '-o', 'ControlMaster=auto', '-o', 'ControlPath=' . $ctl,
            '-o', 'ControlPersist=600', '-o', 'ConnectTimeout=20', '-p', $port, $user . '@' . $host, $remote];
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['SSHPASS' => $pass, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']);
    if (!is_resource($p)) { return [null, 'SSH を始められませんでした']; }
    fwrite($pipes[0], $line . "\n"); fclose($pipes[0]);
    $o = stream_get_contents($pipes[1]); $e = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $rc = proc_close($p);
    // 返事は読み直さずにそのまま渡す（読み直すと空の {} が [] に変わり、道具の形が壊れる）
    foreach (array_reverse(explode("\n", trim((string) $o))) as $l) {
        if (is_array(json_decode($l, true))) { return [trim($l), null]; }
    }
    return [null, 'Kurage Price Book から返事がありませんでした（終了コード ' . $rc . '）' . ($e ? ' ' . mb_substr(trim($e), 0, 200) : '')];
}

if ($host === '' || $user === '' || $pass === '') {
    fwrite(STDERR, "KPRICEBOOK_ENV_FILE のファイルに HETEML_SSH_HOST・USER・PASS がありません\n");
}
while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $msg = json_decode($line, true);
    if (!is_array($msg)) { out(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'JSON として読めません']]); continue; }
    $id = $msg['id'] ?? null;
    $method = (string) ($msg['method'] ?? '');
    if ($id === null && str_starts_with($method, 'notifications/')) { continue; }   // 通知には返事をしない
    [$raw, $err] = call_remote($line);
    if ($raw !== null) { fwrite(STDOUT, $raw . "\n"); fflush(STDOUT); continue; }
    out(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32000, 'message' => $err]]);
}
