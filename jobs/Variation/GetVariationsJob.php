<?php
// Kumpulan & pilihan satu produk untuk editor admin/variations (termasuk
// pilihan tidak aktif). Produk vendor lain / tidak wujud -> 404.

namespace Variation;

use Database;
use JobException;
use Product\ProductImage;

class GetVariationsJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $productId): array
    {
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id, name, icon, image_path, barcode, price FROM products WHERE id = ? AND vendor_id = ?');
        $stmt->execute([$productId, $this->vendorId]);
        $product = $stmt->fetch();
        if (!$product) {
            throw JobException::notFound();
        }
        $product['id'] = (int) $product['id'];
        $product['image_url'] = ProductImage::url($this->vendorId, $product['image_path']);
        unset($product['image_path']);

        $stmt = $db->prepare(
            'SELECT id, code, name, type, is_required FROM variation_groups
              WHERE vendor_id = ? AND product_id = ? ORDER BY sort_order, id'
        );
        $stmt->execute([$this->vendorId, $productId]);
        $groups = [];
        foreach ($stmt->fetchAll() as $g) {
            $groups[(int) $g['id']] = [
                'id' => (int) $g['id'], 'code' => $g['code'], 'name' => $g['name'], 'type' => $g['type'],
                'required' => (int) $g['is_required'] === 1, 'options' => [],
            ];
        }
        if ($groups) {
            $in = implode(',', array_fill(0, count($groups), '?'));
            $stmt = $db->prepare(
                "SELECT id, group_id, code, label, price_delta, is_active FROM variation_options
                  WHERE vendor_id = ? AND group_id IN ({$in}) ORDER BY sort_order, id"
            );
            $stmt->execute([$this->vendorId, ...array_keys($groups)]);
            foreach ($stmt->fetchAll() as $o) {
                $groups[(int) $o['group_id']]['options'][] = [
                    'id' => (int) $o['id'], 'code' => $o['code'], 'label' => $o['label'],
                    'price_delta' => $o['price_delta'], 'active' => (int) $o['is_active'] === 1,
                ];
            }
        }
        return ['product' => $product, 'groups' => array_values($groups)];
    }

    // Produk vendor ini yang ada kumpulan pilihan (senarai kiri editor).
    public function productsWithGroups(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.name, p.is_active, COUNT(g.id) AS group_count
               FROM products p
               JOIN variation_groups g ON g.product_id = p.id AND g.vendor_id = p.vendor_id
              WHERE p.vendor_id = ?
              GROUP BY p.id, p.name, p.is_active
              ORDER BY p.name'
        );
        $stmt->execute([$this->vendorId]);
        return array_map(fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => $r['name'], 'is_active' => (int) $r['is_active'] === 1,
            'group_count' => (int) $r['group_count'],
        ], $stmt->fetchAll());
    }
}
