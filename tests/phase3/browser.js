// Aliran pelayar Fasa 3 dengan Playwright:
// log masuk admin -> daftar peranti kaunter -> PIN -> buka syif -> jual
// (variasi, stepper, diskaun manual, tunai + baki) -> resit -> muat semula
// (stok kekal berkurang) -> sejarah transaksi + pratonton resit.
//
//   node tests/phase3/browser.js   (pelayan di http://127.0.0.1:8080, selepas fresh --demo)
// Fasa 4: KEDAI01 kini mod runcit (troli besar, tiada jubin) — aliran jubin
// diuji pada KEDAI02 Bangi (kedai makan). Mod runcit: tests/phase4/browser.js.
// Menulis tangkapan skrin ke $SHOTS (lalai: /tmp/kp-phase3-shots).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const SHOTS = process.env.SHOTS || '/tmp/kp-phase3-shots';
const db = (sql) => execSync(`mysql -N ${process.env.MYSQL_ARGS || ''} pos_saas -e "${sql.replace(/"/g, '\\"')}"`).toString().trim();
let pass = 0, fail = 0;
const check = (name, actual, expected) => {
  if (String(actual) === String(expected)) { pass++; console.log('  LULUS  ' + name); }
  else { fail++; console.log(`  GAGAL  ${name} (dapat '${actual}', jangka '${expected}')`); }
};

