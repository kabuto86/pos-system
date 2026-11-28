<?php
// Cipta / kemas kini produk dari borang admin (mockup admin/product-edit).
//
// Produk di peringkat vendor; harga tindih, stok minimum & "dijual di kedai ini"
// per kedai (PELAN.md 6.B). Stok TIDAK diubah di sini untuk produk sedia ada —
// hanya melalui Terima stok / pelarasan (Fasa 11) supaya setiap perubahan ada
// rekod. Produk baharu boleh diberi stok awal (direkod dalam stock_movements).
//
// Barcode / SKU berulang dalam vendor -> mesej medan yang menamakan produk
// pemiliknya, bukan ralat 1062 mentah (nota Fasa 4).
//
//   (new SaveProductJob($vendorId, $userId))->handle(null, $data)  // cipta
//   (new SaveProductJob($vendorId, $userId))->handle(12, $data)    // kemas kini

namespace Product;

use Database;
use JobException;
use PDO;
use PDOException;
use Validator;

class SaveProductJob
{
    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(?int $productId, array $data): array
    {
        $clean = $this->validate($productId, $data);
        $outlets = $this->outletRows($productId, $data['outlets'] ?? []);

        try {
            $id = Database::transaction(function (PDO $db) use ($productId, $clean, $outlets): int {
                if ($productId === null) {
                    $id = $this->insert($db, $clean);
                } else {
                    $this->update($db, $productId, $clean);
                    $id = $productId;
                }
                $this->saveOutlets($db, $id, $outlets, $productId === null);
                $this->log($db, $id, $productId === null ? 'product.create' : 'product.update', $clean['name']);
                return $id;
            });
        } catch (PDOException $e) {
            throw $this->duplicate($e) ?? $e;
        }
        return ['id' => $id];
    }

    private function validate(?int $productId, array $data): array
    {
        if ($productId !== null) {
            $stmt = Database::connection()->prepare('SELECT id FROM products WHERE id = ? AND vendor_id = ?');
            $stmt->execute([$productId, $this->vendorId]);
            if ($stmt->fetchColumn() === false) {
                throw JobException::notFound();
            }
        }

        $str = fn (string $k): string => is_scalar($data[$k] ?? null) ? trim((string) $data[$k]) : '';
        $clean = [
            'name'          => $str('name'),
            'icon'          => $str('icon'),
            'category_id'   => $str('category_id'),
            'unit'          => $str('unit') === '' ? 'pcs' : $str('unit'),
            'barcode'       => $str('barcode'),
            'sku'           => $str('sku'),
            'price'         => $str('price'),
            'cost_price'    => $str('cost_price'),
            'is_tax_exempt' => !empty($data['is_tax_exempt']) ? 1 : 0,
            'is_active'     => array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1,
        ];

        $errors = Validator::check($clean, [
            'name'        => 'required|max:150',
            'icon'        => 'max:8',
            'category_id' => 'int',
            'unit'        => 'max:20',
            'barcode'     => 'max:64',
            'sku'         => 'max:64',
            'price'       => 'required|decimal|min:0|max:99999999',
            'cost_price'  => 'decimal|min:0|max:99999999',
        ]);
        if ($clean['barcode'] !== '' && !preg_match('/^[\x21-\x7E]+$/', $clean['barcode'])) {
            $errors['barcode'] ??= t('product.barcode_chars');
        }

        if (!isset($errors['category_id']) && $clean['category_id'] !== '') {
            $stmt = Database::connection()->prepare('SELECT id FROM categories WHERE id = ? AND vendor_id = ?');
            $stmt->execute([(int) $clean['category_id'], $this->vendorId]);
            if ($stmt->fetchColumn() === false) {
                $errors['category_id'] = t('validation.in'); // kategori vendor lain = tidak wujud
            }
        }

        foreach (['barcode' => 'product.barcode_taken', 'sku' => 'product.sku_taken'] as $field => $key) {
            if (isset($errors[$field]) || $clean[$field] === '') {
                continue;
            }
            $stmt = Database::connection()->prepare(
                "SELECT id, name FROM products WHERE vendor_id = ? AND {$field} = ? AND id <> ? LIMIT 1"
            );
            $stmt->execute([$this->vendorId, $clean[$field], $productId ?? 0]);
            if ($owner = $stmt->fetch()) {
                $errors[$field] = t($key, ['name' => $owner['name']]);
            }
        }

        if ($errors) {
            throw new JobException(t('product.not_saved', ['count' => count($errors)]), 422, $errors);
        }

        $clean['category_id'] = $clean['category_id'] === '' ? null : (int) $clean['category_id'];
        foreach (['icon', 'barcode', 'sku', 'cost_price'] as $nullable) {
            $clean[$nullable] = $clean[$nullable] === '' ? null : $clean[$nullable];
        }
        return $clean;
    }

