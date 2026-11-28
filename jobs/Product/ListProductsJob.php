<?php
// Katalog untuk skrin jualan satu kedai: produk + harga kedai + stok kedai +
// kumpulan variasi. Produk di peringkat vendor; harga & stok per kedai
// (PELAN.md 6.B). Hanya produk aktif yang tersedia di kedai ini.
// products() dikongsi dengan FindByBarcodeJob & SearchProductsJob (Fasa 4)
// supaya bentuk produk di skrin juruwang sentiasa sama.

namespace Product;

use Database;

class ListProductsJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $outletId): array
    {
        $db = Database::connection();
        $products = $this->products($outletId);

        $stmt = $db->prepare('SELECT id, name FROM categories WHERE vendor_id = ? AND is_active = 1 ORDER BY sort_order, name');
        $stmt->execute([$this->vendorId]);
        $categories = array_map(fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name']], $stmt->fetchAll());

        return ['categories' => $categories, 'products' => $products];
    }

    // $ids null = semua produk kedai; senarai id = hanya itu (susunan $ids dikekalkan).
    // Id milik vendor lain / tidak tersedia di kedai ini tersingkir oleh WHERE.
    public function products(int $outletId, ?array $ids = null): array
    {
        if ($ids !== null) {
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if (!$ids) {
                return [];
            }
        }
        $db = Database::connection();
        $idFilter = $ids === null ? '' : ' AND p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';

        $stmt = $db->prepare(
            'SELECT p.id, p.category_id, p.name, p.icon, p.image_path, p.barcode, p.sku, p.unit,
                    p.is_tax_exempt, p.price AS base_price,
                    COALESCE(po.price_override, p.price) AS price,
                    po.stock, po.min_stock
               FROM products p
               JOIN product_outlets po
                 ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
              WHERE p.vendor_id = ? AND p.is_active = 1 AND po.is_available = 1' . $idFilter . '
              ORDER BY p.sort_order, p.name'
        );
        $stmt->execute(array_merge([$outletId, $this->vendorId], $ids ?? []));
        $products = [];
        foreach ($stmt->fetchAll() as $p) {
            $p['id'] = (int) $p['id'];
            $p['category_id'] = $p['category_id'] === null ? null : (int) $p['category_id'];
            $p['is_tax_exempt'] = (int) $p['is_tax_exempt'] === 1;
            $p['image_url'] = $this->imageUrl($p['image_path']);
            unset($p['image_path']);
            $p['variations'] = [];
            $products[$p['id']] = $p;
        }

        if ($products) {
            $stmt = $db->prepare(
                'SELECT g.id AS group_id, g.product_id, g.code AS group_code, g.name AS group_name, g.type, g.is_required,
                        o.id AS option_id, o.code AS option_code, o.label, o.price_delta
                   FROM variation_groups g
                   JOIN variation_options o ON o.group_id = g.id AND o.vendor_id = g.vendor_id AND o.is_active = 1
                  WHERE g.vendor_id = ?' . ($ids === null ? '' : ' AND g.product_id IN (' . implode(',', array_fill(0, count($products), '?')) . ')') . '
                  ORDER BY g.product_id, g.sort_order, g.id, o.sort_order, o.id'
            );
            $stmt->execute(array_merge([$this->vendorId], $ids === null ? [] : array_keys($products)));
            $groups = [];
            foreach ($stmt->fetchAll() as $r) {
                $pid = (int) $r['product_id'];
                if (!isset($products[$pid])) {
                    continue;
                }
                $gid = (int) $r['group_id'];
                $groups[$pid][$gid] ??= [
                    'id' => $gid, 'code' => $r['group_code'], 'name' => $r['group_name'],
                    'type' => $r['type'], 'required' => (int) $r['is_required'] === 1, 'options' => [],
                ];
                $groups[$pid][$gid]['options'][] = [
                    'id' => (int) $r['option_id'], 'code' => $r['option_code'],
                    'label' => $r['label'], 'price_delta' => $r['price_delta'],
                ];
            }
            foreach ($groups as $pid => $list) {
                $products[$pid]['variations'] = array_values($list);
            }
        }

        if ($ids === null) {
            return array_values($products);
        }
        $ordered = [];
        foreach ($ids as $id) {
            if (isset($products[$id])) {
                $ordered[] = $products[$id];
            }
        }
        return $ordered;
    }

    // Gambar hanya dari folder vendor sendiri (PELAN.md 3.7, 11)
    private function imageUrl(?string $path): ?string
    {
        if ($path === null || $path === '' || !str_starts_with($path, "uploads/products/{$this->vendorId}/")) {
            return null;
        }
        return is_file(APP_ROOT . '/' . $path) ? '../' . $path : null;
    }
}
