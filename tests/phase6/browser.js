// Aliran pelayar Fasa 6 (admin kedai: katalog) dengan Playwright:
//  A. KEDAI01: dashboard (stok rendah ikut min_stock) -> senarai produk + tapisan
//  B. Tambah produk: barcode berulang -> mesej pada medan, betulkan -> simpan + gambar
//  C. Kategori: tambah, togol, susun (butang papan kekunci)
//  D. Pilihan & variasi: kumpulan baharu, beza negatif, kod dikunci selepas simpan
//  E. Import CSV: pratonton (tiada apa disimpan) -> Import -> Siap
//  F. KEDAI02: muat naik gambar Burger, buang ikon Donut -> skrin juruwang Bangi:
//     jubin gambar, emoji, gambar lalai (rantai PELAN.md 11)
//  G. KEDAI02 buka produk KEDAI01 melalui URL -> "Produk tidak dijumpai" (404)
// Setiap halaman: tiada atribut style, tiada ralat konsol.
//
//   node tests/phase6/browser.js   (pelayan di http://127.0.0.1:8080, selepas fresh --demo)
// Tangkapan skrin ke $SHOTS (lalai: /tmp/kp-phase6-shots).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const SHOTS = process.env.SHOTS || '/tmp/kp-phase6-shots';
const db = (sql) => execSync(`mysql -N --default-character-set=utf8mb4 ${process.env.MYSQL_ARGS || ''} pos_saas -e "${sql.replace(/"/g, '\\"')}"`).toString().trim();
let pass = 0, fail = 0;
const check = (name, actual, expected) => {
  if (String(actual) === String(expected)) { pass++; console.log('  LULUS  ' + name); }
  else { fail++; console.log(`  GAGAL  ${name} (dapat '${actual}', jangka '${expected}')`); }
};

async function adminLogin(page, email, outletId) {
  await page.goto(BASE + '/auth/login.php');
  await page.fill('#email', email);
  await page.fill('#password', 'demo12345');
  await page.click('#loginForm button[type="submit"]');
  await page.waitForURL(/admin\/index\.php|auth\/outlet\.php/);
  if (outletId) {
    await page.goto(BASE + '/auth/outlet.php');
    await page.evaluate(async (o) => KP.post('../api/auth/select-outlet.php', { outlet_id: o }), Number(outletId));
  }
}

async function clean(page, label) {
  const styles = await page.locator('[style]').count();
  check(`${label}: tiada atribut style`, styles, 0);
}