    // Baris per kedai. outlet_id boleh dari input TETAPI mesti milik vendor (PELAN.md 3.8):
    // senarai kedai sah diambil dari DB, id lain ditolak.
    private function outletRows(?int $productId, mixed $input): array
    {
        $stmt = Database::connection()->prepare('SELECT id FROM outlets WHERE vendor_id = ? AND is_active = 1');
        $stmt->execute([$this->vendorId]);
        $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $rows = [];
        $errors = [];
        foreach (is_array($input) ? $input : [] as $row) {
            $outletId = is_array($row) ? filter_var($row['outlet_id'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($outletId === false || !in_array($outletId, $valid, true)) {
                throw new JobException(t('outlet.invalid'), 422);
            }
            $r = [
                'price_override' => is_scalar($row['price_override'] ?? null) ? trim((string) $row['price_override']) : '',
                'min_stock'      => is_scalar($row['min_stock'] ?? null) ? trim((string) $row['min_stock']) : '',
                'stock'          => is_scalar($row['stock'] ?? null) ? trim((string) $row['stock']) : '',
            ];
            $e = Validator::check($r, [
                'price_override' => 'decimal|min:0|max:99999999',
                'min_stock'      => 'decimal|min:0|max:99999999',
                'stock'          => 'decimal|min:0|max:99999999',
            ]);
            foreach ($e as $field => $message) {
                $errors["outlets.{$outletId}.{$field}"] = $message;
            }
            $rows[$outletId] = [
                'price_override' => $r['price_override'] === '' ? null : $r['price_override'],
                'min_stock'      => $r['min_stock'] === '' ? '0' : $r['min_stock'],
                'stock'          => $productId === null && $r['stock'] !== '' ? $r['stock'] : null,
                'is_available'   => !array_key_exists('is_available', $row) || !empty($row['is_available']) ? 1 : 0,
            ];
        }
        if ($errors) {
            throw new JobException(t('product.not_saved', ['count' => count($errors)]), 422, $errors);
        }
        // Katalog dikongsi: produk baharu wujud di setiap kedai vendor walaupun tiada baris dihantar.
        foreach ($valid as $outletId) {
            $rows[$outletId] ??= ['price_override' => null, 'min_stock' => null, 'stock' => null, 'is_available' => 1, 'missing' => true];
        }
        return $rows;
    }

    private function insert(PDO $db, array $c): int
    {
        $stmt = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM products WHERE vendor_id = ?');
        $stmt->execute([$this->vendorId]);
        $sort = (int) $stmt->fetchColumn();

        $db->prepare(
            'INSERT INTO products (vendor_id, category_id, name, icon, barcode, sku, price, cost_price, unit,
                                   is_tax_exempt, is_active, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $this->vendorId, $c['category_id'], $c['name'], $c['icon'], $c['barcode'], $c['sku'],
            $c['price'], $c['cost_price'], $c['unit'], $c['is_tax_exempt'], $c['is_active'], min($sort, 32767),
        ]);
        return (int) $db->lastInsertId();
    }

    private function update(PDO $db, int $id, array $c): void
    {
        $db->prepare(
            'UPDATE products
                SET category_id = ?, name = ?, icon = ?, barcode = ?, sku = ?, price = ?, cost_price = ?,
                    unit = ?, is_tax_exempt = ?, is_active = ?, updated_at = NOW()
              WHERE id = ? AND vendor_id = ?'
        )->execute([
            $c['category_id'], $c['name'], $c['icon'], $c['barcode'], $c['sku'], $c['price'], $c['cost_price'],
            $c['unit'], $c['is_tax_exempt'], $c['is_active'], $id, $this->vendorId,
        ]);
    }

    private function saveOutlets(PDO $db, int $productId, array $rows, bool $isNew): void
    {
        foreach ($rows as $outletId => $r) {
            if (!empty($r['missing'])) {
                // Tiada data dari borang: cipta baris jika belum ada, jangan tindih yang sedia ada.
                $db->prepare(
                    'INSERT IGNORE INTO product_outlets (vendor_id, outlet_id, product_id, stock, min_stock, is_available)
                     VALUES (?, ?, ?, 0, 0, 1)'
                )->execute([$this->vendorId, $outletId, $productId]);
                continue;
            }
            $db->prepare(
                'INSERT INTO product_outlets (vendor_id, outlet_id, product_id, price_override, stock, min_stock, is_available)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE price_override = VALUES(price_override), min_stock = VALUES(min_stock),
                                         is_available = VALUES(is_available)'
            )->execute([
                $this->vendorId, $outletId, $productId, $r['price_override'],
                $isNew ? ($r['stock'] ?? '0') : '0', $r['min_stock'], $r['is_available'],
            ]);

            if ($isNew && $r['stock'] !== null && (float) $r['stock'] > 0) {
                $db->prepare(
                    "INSERT INTO stock_movements (vendor_id, outlet_id, product_id, type, qty_change, balance_after, user_id, note)
                     VALUES (?, ?, ?, 'adjustment', ?, ?, ?, ?)"
                )->execute([$this->vendorId, $outletId, $productId, $r['stock'], $r['stock'], $this->userId ?: null, t('product.opening_stock_note')]);
            }
        }
    }

    private function log(PDO $db, int $productId, string $action, string $name): void
    {
        $db->prepare(
            "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id, detail_json)
             VALUES (?, ?, ?, 'product', ?, ?)"
        )->execute([$this->vendorId, $this->userId ?: null, $action, $productId, json_encode(['name' => $name], JSON_UNESCAPED_UNICODE)]);
    }

    // Perlumbaan antara semakan awal dan INSERT: 1062 tetap jadi mesej medan.
    private function duplicate(PDOException $e): ?JobException
    {
        if (($e->errorInfo[1] ?? null) !== 1062) {
            return null;
        }
        $message = $e->getMessage();
        if (str_contains($message, 'uq_products_vendor_barcode')) {
            return new JobException(t('product.not_saved', ['count' => 1]), 422, ['barcode' => t('product.barcode_taken_other')]);
        }
        if (str_contains($message, 'uq_products_vendor_sku')) {
            return new JobException(t('product.not_saved', ['count' => 1]), 422, ['sku' => t('product.sku_taken_other')]);
        }
        return null;
    }
}
