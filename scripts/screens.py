#!/usr/bin/env python3
"""本番の Kurage Price Book にログインして、主な画面を撮る（確認用・2026-12-01）。
使い捨てのブラウザ（Playwright の Chromium）で開く。ログインは aixec/.env の KBIBASE_ADMIN_EMAIL / PASS（同じ管理者）。
  /usr/bin/python3 scripts/screens.py [base_url]  → outputs/screens/*.png と、画面ごとのエラーの有無"""
import os, sys
from playwright.sync_api import sync_playwright
BASE = (sys.argv[1] if len(sys.argv) > 1 else 'https://exbridge.jp/kpricebook').rstrip('/')
env = {}
for l in open(os.environ.get('KPRICEBOOK_ENV_FILE') or os.path.expanduser('~/.kpricebook-ssh.env'), encoding='utf-8'):
    if '=' in l and not l.startswith('#'):
        k, v = l.rstrip('\n').split('=', 1); env[k] = v.strip().strip('"').strip("'")
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'outputs', 'screens'); os.makedirs(OUT, exist_ok=True)
PAGES = [('dashboard', '/admin'), ('makers', '/admin/makers'), ('maker_edit', '/admin/makers/1/edit'), ('price_lists', '/admin/price-lists'),
         ('price_list_view', '/admin/price-lists/1'), ('listings', '/admin/listings'), ('proposals', '/admin/proposals'), ('mcp_logs', '/admin/mcp-logs')]
with sync_playwright() as p:
    b = p.chromium.launch()
    for label, w, h in [('pc', 1400, 900), ('sp', 390, 844)]:
        ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ja-JP'); pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)[:150]))
        pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
        pg.fill('input[type=email]', env['KBIBASE_ADMIN_EMAIL']); pg.fill('input[type=password]', env['KBIBASE_ADMIN_PASS'])
        pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
        for name, path in PAGES if label == 'pc' else PAGES[:1] + PAGES[5:7]:
            errs.clear(); r = pg.goto(BASE + path); pg.wait_for_load_state('networkidle')
            f = f'{OUT}/{label}_{name}.png'; pg.screenshot(path=f, full_page=False)
            body = pg.inner_text('body')[:20000]
            bad = [x for x in ['Server Error', 'Internal Server Error', 'Whoops', 'Exception'] if x in body]
            sw = pg.evaluate('document.documentElement.scrollWidth')
            print(label, name, r.status if r else '-', 'NG' + str(bad) if bad else 'ok', 'js' + str(errs) if errs else '', f'scrollW={sw}' if sw > w + 2 else '')
        ctx.close()
    b.close()
