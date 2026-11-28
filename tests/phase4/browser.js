// Aliran pelayar Fasa 4 (mod runcit, KEDAI01 HQ) dengan Playwright:
// PIN -> buka syif -> imbas (digit + Enter seperti pengimbas USB) -> imbas sama
// (kuantiti baris sama) -> barcode tiada (toast, fokus kekal) -> produk bervariasi
// (modal) -> carian nama / SKU (anak panah + Enter) -> stepper / buang baris ->
// F2 -> bayar -> fokus kembali -> muat semula (stok kekal berkurang).
//
//   node tests/phase4/browser.js   (pelayan di http://127.0.0.1:8080, selepas fresh --demo)
// Menulis tangkapan skrin ke $SHOTS (lalai: /tmp/kp-phase4-shots).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const SHOTS = process.env.SHOTS || '/tmp/kp-phase4-shots';
const db = (sql) => execSync(`mysql -N ${process.env.MYSQL_ARGS || ''} pos_saas -e "${sql.replace(/"/g, '\\"')}"`).toString().trim();
let pass = 0, fail = 0;
const check = (name, actual, expected) => {
  if (String(actual) === String(expected)) { pass++; console.log('  LULUS  ' + name); }
  else { fail++; console.log(`  GAGAL  ${name} (dapat '${actual}', jangka '${expected}')`); }
};

