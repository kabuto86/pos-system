<?php
// Imbas barcode (PELAN.md 10). Pengimbas USB menaip digit + Enter seperti
// papan kekunci; skrin juruwang menghantar teks itu ke sini.
//
// Barcode unik PER VENDOR, bukan global (3.5): KEDAI01 dan KEDAI02 boleh ada
// barcode yang sama, dan setiap vendor hanya jumpa produknya sendiri. Produk
// yang tiada / tidak aktif / tidak tersedia di kedai ini = 404 yang sama.
// Produk bervariasi dipulangkan dengan `variations` — pelayar MESTI buka modal.

namespace Product;

use Database;
use JobException;

class FindByBarcodeJob
{
    public const MAX_LENGTH = 64; // products.barcode VARCHAR(64)

    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, mixed $code): array
    {
        $code = is_string($code) ? trim($code) : '';
        if ($code === '' || mb_strlen($code) > self::MAX_LENGTH) {
            throw new JobException(t('error.validation'), 422, ['code' => t('scan.invalid')]);
        }

        $stmt = Database::connection()->prepare(
            'SELECT p.id
               FROM products p
               JOIN product_outlets po
                 ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
              WHERE p.vendor_id = ? AND p.barcode = ? AND p.is_active = 1 AND po.is_available = 1
              LIMIT 1'
        );
        $stmt->execute([$outletId, $this->vendorId, $code]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new JobException(t('scan.not_found', ['code' => $code]), 404);
        }

        $products = (new ListProductsJob($this->vendorId))->products($outletId, [(int) $id]);
        if (!$products) {
            throw new JobException(t('scan.not_found', ['code' => $code]), 404);
        }
        return ['product' => $products[0]];
    }
}
