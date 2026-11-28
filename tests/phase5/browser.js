// Aliran pelayar Fasa 5 (resit termal) dengan Playwright:
//  A. KEDAI01 runcit (58mm): imbas -> bayar -> Cetak = print/receipt.php dalam iframe
//     tersembunyi (skrin tidak berpindah) -> cetakan kedua SALINAN -> fokus kembali ->
//     sejarah: cetak semula SALINAN.
//  B. Halaman cetak 58mm & 80mm (KEDAI02 Kajang tindih 80): emulateMedia('print') ->
//     lebar body 219px / 302px, tiada limpahan mendatar, kes terburuk variasi membalut,
//     PDF satu halaman (saiz CSS & saiz kertas pemacu termal), tiada emoji.
//
//   node tests/phase5/browser.js   (pelayan di http://127.0.0.1:8080, selepas fresh --demo)
// Menulis tangkapan skrin & PDF ke $SHOTS (lalai: /tmp/kp-phase5-shots).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const SHOTS = process.env.SHOTS || '/tmp/kp-phase5-shots';
const db = (sql) => execSync(`mysql -N --default-character-set=utf8mb4 ${process.env.MYSQL_ARGS || ''} pos_saas -e "${sql.replace(/"/g, '\\"')}"`).toString().trim();
let pass = 0, fail = 0;
const check = (name, actual, expected) => {
  if (String(actual) === String(expected)) { pass++; console.log('  LULUS  ' + name); }
  else { fail++; console.log(`  GAGAL  ${name} (dapat '${actual}', jangka '${expected}')`); }
};
const WORST = 'Rendang daging, Extra pedas, Telur mata, Sambal extra'; // kes terburuk PROGRES.md
const pdfPages = (buf) => (buf.toString('latin1').match(/\/Type\s*\/Page[^s]/g) || []).length;
const pdfWidthPt = (buf) => { const m = buf.toString('latin1').match(/MediaBox\s*\[\s*0\s+0\s+([\d.]+)/); return m ? Number(m[1]) : 0; };

// Log masuk admin -> daftar peranti -> PIN -> buka syif (aliran UI diuji Fasa 2)
async function cashierSession(page, { email, outlet, terminal, staff, pin, select }) {
  await page.goto(BASE + '/auth/login.php');
  await page.fill('#email', email);
  await page.fill('#password', 'demo12345');
  await page.click('#loginForm button[type="submit"]');
  await page.waitForURL(/admin\/index\.php|auth\/outlet\.php/);
  await page.goto(BASE + '/auth/outlet.php');
  const reg = await page.evaluate(async ([o, t, sel]) => {
    if (sel) await KP.post('../api/auth/select-outlet.php', { outlet_id: o });
    return (await KP.post('../api/devices/register.php', { outlet_id: o, terminal_id: t })).status;
  }, [Number(outlet), Number(terminal), select]);
  await page.goto(BASE + '/cashier/login.php');
  await page.click(`label[for^="st"]:has-text("${staff}")`);
  for (const d of pin) await page.click(`[data-digit="${d}"]`);
  await page.click('[data-go]');
  await page.waitForURL(/cashier\/shift\.php/);
  await page.fill('#openingFloat', '100.00');
  await page.click('#openForm button[type="submit"]');
  await page.waitForURL(/cashier\/index\.php/);
  return reg;
}

// Ukur halaman cetak dalam media cetak: lebar body, limpahan, balutan
async function measure(page) {
  await page.emulateMedia({ media: 'print' });
  return page.evaluate(() => {
    const body = document.body.getBoundingClientRect();
    const overflow = Array.from(document.body.querySelectorAll('*')).filter((n) => {
      const r = n.getBoundingClientRect();
      return r.right > body.right + 0.5 || r.left < body.left - 0.5 || n.scrollWidth > n.clientWidth + 1;
    }).map((n) => n.className + ':' + n.textContent.slice(0, 30));
    const sub = Array.from(document.querySelectorAll('.r-sub')).find((n) => n.textContent.length >= 48);
    const lh = sub ? parseFloat(getComputedStyle(sub).lineHeight) : 0;
    return {
      width: Math.round(body.width), overflow, docScroll: document.documentElement.scrollWidth,
      subLines: sub ? Math.round(sub.getBoundingClientRect().height / lh) : 0,
      subText: sub ? sub.textContent : '', sheets: document.styleSheets.length,
      emoji: /[\u{1F000}-\u{1FFFF}]/u.test(document.documentElement.outerHTML),
    };
  });
}

(async () => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const K1 = db("select id from vendors where code='KEDAI01'"), K2 = db("select id from vendors where code='KEDAI02'");
  const HQ = db(`select id from outlets where vendor_id=${K1}`);
  const KJG = db(`select id from outlets where vendor_id=${K2} and code='KJG'`);
  const T1 = db(`select id from terminals where outlet_id=${HQ} and code='K1'`);
  const TK = db(`select id from terminals where outlet_id=${KJG} and code='K1'`);
  const bc = (name) => db(`select barcode from products where vendor_id=${K1} and name='${name}'`);
  db('update users set failed_attempts=0, locked_until=null; delete from login_attempts;');
  db(`update shifts set status='closed', closed_at=now() where status='open' and outlet_id in (${HQ}, ${KJG})`);
  db(`update terminals set device_token_hash=null where id in (${T1}, ${TK})`);

  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 820 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  page.on('pageerror', (e) => errors.push(e.message));
  // Dialog cetak tidak boleh dibuka dalam headless: kira panggilan pada tetingkap atas
  // (skrip ini juga berjalan dalam iframe cetak).
  await ctx.addInitScript(() => {
    window.print = () => {
      const top = window.top;
      top.__printed = (top.__printed || 0) + 1;
      top.__printedFrom = (top.__printedFrom || []).concat(window === top ? 'top' : location.pathname);
    };
  });
  const printed = () => page.evaluate(() => window.__printed || 0);
  const frameBody = (attr) => page.frame({ url: /print\/receipt\.php/ }).evaluate((a) => document.body.getAttribute(a), attr);
  const focused = async (want) => {
    await page.waitForFunction((id) => document.activeElement && document.activeElement.id === id, want, { timeout: 2000 }).catch(() => {});
    return page.evaluate(() => document.activeElement && document.activeElement.id);
  };

  console.log('== A. KEDAI01 runcit: cetak melalui iframe tersembunyi');
  check('daftar peranti KEDAI01 K1', await cashierSession(page, { email: 'ahmad@majujaya.test', outlet: HQ, terminal: T1, staff: 'Ali', pin: '1111' }), 200);
  await page.waitForSelector('#scanInput');
  check('tiada #printArea lama', await page.locator('#printArea').count(), 0);
  for (const code of [bc('Air Mineral'), bc('Biskut')]) {
    await page.keyboard.type(code, { delay: 5 });
    await page.keyboard.press('Enter');
  }
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 2);
  await page.click('#payButton');
  await page.waitForSelector('#paymentModal.show');
  await page.click('#confirmPay');
  await page.waitForSelector('#doneModal.show');
  await page.waitForSelector('#doneReceipt .kp-receipt');
  const receiptNo = await page.textContent('#doneReceiptNo');
  const TX = db(`select id from transactions where outlet_id=${HQ} and receipt_no='${receiptNo}'`);
  check('pratonton skrin: No. Resit + Kaunter', (await page.textContent('#doneReceipt')).includes('No. Resit') && (await page.textContent('#doneReceipt')).includes('Kaunter 1'), true);
  check('pratonton tidak dikira cetakan', db(`select print_count from transactions where id=${TX}`), 0);
  const url = page.url();

  await page.click('#printReceipt');
  await page.waitForFunction(() => window.__printed === 1, null, { timeout: 5000 }).catch(() => {});
  check('Cetak -> print() dipanggil sekali', await printed(), 1);
  check('print() dipanggil dalam iframe, bukan skrin POS', (await page.evaluate(() => window.__printedFrom.join(','))), '/print/receipt.php');
  check('skrin POS tidak berpindah', page.url(), url);
  check('iframe #printFrame tersembunyi (visually-hidden)', await page.getAttribute('#printFrame', 'class'), 'visually-hidden border-0');
  check('iframe memuat print/receipt.php?id=resit ini', (await page.getAttribute('#printFrame', 'src')).includes('../print/receipt.php?id=' + TX + '&'), true);
  check('cetakan pertama: asal (data-copy 0)', await frameBody('data-copy'), '0');
  check('iframe 58mm', await frameBody('data-paper'), '58');
  check('modal masih terbuka selepas cetak', await page.locator('#doneModal.show').count(), 1);

  await page.click('#printReceipt');
  await page.waitForFunction(() => window.__printed === 2, null, { timeout: 5000 }).catch(() => {});
  check('Cetak kali kedua -> print() ke-2', await printed(), 2);
  check('cetakan kedua: SALINAN', await frameBody('data-copy'), '1');
  check('kotak SALINAN dalam iframe', await page.frame({ url: /print\/receipt\.php/ }).locator('.r-mark').count(), 2);
  check('satu iframe sahaja dikongsi', await page.locator('iframe').count(), 1);
  check('DB print_count 2', db(`select print_count from transactions where id=${TX}`), 2);
  await page.screenshot({ path: SHOTS + '/01-selesai-cetak.png' });

  await page.click('#newSale');
  await page.waitForSelector('#doneModal', { state: 'hidden' });
  check('fokus kembali ke medan imbas selepas cetak', await focused('scanInput'), 'scanInput');
  const styled = await page.evaluate(() => Array.from(document.querySelectorAll('[style]'))
    .filter((n) => n.getAttribute('style').trim() !== '' && !n.closest('.modal') && n.tagName !== 'BODY').map((n) => n.tagName + '.' + n.className));
  check('tiada atribut style (termasuk iframe cetak)', styled.join(','), '');

  console.log('== A2. Sejarah: cetak semula = SALINAN');
  await page.goto(BASE + '/cashier/history.php');
  await page.waitForSelector(`.kp-txn-row:has-text("${receiptNo}")`);
  await page.click(`.kp-txn-row:has-text("${receiptNo}")`);
  await page.waitForSelector('#previewBody .kp-receipt');
  await page.click('#reprint');
  await page.waitForFunction(() => window.__printed === 1, null, { timeout: 5000 }).catch(() => {});
  check('cetak semula dari sejarah -> print() dalam iframe', await page.evaluate(() => (window.__printedFrom || []).join(',')), '/print/receipt.php');
  check('cetak semula = SALINAN', await frameBody('data-copy'), '1');
  check('nota dicetak semula oleh Ali, Kaunter 1', (await page.frame({ url: /print\/receipt\.php/ }).textContent('.r-note')).includes('oleh Ali, Kaunter 1'), true);
  check('activity_logs cetak semula: 2', db(`select count(*) from activity_logs where vendor_id=${K1} and action='receipt.reprint' and entity_id=${TX}`), 2);

  console.log('== B1. Halaman cetak 58mm (KEDAI01) — kes terburuk + emoji');
  db(`update transaction_items set variant_label='${WORST}', product_name='🛒 Air Mineral' where transaction_id=${TX} order by id limit 1`);
  const p58 = await ctx.newPage();
  await p58.setViewportSize({ width: 800, height: 900 });
  await p58.goto(`${BASE}/print/receipt.php?id=${TX}`);
  await p58.screenshot({ path: SHOTS + '/02-cetak-58-skrin.png', fullPage: true });
  const m58 = await measure(p58);
  check('58mm: lebar body 219px dalam media cetak', m58.width, 219);
  check('58mm: satu lembaran gaya sahaja', m58.sheets, 1);
  check('58mm: tiada limpahan mendatar', m58.overflow.join(' | '), '');
  check('58mm: variasi 53 aksara dicetak penuh', m58.subText, WORST);
  check('58mm: variasi membalut ≥ 2 baris (bukan terpotong)', m58.subLines >= 2, true);
  check('58mm: tiada emoji dalam HTML', m58.emoji, false);
  check('58mm: emoji dibuang tanpa ruang depan', await p58.locator('.r-row span:text-is("Air Mineral x1")').count(), 1);
  let pdf = await p58.pdf({ preferCSSPageSize: true, printBackground: false });
  fs.writeFileSync(SHOTS + '/58-css.pdf', pdf);
  check('58mm: PDF (saiz @page) 1 halaman', pdfPages(pdf), 1);
  pdf = await p58.pdf({ width: '58mm', height: '297mm', margin: { top: 0, right: 0, bottom: 0, left: 0 } });
  fs.writeFileSync(SHOTS + '/58-roll.pdf', pdf);
  check('58mm: PDF kertas pemacu 58mm, 1 halaman', pdfPages(pdf), 1);
  check('58mm: lebar halaman PDF ≈ 164.4pt (58mm, ±1.5pt pembundaran px)', Math.abs(pdfWidthPt(pdf) - 164.4) <= 1.5, true);
  await p58.emulateMedia({ media: 'print', viewport: null });
  await p58.setViewportSize({ width: 219, height: 900 });
  check('58mm: tiada skrol mendatar pada viewport 219px', await p58.evaluate(() => document.documentElement.scrollWidth <= 220), true);

  console.log('== B2. Halaman cetak 80mm (KEDAI02 Kajang tindih paper_width 80)');
  const ctx2 = await browser.newContext({ viewport: { width: 1366, height: 820 } });
  await ctx2.addInitScript(() => { window.print = () => {}; });
  const k = await ctx2.newPage();
  k.on('pageerror', (e) => errors.push(e.message));
  check('daftar peranti KEDAI02 Kajang K1', await cashierSession(k, { email: 'pakmat@selera.test', outlet: KJG, terminal: TK, staff: 'Hafiz', pin: '1111', select: true }), 200);
  await k.waitForSelector('.kp-tile');
  const NL2 = db(`select id from products where vendor_id=${K2} and name='Nasi Lemak'`);
  const opt = (g, o) => Number(db(`select o.id from variation_options o join variation_groups g on g.id=o.group_id where g.product_id=${NL2} and g.code='${g}' and o.code='${o}'`));
  const sale = await k.evaluate(async ([item, method]) => (await KP.post('../api/cashier/checkout.php', { items: [item], payment_method_id: method, cash_received: '50.00' })).data,
    [{ product_id: Number(NL2), qty: 2, option_ids: [opt('lauk', 'rendang'), opt('pedas', 'extra'), opt('tambah_nl', 'telur'), opt('tambah_nl', 'sambal')] }, Number(db(`select id from payment_methods where vendor_id=${K2} and code='cash'`))]);
  check('jualan Kajang berjaya', /^K1-\d{4}$/.test(sale.receipt_no), true);
  db(`update transactions set order_type='dine_in', table_label='Meja 5' where id=${sale.id}`);
  const p80 = await ctx2.newPage();
  await p80.setViewportSize({ width: 800, height: 900 });
  const resp = await p80.goto(`${BASE}/print/receipt.php?id=${sale.id}`);
  check('80mm: 200', resp.status(), 200);
  await p80.screenshot({ path: SHOTS + '/03-cetak-80-skrin.png', fullPage: true });
  const m80 = await measure(p80);
  check('80mm: lebar body 302px dalam media cetak', m80.width, 302);
  check('80mm: tiada limpahan mendatar', m80.overflow.join(' | '), '');
  check('80mm: Jenis Dine-in - Meja 5', (await p80.textContent('body')).includes('Dine-in - Meja 5'), true);
  check('80mm: variasi kes terburuk penuh', m80.subText.includes('Telur mata') && m80.subText.includes('Sambal extra') && m80.subText.includes('Rendang daging'), true);
  check('80mm: variasi membalut, bukan terpotong', m80.subLines >= 2, true);
  pdf = await p80.pdf({ preferCSSPageSize: true });
  fs.writeFileSync(SHOTS + '/80-css.pdf', pdf);
  check('80mm: PDF (saiz @page) 1 halaman', pdfPages(pdf), 1);
  pdf = await p80.pdf({ width: '80mm', height: '297mm', margin: { top: 0, right: 0, bottom: 0, left: 0 } });
  fs.writeFileSync(SHOTS + '/80-roll.pdf', pdf);
  check('80mm: PDF kertas pemacu 80mm, 1 halaman', pdfPages(pdf), 1);
  check('80mm: lebar halaman PDF ≈ 226.8pt (80mm, ±1.5pt pembundaran px)', Math.abs(pdfWidthPt(pdf) - 226.8) <= 1.5, true);

  console.log('== B3. Kebocoran melalui pelayar: KEDAI02 buka URL resit KEDAI01');
  const leak = await ctx2.newPage();
  const r = await leak.goto(`${BASE}/print/receipt.php?id=${TX}`);
  check('KEDAI02 -> resit KEDAI01: 404', r.status(), 404);
  check('tiada data KEDAI01', /Maju Jaya|Air Mineral|K1-/.test(await leak.textContent('body')), false);
  const viaFrame = await k.evaluate((id) => KPPrint.receipt(id), Number(TX));
  check('print.js: halaman ralat tidak dicetak (pulang false)', viaFrame, false);

  check('tiada ralat konsol', errors.join(' | '), '');
  await browser.close();
  console.log(`\nJUMLAH: ${pass} lulus, ${fail} gagal`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
