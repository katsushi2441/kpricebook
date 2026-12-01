<?php

// Kurage Price Book の設定（2026-12-01）
return [
    // 管理画面に入れる人のメールアドレス（カンマ区切り）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KPRICEBOOK_ADMIN_EMAILS', ''))))),

    // MCP の入口の合言葉（Authorization: Bearer で渡す）
    'mcp_token' => (string) env('KPRICEBOOK_MCP_TOKEN', ''),

    // 掲載の読み込み先: kvcart の SQLite（読むだけで開く）と、商品ページの URL の頭
    'kvcart_db' => (string) env('KPRICEBOOK_KVCART_DB', ''),
    'kvcart_url' => (string) env('KPRICEBOOK_KVCART_URL', ''),

    // 公開デモのときだけ true
    'demo' => (bool) env('KPRICEBOOK_DEMO', false),
    'demo_email' => (string) env('KPRICEBOOK_DEMO_EMAIL', 'demo@example.com'),
    'demo_password' => (string) env('KPRICEBOOK_DEMO_PASSWORD', ''),
    // デモの説明ページから案内する販売ページ（Kurage App Store）
    'store_url' => (string) env('KPRICEBOOK_STORE_URL', 'https://kappstore.exbridge.jp/'),
];
