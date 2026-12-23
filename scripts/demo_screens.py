#!/usr/bin/env python3
"""公開デモ（proto.exbridge.jp/kpricebook/）を確かめて、説明ページ用の画面を撮る（2026-12-01）。
使い捨てのブラウザ（Playwright の Chromium・共有の chrome-profile は使わない）で開く。ログインは aixec/.env の KPRICEBOOK_DEMO_EMAIL / PASSWORD。
  /usr/bin/python3 scripts/demo_screens.py [--check]   → outputs/demo_screens/*.png と、画面ごとのエラーの有無
  点検（（架空）くらげ工機の「点検する」）を画面から押し、値付けの案に行が出ることも確かめる。
  --check を付けないときは、説明ページ用の画像を demo/img/（dashboard・makers・proposals）に写す。
"""
import os
import shutil
import sys

from playwright.sync_api import sync_playwright

BASE = 'https://proto.exbridge.jp/kpricebook'
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
env = {}
for l in open(os.environ.get('KPRICEBOOK_ENV_FILE') or os.path.expanduser('~/.kpricebook-ssh.env'), encoding='utf-8'):
    if '=' in l and not l.startswith('#'):
        k, v = l.rstrip('\n').split('=', 1); env[k] = v.strip().strip('"').strip("'")
OUT = os.path.join(ROOT, 'outputs', 'demo_screens'); os.makedirs(OUT, exist_ok=True)
PAGES = [('dashboard', '/admin'), ('makers', '/admin/makers'), ('maker_edit', '/admin/makers/1/edit'), ('price_lists', '/admin/price-lists'),
         ('listings', '/admin/listings'), ('proposals', '/admin/proposals'), ('mcp_logs', '/admin/mcp-logs')]
BAD = ['Server Error', 'Internal Server Error', 'Whoops', 'Exception', 'Fatal error']
fails = 0
with sync_playwright() as p:
    b = p.chromium.launch()
    # 説明ページ
    ctx = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP'); pg = ctx.new_page()
    r = pg.goto(BASE + '/'); pg.wait_for_load_state('networkidle')
    pg.screenshot(path=f'{OUT}/landing.png', full_page=True)
    print('landing', r.status, 'デモを触る' in pg.inner_text('body'))
    ctx.close()
    for label, w, h in [('pc', 1400, 900), ('sp', 390, 844)]:
        ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ja-JP'); pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)[:150]))
        pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
        if label == 'pc':
            pg.screenshot(path=f'{OUT}/pc_login.png')
        pg.fill('input[type=email]', env['KPRICEBOOK_DEMO_EMAIL']); pg.fill('input[type=password]', env['KPRICEBOOK_DEMO_PASSWORD'])
        pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
        if label == 'pc':
            # 点検を画面から押す（（架空）くらげ工機の行）
            pg.goto(BASE + '/admin/makers'); pg.wait_for_load_state('networkidle')
            row = pg.locator('tr', has_text='くらげ工機').first
            row.get_by_text('点検する').click()
            pg.wait_for_timeout(1200)
            pg.locator('.fi-modal-window button[type=submit], .fi-modal-window .fi-btn:has-text("送信"), .fi-modal-window .fi-btn:has-text("点検する")').last.click()
            pg.wait_for_timeout(3000)
            note = pg.locator('.fi-no-notification').first.inner_text() if pg.locator('.fi-no-notification').count() else ''
            print('check', 'ok' if '点検しました' in note else 'NG', note.replace('\n', ' ')[:200])
            if '点検しました' not in note:
                fails += 1
        for name, path in PAGES if label == 'pc' else [PAGES[0], PAGES[4], PAGES[5]]:
            if name == 'maker_edit':   # --fresh で番号が変わるので、一覧の「編集」のリンクから開く
                pg.goto(BASE + '/admin/makers'); pg.wait_for_load_state('networkidle')
                path = pg.locator('a[href*="/admin/makers/"][href$="/edit"]').first.get_attribute('href').split('/kpricebook', 1)[1]
            errs.clear(); r = pg.goto(BASE + path); pg.wait_for_load_state('networkidle')
            f = f'{OUT}/{label}_{name}.png'; pg.screenshot(path=f, full_page=False)
            body = pg.inner_text('body')[:30000]
            bad = [x for x in BAD if x in body]
            sw = pg.evaluate('document.documentElement.scrollWidth')
            rows = pg.locator('table tbody tr').count()
            print(label, name, r.status if r else '-', 'NG' + str(bad) if bad else 'ok', f'rows={rows}', 'js' + str(errs) if errs else '', f'scrollW={sw}' if sw > w + 2 else '')
            if bad or errs or not r or r.status != 200:
                fails += 1
        ctx.close()
    b.close()
if '--check' not in sys.argv:
    os.makedirs(os.path.join(ROOT, 'demo', 'img'), exist_ok=True)
    for n in ['dashboard', 'makers', 'proposals']:
        shutil.copy(f'{OUT}/pc_{n}.png', os.path.join(ROOT, 'demo', 'img', f'{n}.png'))
print('fails', fails)
sys.exit(1 if fails else 0)