(async () => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const IMG = `${SHOTS}/sample.png`;
  execSync(`php -r '$i=imagecreatetruecolor(160,120); imagefill($i,0,0,imagecolorallocate($i,230,160,40)); imagepng($i,"${IMG}");'`);
  const K1 = db("select id from vendors where code='KEDAI01'"), K2 = db("select id from vendors where code='KEDAI02'");
  const HQ = db(`select id from outlets where vendor_id=${K1}`);
  const BGI = db(`select id from outlets where vendor_id=${K2} and code='BGI'`);
  const T_BGI = db(`select id from terminals where outlet_id=${BGI} and code='K1'`);
  const kerepekBc = db(`select barcode from products where vendor_id=${K1} and name='Kerepek'`);

  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  // 422 (barcode berulang, GIF) & 404 (produk vendor lain) memang sengaja dicetuskan oleh ujian
  page.on('console', (m) => { if (m.type() === 'error' && !/status of (404|422)/.test(m.text())) errors.push(m.text()); });
  page.on('dialog', (d) => d.accept());

  // ---- A. Dashboard & senarai
  console.log('== A. Dashboard & senarai produk (KEDAI01)');
  await adminLogin(page, 'ahmad@majujaya.test');
  await page.goto(BASE + '/admin/index.php');
  check('sidebar: Ringkasan aktif', await page.locator('#sidebar .nav-link.active').innerText(), 'Ringkasan hari ini');
  const lowNames = await page.locator('#lowStock [data-low-item] a').allInnerTexts();
  check('stok rendah: Milkshake & Aiskrim (habis)', lowNames.sort().join(','), 'Aiskrim,Milkshake');
  await clean(page, 'dashboard');
  await page.screenshot({ path: `${SHOTS}/01-dashboard.png`, fullPage: true });

  await page.click('#sidebar a[href="products.php"]');
  check('senarai: 18 produk', await page.locator('#productTable tbody tr[data-product]').count(), 18);
  await page.click('label[for="pf_low"]');
  await page.waitForURL(/status=low/);
  check('tapis stok rendah: 2 baris', await page.locator('#productTable tbody tr[data-product]').count(), 2);
  await page.fill('#q', 'SKU-013');
  await page.press('#q', 'Enter');
  await page.waitForURL(/q=SKU-013/);
  check('cari SKU dalam stok rendah: 0', await page.locator('#productTable tbody tr[data-product]').count(), 0);
  await page.goto(BASE + '/admin/products.php?q=Kerepek');
  check('cari nama', await page.locator('#productTable tbody tr[data-product] .fw-semibold').first().innerText(), 'Kerepek');
  await clean(page, 'senarai produk');
  await page.goto(BASE + '/admin/products.php');
  await page.screenshot({ path: `${SHOTS}/02-products.png`, fullPage: true });

  // ---- B. Tambah produk
  console.log('== B. Tambah produk + barcode berulang + gambar');
  await page.click('a[href="product-edit.php"]');
  await page.fill('#pName', 'Minyak Masak 2kg');
  await page.fill('#pUnit', 'botol');
  await page.fill('#pBarcode', kerepekBc);
  await page.fill('#pSku', 'MYK-002');
  await page.fill('#pPrice', '12.50');
  await page.fill('#pCost', '11.20');
  check('untung seunit dikira', await page.locator('#profit').innerText(), 'RM 1.30 (10.4%)');
  await page.check('#pTaxExempt');
  await page.fill('[data-field="outlets.' + HQ + '.stock"]', '6');
  await page.fill('[data-field="outlets.' + HQ + '.min_stock"]', '10');
  await page.setInputFiles('#pImage', { name: 'minyak.png', mimeType: 'image/png', buffer: fs.readFileSync(IMG) });
  check('pratonton gambar sebelum simpan', await page.locator('#imagePreview img').getAttribute('src').then((s) => s.startsWith('blob:')), true);
  await page.click('#saveBtn');
  await page.waitForSelector('#pBarcode.is-invalid');
  check('ralat pada medan barcode', await page.locator('[data-error-for="barcode"]').innerText(), 'Barcode ini sudah digunakan oleh Kerepek.');
  check('amaran atas borang', await page.locator('#formError').isVisible(), true);
  check('tiada produk dicipta', db(`select count(*) from products where vendor_id=${K1} and name='Minyak Masak 2kg'`), 0);
  await page.screenshot({ path: `${SHOTS}/03-product-duplicate-barcode.png`, fullPage: true });
  await page.fill('#pBarcode', '9556777100012');
  await page.click('#saveBtn');
  await page.waitForURL(/product-edit\.php\?id=\d+&saved=1/);
  const newId = new URL(page.url()).searchParams.get('id');
  check('produk dicipta', db(`select concat(name,'|',barcode,'|',is_tax_exempt) from products where id=${newId}`), 'Minyak Masak 2kg|9556777100012|1');
  check('gambar dimuat naik selepas simpan', db(`select image_path like 'uploads/products/${K1}/%' from products where id=${newId}`), 1);
  check('gambar dipapar', await page.locator('#imagePreview img').getAttribute('src').then((s) => s.includes('uploads/products/')), true);
  check('stok 6 botol ditanda rendah', await page.locator('[data-stock]').getAttribute('class').then((c) => c.includes('kp-tag-low')), true);
  await clean(page, 'sunting produk');
  await page.screenshot({ path: `${SHOTS}/04-product-saved.png`, fullPage: true });
  await page.goto(BASE + '/admin/index.php');
  check('dashboard: Minyak Masak (6 / min 10) rendah', await page.locator(`#lowStock [data-low-item="${newId}"]`).count(), 1);

  // ---- C. Kategori
  console.log('== C. Kategori');
  await page.goto(BASE + '/admin/categories.php');
  await page.fill('#newName', 'Barang Kering');
  await page.click('#newForm button[type="submit"]');
  await page.waitForSelector('tr[data-name="Barang Kering"]');
  await page.fill('#newName', 'barang kering');
  await page.click('#newForm button[type="submit"]');
  await page.waitForSelector('#newName.is-invalid');
  check('nama berulang -> mesej medan', await page.locator('#newForm [data-error-for="name"]').innerText(), 'Nama kategori ini sudah digunakan.');
  const row = page.locator('tr[data-name="Barang Kering"]');
  await row.locator('[data-move="-1"]').focus();
  await row.locator('[data-move="-1"]').click();
  await page.waitForTimeout(400);
  check('susun: Barang Kering naik ke tempat 3', db(`select name from categories where vendor_id=${K1} order by sort_order limit 2,1`), 'Barang Kering');
  await page.locator('tr[data-name="Snek"] [data-edit]').click();
  check('Snek tidak boleh dipadam (berisi)', await page.locator('#deleteBtn').isDisabled(), true);
  await page.screenshot({ path: `${SHOTS}/05-categories.png`, fullPage: true });
  await page.click('#cancelEdit');
  await page.locator('tr[data-name="Barang Kering"] [data-edit]').click();
  await page.click('#deleteBtn');
  await page.waitForSelector('tr[data-name="Barang Kering"]', { state: 'detached' });
  check('kategori kosong dipadam', db(`select count(*) from categories where vendor_id=${K1} and name='Barang Kering'`), 0);
  await clean(page, 'kategori');

  // ---- D. Variasi
  console.log('== D. Pilihan & variasi');
  await page.goto(BASE + `/admin/variations.php?product=${newId}`);
  check('produk tanpa pilihan', await page.locator('#noGroups').isVisible(), true);
  await page.click('#addGroup');
  const g = page.locator('[data-group]').first();
  await g.locator('[data-g="name"]').fill('Gred');
  await g.locator('label:has-text("Wajib")').click();
  await g.locator('[data-o="label"]').first().fill('Gred A');
  await g.locator('[data-add-option]').click();
  await g.locator('[data-o="label"]').nth(1).fill('Gred B');
  await g.locator('[data-o="price_delta"]').nth(1).fill('-0.30');
  check('julat harga (negatif dikira)', await page.locator('#priceRange').innerText(), 'RM 12.20 – RM 12.50');
  await page.click('#saveBtn');
  await page.waitForSelector('#savedAlert:not(.d-none)');
  check('kod dijana & dikunci', await g.locator('[data-code]').nth(1).innerText(), 'gred_b');
  check('ikon kunci', await g.locator('[data-code] .fa-lock').count(), 2);
  await g.locator('[data-o="label"]').nth(1).fill('Gred B (kecil)');
  await page.click('#saveBtn');
  await page.waitForTimeout(300);
  await page.waitForSelector('#savedAlert:not(.d-none)');
  check('label diubah, kod kekal', db(`select o.code from variation_options o join variation_groups g on g.id=o.group_id where g.product_id=${newId} and o.label='Gred B (kecil)'`), 'gred_b');
  check('senarai kiri papar produk', await page.locator(`#productNav a[href$="product=${newId}"]`).count(), 1);
  await clean(page, 'variasi');
  await page.screenshot({ path: `${SHOTS}/06-variations.png`, fullPage: true });

  // ---- E. Import CSV
  console.log('== E. Import CSV');
  const csv = 'nama,kategori,barcode,sku,harga,kos,unit,cukai,stok,stok_min\n'
    + 'Beras Super 5kg,Barang Kering,9556123400028,BRS-005,13.00,11.50,beg,tidak,22,10\n'
    + `Kerepek Pedas,Snek,${kerepekBc},,1.80,0.90,bungkus,ya,,\n`
    + 'Kicap Manis,Barang Kering,,KCP-1,,2.00,botol,ya,,\n';
  const before = db(`select count(*) from products where vendor_id=${K1}`);
  await page.goto(BASE + '/admin/products-import.php');
  await page.setInputFiles('#csvFile', { name: 'senarai-barang.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
  await page.waitForSelector('#reviewStep:not(.d-none)');
  check('langkah Semak aktif', await page.locator('.kp-step-active').innerText().then((s) => s.includes('Semak')), true);
  check('baharu 1 · dikemas kini 1 · ralat 1', [await page.locator('#countNew').innerText(), await page.locator('#countUpdate').innerText(), await page.locator('#countErrors').innerText()].join(','), '1,1,1');
  check('perubahan Kerepek dipapar', await page.locator('#updatesRows').innerText().then((s) => s.includes('Kerepek Pedas')), true);
  check('kategori baharu dipapar', await page.locator('#newCats').innerText().then((s) => s.includes('Barang Kering')), true);
  check('ralat baris 4 harga kosong', await page.locator('#errorsRows').innerText().then((s) => s.includes('Harga kosong')), true);
  check('pratonton tidak menyimpan', db(`select count(*) from products where vendor_id=${K1}`), before);
  await clean(page, 'import semak');
  await page.screenshot({ path: `${SHOTS}/07-import-review.png`, fullPage: true });
  await page.click('label[for="dupSkip"]');
  await page.waitForFunction(() => document.getElementById('countExistingLabel').textContent.includes('dilangkau'));
  check('langkau: butang Import 1 produk', await page.locator('#importBtn').innerText(), 'Import 1 produk');
  await page.click('label[for="dupUpdate"]');
  await page.waitForFunction(() => document.getElementById('importBtn').textContent.includes('2'));
  await page.click('#importBtn');
  await page.waitForSelector('#doneStep:not(.d-none)');
  check('siap: teks hasil', await page.locator('#doneText').innerText(), '1 produk baharu, 1 dikemas kini, 1 kategori baharu.');
  check('Kerepek dinamakan semula', db(`select name from products where vendor_id=${K1} and barcode='${kerepekBc}'`), 'Kerepek Pedas');
  await page.screenshot({ path: `${SHOTS}/08-import-done.png`, fullPage: true });

  // ---- F. Gambar di skrin juruwang (KEDAI02 Bangi, jubin)
  console.log('== F. Gambar di skrin juruwang + jatuh balik');
  await ctx.clearCookies();
  await adminLogin(page, 'pakmat@selera.test', BGI);
  const burger = db(`select id from products where vendor_id=${K2} and name='Burger'`);
  const donut = db(`select id from products where vendor_id=${K2} and name='Donut'`);
  await page.goto(BASE + `/admin/product-edit.php?id=${burger}`);
  await page.setInputFiles('#pImage', { name: 'burger.png', mimeType: 'image/png', buffer: fs.readFileSync(IMG) });
  await page.waitForFunction(() => (document.querySelector('#imagePreview img') || {}).src?.includes('uploads/products/'));
  check('KEDAI02: gambar Burger dalam folder sendiri', db(`select image_path like 'uploads/products/${K2}/%' from products where id=${burger}`), 1);
  await page.setInputFiles('#pImage', { name: 'x.gif', mimeType: 'image/gif', buffer: Buffer.from('GIF89a') });
  check('GIF ditolak di pelayar', await page.locator('[data-error-for="image"]').innerText(), 'Hanya gambar JPG, PNG atau WEBP diterima.');
  await page.goto(BASE + `/admin/product-edit.php?id=${donut}`);
  await page.fill('#pIcon', '');
  await page.click('#saveBtn');
  await page.waitForURL(/saved=1/);
  check('Donut tanpa ikon -> gambar lalai di borang', await page.locator('#imagePreview img').getAttribute('src').then((s) => s.endsWith('product-default.png')), true);

  // ---- G. Produk vendor lain melalui URL
  console.log('== G. KEDAI02 buka produk KEDAI01');
  const resp = await page.goto(BASE + `/admin/product-edit.php?id=${newId}`);
  check('HTTP 404', resp.status(), 404);
  check('Produk tidak dijumpai', await page.locator('h1').innerText(), 'Produk tidak dijumpai');
  check('tiada nama produk KEDAI01', await page.content().then((h) => h.includes('Minyak Masak')), false);
  await page.screenshot({ path: `${SHOTS}/09-product-missing.png`, fullPage: true });
  const resp2 = await page.goto(BASE + `/admin/variations.php?product=${newId}`);
  check('variasi produk KEDAI01 -> 404', resp2.status(), 404);

  // Skrin juruwang Bangi
  await page.goto(BASE + '/auth/outlet.php');
  await page.evaluate(async ([o, t]) => KP.post('../api/devices/register.php', { outlet_id: o, terminal_id: t }), [Number(BGI), Number(T_BGI)]);
  await page.goto(BASE + '/cashier/login.php');
  await page.click('label[for^="st"]:has-text("Ali")');
  for (const d of '1111') await page.click(`[data-digit="${d}"]`);
  await page.click('[data-go]');
  await page.waitForURL(/cashier\/shift\.php/);
  await page.fill('#openingFloat', '100.00');
  await page.click('#openForm button[type="submit"]');
  await page.waitForURL(/cashier\/index\.php/);
  await page.waitForSelector('.kp-tile');
  const tile = (name) => page.locator('.kp-tile', { hasText: name }).first().locator('.kp-tile-media');
  check('jubin Burger: gambar dimuat naik', await tile('Burger').locator('img').getAttribute('src').then((s) => s.includes(`uploads/products/${K2}/`)), true);
  check('jubin Kerepek: emoji', await tile('Kerepek').innerText(), '🍟');
  check('jubin Donut: gambar lalai', await tile('Donut').locator('img').getAttribute('src'), '../assets/img/product-default.png');
  await page.screenshot({ path: `${SHOTS}/10-cashier-images.png` });

  check('tiada ralat konsol', errors.join(' | '), '');
  await browser.close();
  console.log(`Fasa 6 pelayar: ${pass} lulus, ${fail} gagal`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
