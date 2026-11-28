<?php
// Satu produk untuk borang sunting admin (mockup admin/product-edit), dengan
// satu baris setiap kedai vendor (harga tindih, stok, stok minimum, dijual).
// Id milik vendor lain / tidak wujud -> 404 yang sama (mockup product-missing).

namespace Product;

use Database;
use JobException;

class GetProductJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $productId): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'SELECT id, category_id, name, icon, image_path, barcode, sku, price, cost_price, unit,
                    is_tax_exempt, is_active, created_at, updated_at
               FROM products WHERE id = ? AND vendor_id = ?'
        );
        $stmt->execute([$productId, $this->vendorId]);
        $p = $stmt->fetch();
        if (!$p) {
            throw JobException::notFound();
        }
        $p['id'] = (int) $p['id'];
        $p['category_id'] = $p['category_id'] === null ? null : (int) $p['category_id'];
        $p['is_tax_exempt'] = (int) $p['is_tax_exempt'] === 1;
        $p['is_active'] = (int) $p['is_active'] === 1;
        $p['image_url'] = ProductImage::url($this->vendorId, $p['image_path']);
        unset($p['image_path']);

        $stmt = $db->prepare(
            'SELECT o.id AS outlet_id, o.name, o.address, po.price_override, po.stock, po.min_stock, po.is_available
               FROM outlets o
               LEFT JOIN product_outlets po ON po.outlet_id = o.id AND po.vendor_id = o.vendor_id AND po.product_id = ?
              WHERE o.vendor_id = ? AND o.is_active = 1
              ORDER BY o.id'
        );
        $stmt->execute([$productId, $this->vendorId]);
        $p['outlets'] = array_map(fn (array $o): array => [
            'outlet_id'      => (int) $o['outlet_id'],
            'name'           => $o['name'],
            'address'        => $o['address'],
            'price_override' => $o['price_override'],
            'stock'          => $o['stock'] ?? '0.00',
            'min_stock'      => $o['min_stock'] ?? '0.00',
            'is_available'   => $o['is_available'] === null || (int) $o['is_available'] === 1,
        ], $stmt->fetchAll());

        $stmt = $db->prepare('SELECT COUNT(*) FROM variation_groups WHERE vendor_id = ? AND product_id = ?');
        $stmt->execute([$this->vendorId, $productId]);
        $p['group_count'] = (int) $stmt->fetchColumn();

        // "Dikemas kini … oleh …": entri log terakhir produk ini, vendor ini.
        $stmt = $db->prepare(
            "SELECT a.created_at, u.full_name
               FROM activity_logs a
               LEFT JOIN users u ON u.id = a.user_id AND u.vendor_id = a.vendor_id
              WHERE a.vendor_id = ? AND a.entity = 'product' AND a.entity_id = ?
              ORDER BY a.id DESC LIMIT 1"
        );
        $stmt->execute([$this->vendorId, $productId]);
        $p['last_change'] = $stmt->fetch() ?: null;
        return $p;
    }

    // Unit yang sudah dipakai vendor, untuk cadangan medan Unit.
    public function units(): array
    {
        $stmt = Database::connection()->prepare('SELECT DISTINCT unit FROM products WHERE vendor_id = ? ORDER BY unit');
        $stmt->execute([$this->vendorId]);
        $units = array_merge(['pcs', 'kg', 'botol', 'bungkus', 'tin', 'kotak', 'pek'], $stmt->fetchAll(\PDO::FETCH_COLUMN));
        return array_values(array_unique($units));
    }
}
