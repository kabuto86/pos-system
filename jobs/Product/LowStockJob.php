<?php
// Amaran stok rendah satu kedai (Fasa 6). Ambang = product_outlets.min_stock
// kedai itu, BUKAN nombor tetap (PELAN.md 6.B: setiap kedai ada kadar jualan
// berbeza). Hanya produk aktif yang dijual di kedai ini.
//
//   rendah : min_stock > 0 dan stok <= min_stock
//   habis  : stok <= 0 (walaupun min_stock 0)

namespace Product;

use Database;

class LowStockJob
{
    // Syarat dikongsi dengan senarai produk admin (tapis "Stok rendah") supaya angka sama.
    public const CONDITION = '(po.stock <= 0 OR (po.min_stock > 0 AND po.stock <= po.min_stock))';

    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, int $limit = 5): array
    {
        $db = Database::connection();
        $from = 'FROM products p
                 JOIN product_outlets po ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
                WHERE p.vendor_id = ? AND p.is_active = 1 AND po.is_available = 1 AND ' . self::CONDITION;

        $stmt = $db->prepare("SELECT COUNT(*) {$from}");
        $stmt->execute([$outletId, $this->vendorId]);
        $count = (int) $stmt->fetchColumn();

        // Paling mendesak dahulu: habis, kemudian nisbah stok/minimum terkecil.
        $stmt = $db->prepare(
            "SELECT p.id, p.name, p.unit, po.stock, po.min_stock {$from}
             ORDER BY po.stock > 0, po.stock / NULLIF(po.min_stock, 0), p.name
             LIMIT " . max(1, min($limit, 100))
        );
        $stmt->execute([$outletId, $this->vendorId]);
        $items = array_map(fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => $r['name'], 'unit' => $r['unit'],
            'stock' => $r['stock'], 'min_stock' => $r['min_stock'], 'out' => (float) $r['stock'] <= 0,
        ], $stmt->fetchAll());

        return ['count' => $count, 'items' => $items];
    }
}
