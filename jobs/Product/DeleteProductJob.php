<?php
// "Nyahaktif & arkib" (mockup admin/product-edit). Produk TIDAK dipadam:
// transaction_items, stock_movements & order_items merujuknya, dan laporan
// lama mesti kekal. Produk tidak aktif hilang dari skrin juruwang di semua
// kedai. Aktifkan semula melalui borang (suis Aktif).

namespace Product;

use Database;
use JobException;
use PDO;

class DeleteProductJob
{
    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(int $productId): array
    {
        return Database::transaction(function (PDO $db) use ($productId): array {
            $stmt = $db->prepare('SELECT id, name FROM products WHERE id = ? AND vendor_id = ? FOR UPDATE');
            $stmt->execute([$productId, $this->vendorId]);
            $product = $stmt->fetch();
            if (!$product) {
                throw JobException::notFound();
            }
            $db->prepare('UPDATE products SET is_active = 0, updated_at = NOW() WHERE id = ? AND vendor_id = ?')
               ->execute([$productId, $this->vendorId]);
            $db->prepare(
                "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id, detail_json)
                 VALUES (?, ?, 'product.archive', 'product', ?, ?)"
            )->execute([$this->vendorId, $this->userId ?: null, $productId, json_encode(['name' => $product['name']], JSON_UNESCAPED_UNICODE)]);
            return ['id' => $productId, 'is_active' => false];
        });
    }
}
