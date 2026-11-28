<?php
// Import produk pukal dari CSV (mockup admin/products-import, keputusan Sufi pusingan 3).
//
// Dua langkah, fail SAMA dihantar dua kali (tiada keadaan disimpan di pelayan):
//   1. mode=preview — fail dihurai & disemak, TIADA apa-apa disimpan. Pulangkan
//      bilangan baharu / dikemas kini / ralat, senarai perubahan, kategori baharu,
//      dan `checksum` kandungan fail.
//   2. mode=import  — mesti membawa checksum yang sama (fail tidak bertukar selepas
//      disemak); semakan diulang, kemudian semua ditulis dalam SATU DB transaction.
//
// Peraturan muktamad:
//   - Dipadan dengan produk VENDOR INI sahaja: barcode dahulu, kemudian SKU.
//     Barcode yang sama milik vendor lain tiada kaitan (UNIQUE per vendor, 3.5).
//   - Sudah wujud -> kemas kini nama, harga & kos (lalai) atau langkau (dup=skip).
//     Stok produk sedia ada TIDAK ditindih.
//   - Lajur `stok` untuk produk baharu sahaja, ke satu kedai yang dipilih
//     (outlet_id disahkan milik vendor), direkod stock_movements jenis 'import'.
//   - Kategori baharu dicipta automatik, hanya bila Import ditekan.
//
// Lajur templat: nama, kategori, barcode, sku, harga, kos, unit, cukai, stok, stok_min

namespace Product;

use Database;
use JobException;
use Outlet\ValidateOutletJob;
use PDO;
use Uploader;

class ImportProductsCsvJob
{
    public const COLUMNS = ['nama', 'kategori', 'barcode', 'sku', 'harga', 'kos', 'unit', 'cukai', 'stok', 'stok_min'];
    public const MAX_ROWS = 5000;
    private const MAX_BYTES = 2 * 1024 * 1024;

    // Nama lajur Inggeris juga diterima (templat bahasa Inggeris / eksport sistem lain).
    private const ALIASES = [
        'name' => 'nama', 'category' => 'kategori', 'price' => 'harga', 'cost' => 'kos',
        'tax' => 'cukai', 'taxable' => 'cukai', 'stock' => 'stok', 'min_stock' => 'stok_min',
    ];

    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(mixed $file, string $mode, string $dup, int $outletId, string $checksum = ''): array
    {
        $mode = $mode === 'import' ? 'import' : 'preview';
        $dup = $dup === 'skip' ? 'skip' : 'update';
        (new ValidateOutletJob($this->vendorId))->handle($outletId); // kedai vendor lain -> 404

        [$content, $name, $size] = $this->read($file);
        $hash = hash('sha256', $content);
        if ($mode === 'import' && !hash_equals($hash, $checksum)) {
            throw new JobException(t('import.changed'), 409);
        }

        $plan = $this->analyse($this->parse($content), $dup);
        $plan['file'] = ['name' => $name, 'size' => $size, 'rows' => $plan['row_count']];
        $plan['checksum'] = $hash;
        $plan['dup'] = $dup;

        if ($mode === 'import') {
            $plan['result'] = $this->apply($plan, $outletId);
        }
        unset($plan['_new'], $plan['_update']);
        return $plan;
    }

    // ---- membaca fail --------------------------------------------------------

