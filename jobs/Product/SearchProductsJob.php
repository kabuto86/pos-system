<?php
// Carian pantas di skrin juruwang: nama / barcode / SKU (Fasa 4).
//
// Hanya produk vendor semasa yang aktif dan tersedia di kedai ini. Produk stok
// habis tetap dipulangkan (dipapar "Habis", tidak boleh dipilih) supaya
// juruwang tahu barang itu wujud. Kad bebas LIKE (% _) dalam teks dilepaskan.
//
// Susunan: barcode/SKU tepat -> nama bermula dengan teks -> lain-lain.

namespace Product;

use Database;
use JobException;

class SearchProductsJob
{
    public const LIMIT = 20;
    public const MAX_LENGTH = 64;

    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, mixed $query): array
    {
        $query = is_string($query) ? trim((string) preg_replace('/\s+/u', ' ', $query)) : '';
        if ($query === '' || mb_strlen($query) > self::MAX_LENGTH) {
            throw new JobException(t('error.validation'), 422, ['q' => t('scan.invalid')]);
        }

        $like = addcslashes($query, '\\%_');
        $stmt = Database::connection()->prepare(
            'SELECT p.id
               FROM products p
               JOIN product_outlets po
                 ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
              WHERE p.vendor_id = ? AND p.is_active = 1 AND po.is_available = 1
                AND (p.name LIKE ? OR p.barcode LIKE ? OR p.sku LIKE ?)
              ORDER BY (p.barcode = ? OR p.sku = ?) DESC, (p.name LIKE ?) DESC, p.name, p.id
              LIMIT ' . (self::LIMIT + 1)
        );
        $stmt->execute([
            $outletId, $this->vendorId,
            '%' . $like . '%', $like . '%', '%' . $like . '%',
            $query, $query, $like . '%',
        ]);
        $ids = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        $more = count($ids) > self::LIMIT;

        return [
            'query'    => $query,
            'products' => (new ListProductsJob($this->vendorId))->products($outletId, array_slice($ids, 0, self::LIMIT)),
            'more'     => $more,
        ];
    }
}
