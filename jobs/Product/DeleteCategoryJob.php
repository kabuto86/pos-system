<?php
// Hanya kategori KOSONG boleh dipadam (mockup admin/categories). Produk tidak
// aktif juga dikira — products.category_id merujuk kategori ini.

namespace Product;

use Database;
use JobException;
use PDO;

class DeleteCategoryJob
{
    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(int $categoryId): array
    {
        return Database::transaction(function (PDO $db) use ($categoryId): array {
            $stmt = $db->prepare('SELECT id, name FROM categories WHERE id = ? AND vendor_id = ? FOR UPDATE');
            $stmt->execute([$categoryId, $this->vendorId]);
            $category = $stmt->fetch();
            if (!$category) {
                throw JobException::notFound();
            }
            $stmt = $db->prepare('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND category_id = ?');
            $stmt->execute([$this->vendorId, $categoryId]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                throw new JobException(t('category.not_empty', ['count' => $count]), 409);
            }
            $db->prepare('DELETE FROM categories WHERE id = ? AND vendor_id = ?')->execute([$categoryId, $this->vendorId]);
            $db->prepare(
                "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id, detail_json)
                 VALUES (?, ?, 'category.delete', 'category', ?, ?)"
            )->execute([$this->vendorId, $this->userId ?: null, $categoryId, json_encode(['name' => $category['name']], JSON_UNESCAPED_UNICODE)]);
            return ['id' => $categoryId];
        });
    }
}