    private function read(mixed $file): array
    {
        $tmp = Uploader::check($file, self::MAX_BYTES, 'file');
        $content = (string) file_get_contents($tmp);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        // CSV ialah teks: tolak fail binari walaupun sambungannya .csv
        if (str_contains($content, "\0") || !(str_starts_with($mime, 'text/') || in_array($mime, ['application/csv', 'application/vnd.ms-excel', 'application/octet-stream'], true))) {
            throw new JobException(t('error.validation'), 422, ['file' => t('import.not_csv')]);
        }
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3); // BOM Excel
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); // CSV Excel lama
        }
        $name = is_array($file) && is_string($file['name'] ?? null) ? mb_substr(basename($file['name']), 0, 120) : 'import.csv';
        return [$content, $name, strlen($content)];
    }

    // Pulangkan [lajur => indeks] + baris data [nombor_baris_fail => [nilai...]]
    private function parse(string $content): array
    {
        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = ',';
        foreach ([';', "\t"] as $d) {
            if (substr_count($firstLine, $d) > substr_count($firstLine, $delimiter)) {
                $delimiter = $d;
            }
        }

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);

        $header = fgetcsv($fh, 0, $delimiter, '"', '');
        if (!is_array($header)) {
            throw new JobException(t('error.validation'), 422, ['file' => t('import.empty')]);
        }
        $map = [];
        foreach ($header as $i => $col) {
            $key = strtolower(trim((string) $col));
            $key = self::ALIASES[$key] ?? $key;
            if (in_array($key, self::COLUMNS, true) && !isset($map[$key])) {
                $map[$key] = $i;
            }
        }
        if (!isset($map['nama'], $map['harga'])) {
            throw new JobException(t('error.validation'), 422, ['file' => t('import.missing_columns', ['columns' => 'nama, harga'])]);
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue; // baris kosong
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new JobException(t('error.validation'), 422, ['file' => t('import.too_many', ['max' => number_format(self::MAX_ROWS)])]);
            }
            $row = [];
            foreach (self::COLUMNS as $col) {
                $row[$col] = isset($map[$col]) ? trim((string) ($cells[$map[$col]] ?? '')) : '';
            }
            $rows[$line] = $row;
        }
        fclose($fh);
        if (!$rows) {
            throw new JobException(t('error.validation'), 422, ['file' => t('import.empty')]);
        }
        return ['columns' => array_keys($map), 'rows' => $rows];
    }

    // ---- semakan -------------------------------------------------------------

    private function analyse(array $parsed, string $dup): array
    {
        $rows = $parsed['rows'];
        $errors = [];
        $valid = [];

        foreach ($rows as $line => $r) {
            $problem = $this->rowProblem($r);
            if ($problem !== null) {
                $errors[$line] = ['line' => $line, 'name' => $r['nama'], 'problem' => $problem];
                continue;
            }
            $valid[$line] = $r;
        }

        // Barcode / SKU berulang DALAM fail: setiap baris terlibat ditolak (mockup baris 87 & 211)
        foreach (['barcode' => 'import.dup_barcode', 'sku' => 'import.dup_sku'] as $col => $key) {
            $lines = [];
            foreach ($rows as $line => $r) {
                if ($r[$col] !== '') {
                    $lines[mb_strtolower($r[$col])][] = $line;
                }
            }
            foreach ($lines as $code => $list) {
                if (count($list) < 2) {
                    continue;
                }
                foreach ($list as $line) {
                    $other = $list[0] === $line ? $list[1] : $list[0];
                    $errors[$line] ??= ['line' => $line, 'name' => $rows[$line]['nama'], 'problem' => t($key, ['code' => $rows[$line][$col], 'line' => $other])];
                    unset($valid[$line]);
                }
            }
        }

        // Padan dengan produk VENDOR INI (barcode dahulu, kemudian SKU)
        $byBarcode = $this->existing('barcode', array_column($valid, 'barcode'));
        $bySku = $this->existing('sku', array_column($valid, 'sku'));
        $categories = $this->categories();

        $new = [];
        $updates = [];
        $unchanged = 0;
        $skipped = 0;
        $newCategories = [];
        $claimed = []; // id produk sedia ada => baris pertama yang menyasarnya

        foreach ($valid as $line => $r) {
            $pb = $r['barcode'] !== '' ? ($byBarcode[mb_strtolower($r['barcode'])] ?? null) : null;
            $ps = $r['sku'] !== '' ? ($bySku[mb_strtolower($r['sku'])] ?? null) : null;
            if ($pb && $ps && $pb['id'] !== $ps['id']) {
                $errors[$line] = ['line' => $line, 'name' => $r['nama'], 'problem' => t('import.code_conflict', ['barcode_owner' => $pb['name'], 'sku_owner' => $ps['name']])];
                continue;
            }
            $match = $pb ?? $ps;

            if ($match === null) {
                $catKey = mb_strtolower($r['kategori']);
                if ($r['kategori'] !== '' && !isset($categories[$catKey])) {
                    $newCategories[$catKey] ??= ['name' => $r['kategori'], 'count' => 0];
                    $newCategories[$catKey]['count']++;
                }
                $new[$line] = $r;
                continue;
            }

            if (isset($claimed[$match['id']])) {
                $errors[$line] = ['line' => $line, 'name' => $r['nama'], 'problem' => t('import.same_product', ['line' => $claimed[$match['id']]])];
                continue;
            }
            $claimed[$match['id']] = $line;

            if ($dup === 'skip') {
                $skipped++;
                continue;
            }
            $changes = [];
            if ($r['nama'] !== $match['name']) {
                $changes[] = ['field' => 'name', 'from' => $match['name'], 'to' => $r['nama']];
            }
            if ($this->money($r['harga']) !== $this->money((string) $match['price'])) {
                $changes[] = ['field' => 'price', 'from' => $match['price'], 'to' => $this->money($r['harga'])];
            }
            if ($r['kos'] !== '' && ($match['cost_price'] === null || $this->money($r['kos']) !== $this->money((string) $match['cost_price']))) {
                $changes[] = ['field' => 'cost', 'from' => $match['cost_price'], 'to' => $this->money($r['kos'])];
            }
            if (!$changes) {
                $unchanged++;
                continue;
            }
            $updates[$line] = [
                'line' => $line, 'id' => $match['id'], 'name' => $match['name'],
                'barcode' => $match['barcode'], 'sku' => $match['sku'], 'changes' => $changes,
                '_row' => $r,
            ];
        }

        ksort($errors);
        $publicUpdates = array_values(array_map(function (array $u): array {
            unset($u['_row']);
            return $u;
        }, $updates));

        return [
            'columns'        => $parsed['columns'],
            'row_count'      => count($rows),
            'counts'         => [
                'new' => count($new), 'update' => count($updates), 'unchanged' => $unchanged,
                'skipped' => $skipped, 'errors' => count($errors),
            ],
            'updates'        => $publicUpdates,
            'errors'         => array_values($errors),
            'new_categories' => array_values($newCategories),
            '_new'           => $new,
            '_update'        => $updates,
        ];
    }

    private function rowProblem(array $r): ?string
    {
        if ($r['nama'] === '') {
            return t('import.name_empty');
        }
        if (mb_strlen($r['nama']) > 150) {
            return t('import.name_long');
        }
        if ($r['harga'] === '') {
            return t('import.price_empty');
        }
        if (!$this->isMoney($r['harga'])) {
            return t('import.price_invalid', ['value' => $r['harga']]);
        }
        if ($r['kos'] !== '' && !$this->isMoney($r['kos'])) {
            return t('import.cost_invalid', ['value' => $r['kos']]);
        }
        if ($r['cukai'] !== '' && !in_array(strtolower($r['cukai']), ['ya', 'tidak', 'yes', 'no'], true)) {
            return t('import.tax_invalid', ['value' => $r['cukai']]);
        }
        foreach (['stok' => 'import.stock_invalid', 'stok_min' => 'import.min_invalid'] as $col => $key) {
            if ($r[$col] !== '' && !$this->isMoney($r[$col])) {
                return t($key, ['value' => $r[$col]]);
            }
        }
        if (mb_strlen($r['kategori']) > 100) {
            return t('import.category_long');
        }
        if (mb_strlen($r['unit']) > 20) {
            return t('import.unit_long');
        }
        foreach (['barcode', 'sku'] as $col) {
            if (mb_strlen($r[$col]) > 64 || ($r[$col] !== '' && !preg_match('/^[\x21-\x7E]+$/', $r[$col]))) {
                return t('import.code_invalid', ['column' => $col, 'value' => mb_substr($r[$col], 0, 30)]);
            }
        }
        return null;
    }

    private function isMoney(string $v): bool
    {
        return (bool) preg_match('/^\d{1,8}(\.\d{1,2})?$/', $v);
    }

    private function money(string $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    // Produk vendor ini yang barcode / SKU-nya dalam senarai, [kod_kecil => produk]
    private function existing(string $col, array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, fn ($c) => $c !== '')));
        $found = [];
        foreach (array_chunk($codes, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = Database::connection()->prepare(
                "SELECT id, name, barcode, sku, price, cost_price FROM products WHERE vendor_id = ? AND {$col} IN ({$in})"
            );
            $stmt->execute([$this->vendorId, ...$chunk]);
            foreach ($stmt->fetchAll() as $p) {
                $p['id'] = (int) $p['id'];
                $found[mb_strtolower((string) $p[$col])] = $p;
            }
        }
        return $found;
    }

    // Kategori vendor ini, [nama_kecil => id]
    private function categories(): array
    {
        $stmt = Database::connection()->prepare('SELECT id, name FROM categories WHERE vendor_id = ?');
        $stmt->execute([$this->vendorId]);
        $map = [];
        foreach ($stmt->fetchAll() as $c) {
            $map[mb_strtolower($c['name'])] = (int) $c['id'];
        }
        return $map;
    }

    // ---- menulis -------------------------------------------------------------

    private function apply(array $plan, int $outletId): array
    {
        return Database::transaction(function (PDO $db) use ($plan, $outletId): array {
            $categories = $this->categories();
            $createdCategories = 0;
            $stmt = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM categories WHERE vendor_id = ?');
            $stmt->execute([$this->vendorId]);
            $catSort = (int) $stmt->fetchColumn();
            foreach ($plan['new_categories'] as $c) {
                $db->prepare('INSERT INTO categories (vendor_id, name, sort_order, is_active) VALUES (?, ?, ?, 1)')
                   ->execute([$this->vendorId, $c['name'], min(++$catSort, 32767)]);
                $categories[mb_strtolower($c['name'])] = (int) $db->lastInsertId();
                $createdCategories++;
            }

            $stmt = $db->prepare('SELECT id FROM outlets WHERE vendor_id = ? AND is_active = 1');
            $stmt->execute([$this->vendorId]);
            $outlets = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

            $stmt = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM products WHERE vendor_id = ?');
            $stmt->execute([$this->vendorId]);
            $sort = (int) $stmt->fetchColumn();

            $insert = $db->prepare(
                'INSERT INTO products (vendor_id, category_id, name, barcode, sku, price, cost_price, unit, is_tax_exempt, is_active, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
            );
            $insertOutlet = $db->prepare(
                'INSERT INTO product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available) VALUES (?, ?, ?, ?, ?, 1)'
            );
            $movement = $db->prepare(
                "INSERT INTO stock_movements (vendor_id, outlet_id, product_id, type, qty_change, balance_after, user_id, note)
                 VALUES (?, ?, ?, 'import', ?, ?, ?, ?)"
            );
            $note = t('import.stock_note', ['file' => $plan['file']['name']]);

            foreach ($plan['_new'] as $r) {
                $taxable = $r['cukai'] === '' || in_array(strtolower($r['cukai']), ['ya', 'yes'], true);
                $insert->execute([
                    $this->vendorId,
                    $r['kategori'] === '' ? null : $categories[mb_strtolower($r['kategori'])],
                    $r['nama'],
                    $r['barcode'] === '' ? null : $r['barcode'],
                    $r['sku'] === '' ? null : $r['sku'],
                    $this->money($r['harga']),
                    $r['kos'] === '' ? null : $this->money($r['kos']),
                    $r['unit'] === '' ? 'pcs' : $r['unit'],
                    $taxable ? 0 : 1,
                    min(++$sort, 32767),
                ]);
                $productId = (int) $db->lastInsertId();
                $stock = $r['stok'] === '' ? '0.00' : $this->money($r['stok']);
                foreach ($outlets as $oid) {
                    $here = $oid === $outletId;
                    $insertOutlet->execute([
                        $this->vendorId, $oid, $productId,
                        $here ? $stock : '0.00',
                        $here && $r['stok_min'] !== '' ? $this->money($r['stok_min']) : '0.00',
                    ]);
                }
                if ((float) $stock > 0) {
                    $movement->execute([$this->vendorId, $outletId, $productId, $stock, $stock, $this->userId ?: null, $note]);
                }
            }

            $update = $db->prepare(
                'UPDATE products SET name = ?, price = ?, cost_price = COALESCE(?, cost_price), updated_at = NOW()
                  WHERE id = ? AND vendor_id = ?'
            );
            foreach ($plan['_update'] as $u) {
                $r = $u['_row'];
                $update->execute([
                    $r['nama'], $this->money($r['harga']), $r['kos'] === '' ? null : $this->money($r['kos']),
                    $u['id'], $this->vendorId,
                ]);
            }

            $result = [
                'created' => count($plan['_new']), 'updated' => count($plan['_update']),
                'categories_created' => $createdCategories, 'skipped' => $plan['counts']['skipped'],
                'unchanged' => $plan['counts']['unchanged'], 'errors' => $plan['counts']['errors'],
            ];
            $db->prepare(
                "INSERT INTO activity_logs (vendor_id, user_id, action, entity, detail_json)
                 VALUES (?, ?, 'product.import', 'product', ?)"
            )->execute([$this->vendorId, $this->userId ?: null, json_encode($result + ['file' => $plan['file']['name'], 'outlet_id' => $outletId], JSON_UNESCAPED_UNICODE)]);
            return $result;
        });
    }
}