(async () => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const K1 = db("select id from vendors where code='KEDAI02'");
  const HQ = db(`select id from outlets where vendor_id=${K1} and code='BGI'`);
  const T1 = db(`select id from terminals where outlet_id=${HQ} and code='K1'`);
  const DONUT = db(`select id from products where vendor_id=${K1} and name='Donut'`);
  db("update users set failed_attempts=0, locked_until=null; delete from login_attempts;");
  db(`update shifts set status='closed', closed_at=now() where status='open' and outlet_id=${HQ}`);
  db(`update terminals set device_token_hash=null where id=${T1}`);
  db(`update product_outlets set stock=1 where outlet_id=${HQ} and product_id=${DONUT}`);

  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1366, height: 820 } });
  const errors = [];
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  page.on('pageerror', (e) => errors.push(e.message));
  // Fasa 5: print() dipanggil dalam iframe cetak -> kira pada tetingkap atas
  await page.addInitScript(() => { window.print = () => { window.top.__printed = (window.top.__printed || 0) + 1; }; });

  console.log('== Log masuk admin & daftar peranti');
  await page.goto(BASE + '/auth/login.php');
  await page.fill('#email', 'pakmat@selera.test');
  await page.fill('#password', 'demo12345');
  await page.click('#loginForm button[type="submit"]');
  await page.waitForURL(/admin\/index\.php|auth\/outlet\.php/);
  // Daftar peranti melalui API dengan kuki & CSRF pelayar ini (aliran UI diuji Fasa 2)
  await page.goto(BASE + '/auth/outlet.php');
  const reg = await page.evaluate(async ([outlet, term]) => {
    await KP.post('../api/auth/select-outlet.php', { outlet_id: outlet }); // KEDAI02 ada 2 kedai
    const r = await KP.post('../api/devices/register.php', { outlet_id: outlet, terminal_id: term });
    return r.status;
  }, [Number(HQ), Number(T1)]);
  check('daftar peranti kaunter K1 Bangi', reg, 200);

  console.log('== PIN & buka syif');
  await page.goto(BASE + '/cashier/login.php');
  await page.click('label[for^="st"]:has-text("Ali")');
  for (const d of '1111') await page.click(`[data-digit="${d}"]`);
  await page.click('[data-go]');
  await page.waitForURL(/cashier\/shift\.php/);
  await page.fill('#openingFloat', '100.00');
  await page.click('#openForm button[type="submit"]');
  await page.waitForURL(/cashier\/index\.php/);

  console.log('== Skrin jualan');
  await page.waitForSelector('.kp-tile');
  check('18 jubin produk dipapar', await page.locator('.kp-tile').count(), 18);
  check('tiada butang Variasi di bar atas', await page.locator('header :text("Variasi")').count(), 0);
  check('Milkshake (stok 0) dinyahaktif', await page.locator('.kp-tile:has-text("Milkshake")').isDisabled(), true);
  check('cip syif dipapar', await page.locator('.kp-status-live').count(), 1);
  await page.screenshot({ path: SHOTS + '/01-pos-kosong.png' });

  // Tapis kategori
  await page.click('.kp-cat:has-text("Minuman")');
  check('kategori Minuman: 6 jubin', await page.locator('.kp-tile').count(), 6);
  await page.click('.kp-cat:has-text("Semua")');

  // Produk dengan variasi -> modal
  await page.click('.kp-tile:has-text("Nasi Lemak")');
  await page.waitForSelector('#variantModal.show');
  await page.click('#variantGroups label:has-text("Rendang daging")');
  await page.click('#variantGroups label:has-text("Extra pedas")');
  await page.click('#variantPlus');
  check('harga anggaran modal 2 x 9.30', (await page.textContent('#variantAdd')).includes('18.60'), true);
  await page.screenshot({ path: SHOTS + '/02-variasi.png' });
  await page.click('#variantAdd');
  await page.waitForSelector('#variantModal', { state: 'hidden' });
  await page.waitForFunction(() => document.querySelectorAll('.kp-ticket-line').length === 1);

  // Produk tanpa variasi: terus masuk troli, tekan dua kali -> qty 2
  await page.click('.kp-tile:has-text("Air Mineral")');
  await page.waitForFunction(() => document.querySelectorAll('.kp-ticket-line').length === 2);
  await page.click('.kp-tile:has-text("Air Mineral")');
  await page.waitForFunction(() => document.querySelector('#sumSubtotal').textContent === '21.00');
  check('subjumlah dari pelayan 18.60 + 2.40', await page.textContent('#sumSubtotal'), '21.00');
  check('cukai 6% tanpa Air Mineral (dikecualikan) 1.12', await page.textContent('#sumTax'), '1.12');
  // Stepper: kurangkan Air Mineral ke 1
  await page.locator('.kp-ticket-line:has-text("Air Mineral") button[aria-label="Kurang"]').click();
  await page.waitForFunction(() => document.querySelector('#sumSubtotal').textContent === '19.80');
  // Donut stok 1: tekan dua kali -> kali kedua ditolak di pelayar
  await page.click('.kp-tile:has-text("Donut")');
  await page.waitForFunction(() => document.querySelectorAll('.kp-ticket-line').length === 3);
  await page.click('.kp-tile:has-text("Donut")');
  await page.waitForSelector('#posToast.show');
  check('toast stok tidak mencukupi', (await page.textContent('#posToast .toast-body')).includes('Donut'), true);

  // Diskaun manual RM 1.00
  await page.fill('#manualDiscount', '1.00');
  await page.waitForFunction(() => document.querySelector('#sumTotal').textContent === '23.31');
  // 19.80 + 3.20 = 23.00; cukai (18.60 + 3.20) x 6% = 1.31; -1.00 -> 23.31
  check('jumlah selepas diskaun 23.31', await page.textContent('#sumTotal'), '23.31');
  check('butang Bayar papar jumlah', (await page.textContent('#payButton')).includes('23.31'), true);
  await page.screenshot({ path: SHOTS + '/03-troli.png' });

  console.log('== Bayaran tunai');
  await page.click('#payButton');
  await page.waitForSelector('#paymentModal.show');
  check('3 kaedah bayaran', await page.locator('#methodList .kp-method').count(), 3);
  await page.fill('#cashIn', '20.00');
  await page.click('#confirmPay');
  check('tunai kurang ditolak di pelayar', await page.locator('#paymentError:not(.d-none)').count(), 1);
  await page.click('#cashSuggest button:has-text("30")');
  check('baki 30 - 23.31 = 6.69', await page.textContent('#changeAmount'), 'RM 6.69');
  await page.screenshot({ path: SHOTS + '/04-bayar.png' });
  await page.click('#confirmPay');
  await page.waitForSelector('#doneModal.show');
  await page.waitForSelector('#doneReceipt .kp-receipt');
  const receiptNo = await page.textContent('#doneReceiptNo');
  check('nombor resit K1-xxxx', /^K1-\d{4}$/.test(receiptNo), true);
  check('resit papar JUMLAH 23.31', (await page.textContent('#doneReceipt .kp-receipt-total')).includes('23.31'), true);
  check('resit papar baki', await page.textContent('#doneChange'), 'RM 6.69');
  await page.screenshot({ path: SHOTS + '/05-resit.png' });
  await page.click('#printReceipt');
  await page.waitForFunction(() => window.__printed === 1, null, { timeout: 5000 }).catch(() => {});
  check('cetak resit memanggil window.print', await page.evaluate(() => window.__printed), 1);
  check('resit dicetak dari print/receipt.php dalam iframe (Fasa 5)', (await page.getAttribute('#printFrame', 'src') || '').includes('print/receipt.php'), true);
  await page.click('#newSale');
  await page.waitForSelector('#doneModal', { state: 'hidden' });
  check('troli dikosongkan', await page.locator('.kp-ticket-line').count(), 0);

  console.log('== Muat semula: stok kekal berkurang');
  await page.reload();
  await page.waitForSelector('.kp-tile');
  check('Donut (stok 1 dijual) kini Habis', await page.locator('.kp-tile:has-text("Donut")').isDisabled(), true);
  check('stok DB Donut 0', db(`select stock from product_outlets where outlet_id=${HQ} and product_id=${DONUT}`), '0.00');
  const txn = db(`select concat(vendor_id,'/',total,'/',manual_discount) from transactions where outlet_id=${HQ} and receipt_no='${receiptNo}'`);
  check('transaksi DB: vendor KEDAI02, 23.31, diskaun 1.00', txn, `${K1}/23.31/1.00`);

  console.log('== Sejarah transaksi');
  await page.click('header .dropdown-toggle');
  await page.click('header a[href="history.php"]');
  await page.waitForURL(/history\.php/);
  await page.waitForSelector('.kp-txn-row');
  check('sejarah papar resit baharu', (await page.textContent('#historyRows')).includes(receiptNo), true);
  await page.click(`.kp-txn-row:has-text("${receiptNo}")`);
  await page.waitForSelector('#previewBody .kp-receipt');
  check('pratonton resit', await page.textContent('#previewTitle'), receiptNo);
  await page.screenshot({ path: SHOTS + '/06-sejarah.png' });
  await page.click('#reprint');
  await page.waitForFunction(() => window.__printed === 1, null, { timeout: 5000 }).catch(() => {});
  check('cetak semula', await page.evaluate(() => window.__printed), 1);

  console.log('== Elemen dengan atribut style (tiada inline CSS dari kod kita)');
  const styled = await page.evaluate(() => Array.from(document.querySelectorAll('[style]'))
    .filter((n) => n.getAttribute('style').trim() !== '' && !n.closest('.modal') && n.tagName !== 'BODY').map((n) => n.tagName + '.' + n.className + '[' + n.getAttribute('style') + ']'));
  check('tiada atribut style dalam halaman sejarah', styled.join(','), '');

  check('tiada ralat konsol', errors.join(' | '), '');
  await browser.close();
  console.log(`\nJUMLAH: ${pass} lulus, ${fail} gagal`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