(async () => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const K1 = db("select id from vendors where code='KEDAI01'");
  const HQ = db(`select id from outlets where vendor_id=${K1}`);
  const T1 = db(`select id from terminals where outlet_id=${HQ} and code='K1'`);
  const pid = (name) => db(`select id from products where vendor_id=${K1} and name='${name}'`);
  const bc = (name) => db(`select barcode from products where vendor_id=${K1} and name='${name}'`);
  const AM = pid('Air Mineral');
  const B_AM = bc('Air Mineral'), B_NL = bc('Nasi Lemak'), B_BS = bc('Biskut');
  db("update users set failed_attempts=0, locked_until=null; delete from login_attempts;");
  db(`update shifts set status='closed', closed_at=now() where status='open' and outlet_id=${HQ}`);
  db(`update terminals set device_token_hash=null where id=${T1}`);
  const stockAm = Number(db(`select stock from product_outlets where outlet_id=${HQ} and product_id=${AM}`));

  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1366, height: 820 } });
  const errors = [];
  page.on('console', (m) => { if (m.type() === 'error' && !/404 \(Not Found\)/.test(m.text())) errors.push(m.text()); });
  page.on('pageerror', (e) => errors.push(e.message));
  // Fasa 5: print() dipanggil dalam iframe cetak -> kira pada tetingkap atas
  await page.addInitScript(() => { window.print = () => { window.top.__printed = (window.top.__printed || 0) + 1; }; });
  // Fokus dipulangkan secara tak segerak (setTimeout / shown.bs.modal): tunggu sehingga 2s
  const focused = async (want) => {
    if (want) await page.waitForFunction((id) => document.activeElement && document.activeElement.id === id, want, { timeout: 2000 }).catch(() => {});
    return page.evaluate(() => document.activeElement && document.activeElement.id);
  };
  const rows = () => page.locator('#cartBody tr[data-line]').count();
  // Pengimbas USB: menaip laju (5ms seaksara) kemudian Enter
  const scan = async (code) => { await page.keyboard.type(code, { delay: 5 }); await page.keyboard.press('Enter'); };
  const qtyOf = (text) => page.locator(`#cartBody tr[data-line]:has-text("${text}") .kp-stepper span`).first().textContent();

  console.log('== Log masuk, peranti, PIN, syif');
  await page.goto(BASE + '/auth/login.php');
  await page.fill('#email', 'ahmad@majujaya.test');
  await page.fill('#password', 'demo12345');
  await page.click('#loginForm button[type="submit"]');
  await page.waitForURL(/admin\/index\.php|auth\/outlet\.php/);
  await page.goto(BASE + '/auth/outlet.php');
  const reg = await page.evaluate(async ([outlet, term]) => (await KP.post('../api/devices/register.php', { outlet_id: outlet, terminal_id: term })).status, [Number(HQ), Number(T1)]);
  check('daftar peranti kaunter K1', reg, 200);
  await page.goto(BASE + '/cashier/login.php');
  await page.click('label[for^="st"]:has-text("Ali")');
  for (const d of '1111') await page.click(`[data-digit="${d}"]`);
  await page.click('[data-go]');
  await page.waitForURL(/cashier\/shift\.php/);
  await page.fill('#openingFloat', '100.00');
  await page.click('#openForm button[type="submit"]');
  await page.waitForURL(/cashier\/index\.php/);

  console.log('== Skrin runcit');
  await page.waitForSelector('#scanInput');
  check('mod runcit: tiada jubin produk', await page.locator('.kp-tile').count(), 0);
  check('tiada segmen kategori', await page.locator('#categoryNav').count(), 0);
  check('medan imbas berfokus semasa dibuka', await focused('scanInput'), 'scanInput');
  await page.screenshot({ path: SHOTS + '/01-runcit-kosong.png' });

  console.log('== Imbas barcode (digit + Enter, tanpa driver)');
  await scan(B_AM);
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 1);
  check('Air Mineral masuk troli', (await page.textContent('#cartBody')).includes('Air Mineral'), true);
  check('medan dikosongkan', await page.inputValue('#scanInput'), '');
  check('fokus kekal di medan imbas', await focused('scanInput'), 'scanInput');
  check('panel imbasan terakhir', await page.textContent('#lastName'), 'Air Mineral');
  check('baris ditanda baru diimbas', await page.locator('#cartBody tr.kp-row-new').count(), 1);

  console.log('== Imbas barang sama dua kali -> kuantiti baris sama');
  await scan(B_AM);
  await page.waitForFunction(() => document.querySelector('#sumSubtotal').textContent === '2.40');
  check('masih 1 baris', await rows(), 1);
  check('kuantiti jadi 2', await qtyOf('Air Mineral'), '2');
  // Dua imbasan laju berturut-turut (sebelum jawapan pertama pulang)
  await scan(B_BS); await scan(B_BS);
  await page.waitForFunction(() => document.querySelector('#sumSubtotal').textContent === '7.40');
  check('dua imbasan laju Biskut -> 1 baris kuantiti 2', `${await rows()}/${await qtyOf('Biskut')}`, '2/2');
  check('ringkasan: 2 item, 4 unit', await page.textContent('#cartSummary'), '2 item, 4 unit');

  console.log('== Barcode tidak dijumpai');
  await scan('9551234000999');
  await page.waitForSelector('#scanToast.show');
  check('toast ralat papar barcode', await page.textContent('#scanToastCode'), '9551234000999');
  check('fokus kekal selepas toast', await focused('scanInput'), 'scanInput');
  check('medan dikosongkan', await page.inputValue('#scanInput'), '');
  check('troli tidak berubah', await rows(), 2);
  await page.screenshot({ path: SHOTS + '/02-tidak-dijumpai.png' });

  console.log('== Produk bervariasi diimbas -> modal, tidak terus masuk troli');
  await scan(B_NL);
  await page.waitForSelector('#variantModal.show');
  check('modal variasi dibuka', await page.textContent('#variantTitle'), 'Nasi Lemak');
  check('barcode diimbas dipapar dalam modal', (await page.textContent('#variantScanned')).includes(B_NL), true);
  check('belum masuk troli', await rows(), 2);
  await page.click('#variantGroups label:has-text("Ayam goreng")');
  await page.screenshot({ path: SHOTS + '/03-variasi-diimbas.png' });
  await page.click('#variantAdd');
  await page.waitForSelector('#variantModal', { state: 'hidden' });
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 3);
  check('fokus kembali selepas modal ditutup', await focused('scanInput'), 'scanInput');
  check('label variasi dalam troli', (await page.textContent('#cartBody tr.kp-row-new')).includes('Ayam goreng'), true);
  // Imbas lagi, pilihan sama -> baris sama; pilihan berbeza -> baris baharu (makeLineId)
  await scan(B_NL);
  await page.waitForSelector('#variantModal.show');
  await page.click('#variantGroups label:has-text("Ayam goreng")');
  await page.click('#variantAdd');
  await page.waitForSelector('#variantModal', { state: 'hidden' });
  await page.waitForFunction(() => Array.from(document.querySelectorAll('#cartBody tr[data-line]')).some((r) => r.textContent.includes('Nasi Lemak') && r.querySelector('.kp-stepper span').textContent === '2'));
  check('Nasi Lemak pilihan sama -> 1 baris, kuantiti 2', `${await rows()}/${await qtyOf('Nasi Lemak')}`, '3/2');
  await scan(B_NL);
  await page.waitForSelector('#variantModal.show');
  await page.click('#variantAdd'); // pilihan lalai (Biasa) berbeza
  await page.waitForSelector('#variantModal', { state: 'hidden' });
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 4);
  check('Nasi Lemak pilihan berbeza -> baris baharu', await rows(), 4);
  // Esc menutup modal tanpa menambah, fokus kembali
  await scan(B_NL);
  await page.waitForSelector('#variantModal.show');
  await page.waitForFunction(() => document.getElementById('variantModal').contains(document.activeElement)); // shown.bs.modal
  await page.keyboard.press('Escape');
  await page.waitForSelector('#variantModal', { state: 'hidden' });
  check('modal dibatal -> fokus kembali, troli sama', `${await focused('scanInput')}/${await rows()}`, 'scanInput/4');

  console.log('== Carian pantas ikut nama');
  await page.keyboard.type('kopi');
  await page.waitForSelector('#searchResults.show .dropdown-item');
  check('hasil carian: Kopi O', await page.textContent('#searchList .dropdown-item.active .fw-semibold'), 'Kopi O');
  check('teks sepadan ditanda <mark>', (await page.textContent('#searchList mark')).toLowerCase(), 'kopi');
  await page.screenshot({ path: SHOTS + '/04-carian-nama.png' });
  await page.keyboard.press('Enter');
  await page.waitForSelector('#variantModal.show');
  check('Kopi O (bervariasi) dari carian -> modal', await page.textContent('#variantTitle'), 'Kopi O');
  check('tiada barcode diimbas untuk pilihan carian', await page.locator('#variantScanned.d-none').count(), 1);
  await page.click('#variantAdd');
  await page.waitForSelector('#variantModal', { state: 'hidden' });
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 5);

  console.log('== Anak panah + Enter, stok habis dilangkau');
  await page.keyboard.type('Air');
  await page.waitForFunction(() => document.querySelectorAll('#searchList .dropdown-item').length === 2);
  check('2 hasil "Air": Air Mineral, Air Sirap', await page.locator('#searchList .dropdown-item .fw-semibold').allTextContents().then((a) => a.join(',')), 'Air Mineral,Air Sirap');
  await page.keyboard.press('ArrowDown');
  check('anak panah ke Air Sirap', await page.textContent('#searchList .dropdown-item.active .fw-semibold'), 'Air Sirap');
  await page.keyboard.press('Enter');
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 6);
  check('Air Sirap ditambah', await page.textContent('#lastName'), 'Air Sirap');
  await page.keyboard.type('milk');
  await page.waitForSelector('#searchList .dropdown-item');
  check('Milkshake stok 0: dinyahaktif', await page.locator('#searchList .dropdown-item').first().isDisabled(), true);
  check('tanda Habis', await page.textContent('#searchList .kp-tag-void'), 'Habis');
  await page.keyboard.press('Enter');
  check('Enter pada stok habis -> tiada tambah', await rows(), 6);
  await page.keyboard.press('Escape');
  check('Esc menutup senarai & mengosongkan', `${await page.locator('#searchResults.show').count()}/${await page.inputValue('#scanInput')}`, '0/');

  console.log('== Carian SKU + Enter terus');
  await page.keyboard.type('SKU-016');
  await page.keyboard.press('Enter');
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 7);
  check('SKU-016 (Kek Coklat) ditambah', await page.textContent('#lastName'), 'Kek Coklat');
  check('fokus kekal', await focused('scanInput'), 'scanInput');

  console.log('== Stepper, buang baris, klik kosong, F2 -> fokus kembali');
  await page.locator('#cartBody tr[data-line]:has-text("Air Mineral") button[aria-label="Tambah"]').click();
  await page.waitForFunction(() => document.querySelector('#cartBody tr[data-line]').querySelector('.kp-stepper span').textContent === '3');
  check('stepper + -> Air Mineral 3', await qtyOf('Air Mineral'), '3');
  check('fokus kembali selepas stepper', await focused('scanInput'), 'scanInput');
  await page.locator('#cartBody tr[data-line]:has-text("Kek Coklat") button[aria-label="Buang baris"]').click();
  await page.waitForFunction(() => document.querySelectorAll('#cartBody tr[data-line]').length === 6);
  check('baris dibuang', (await page.textContent('#cartBody')).includes('Kek Coklat'), false);
  check('fokus kembali selepas buang', await focused('scanInput'), 'scanInput');
  await page.click('#lastScan');
  check('klik kawasan kosong -> fokus kembali', await focused('scanInput'), 'scanInput');
  await page.click('#manualDiscount');
  check('diskaun manual boleh difokus', await focused('manualDiscount'), 'manualDiscount');
  await page.keyboard.press('F2');
  check('F2 -> medan imbas', await focused('scanInput'), 'scanInput');
  await page.screenshot({ path: SHOTS + '/05-troli-runcit.png' });

  console.log('== Bayar -> fokus kembali ke medan imbas');
  const total = await page.textContent('#sumTotal');
  await page.click('#payButton');
  await page.waitForSelector('#paymentModal.show');
  check('medan imbas tidak mencuri fokus modal bayaran', await focused('cashIn'), 'cashIn');
  await page.click('#confirmPay');
  await page.waitForSelector('#doneModal.show');
  await page.waitForSelector('#doneReceipt .kp-receipt');
  check('resit papar jumlah', (await page.textContent('#doneReceipt .kp-receipt-total')).includes(total), true);
  const receiptNo = await page.textContent('#doneReceiptNo');
  await page.click('#newSale');
  await page.waitForSelector('#doneModal', { state: 'hidden' });
  check('troli dikosongkan', await rows(), 0);
  check('panel imbasan terakhir dikosongkan', await page.locator('#lastScan.d-none').count(), 1);
  check('fokus kembali selepas jualan', await focused('scanInput'), 'scanInput');

  console.log('== Muat semula: stok kekal berkurang');
  await page.reload();
  await page.waitForSelector('#scanInput');
  check('stok DB Air Mineral berkurang 3', Number(db(`select stock from product_outlets where outlet_id=${HQ} and product_id=${AM}`)), stockAm - 3);
  check('transaksi vendor KEDAI01', db(`select vendor_id from transactions where outlet_id=${HQ} and receipt_no='${receiptNo}'`), K1);
  await page.keyboard.type('mineral');
  await page.waitForSelector('#searchList .dropdown-item');
  check('carian papar stok baharu', (await page.textContent('#searchList .dropdown-item')).includes('Stok ' + (stockAm - 3)), true);
  await page.keyboard.press('Escape');

  console.log('== Tiada inline CSS, tiada ralat konsol');
  const styled = await page.evaluate(() => Array.from(document.querySelectorAll('[style]'))
    .filter((n) => n.getAttribute('style').trim() !== '' && !n.closest('.modal') && n.tagName !== 'BODY').map((n) => n.tagName + '.' + n.className + '[' + n.getAttribute('style') + ']'));
  check('tiada atribut style dalam skrin runcit', styled.join(','), '');
  check('tiada ralat konsol', errors.join(' | '), '');
  await browser.close();
  console.log(`\nJUMLAH: ${pass} lulus, ${fail} gagal`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
