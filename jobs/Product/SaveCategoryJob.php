<?php
// Cipta / namakan semula / aktif-nyahaktif kategori. Nama unik per vendor
// (UNIQUE(vendor_id, name)) — nama berulang jadi mesej medan, bukan 1062.
// Kategori tidak aktif disorok dari skrin juruwang dan produknya tidak boleh
// dijual sehingga diaktifkan semula (ListProductsJob / CalculateCartJob).

namespace Product;

use Database;
use JobException;
use PDO;
use PDOException;
use Validator;

class SaveCategoryJob
{
    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(?int $categoryId, array $data): array
    {
        $name = is_scalar($data['name'] ?? null) ? trim((string) $data['name']) : '';
        $errors = Validator::check(['name' => $name], ['name' => 'required|max:100']);
        if ($errors) {
            throw new JobException(t('error.validation'), 422, $errors);
        }
        $active = !array_key_exists('is_active', $data) || !empty($data['is_active']) ? 1 : 0;

        $db = Database::connection();
        if ($categoryId !== null) {
            $stmt = $db->prepare('SELECT id FROM categories WHERE id = ? AND vendor_id = ?');
            $stmt->execute([$categoryId, $this->vendorId]);
            if ($stmt->fetchColumn() === false) {
                throw JobException::notFound();
            }
        }
        $stmt = $db->prepare('SELECT id FROM categories WHERE vendor_id = ? AND name = ? AND id <> ?');
        $stmt->execute([$this->vendorId, $name, $categoryId ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            throw new JobException(t('error.validation'), 422, ['name' => t('category.name_taken')]);
        }

        try {
            $id = Database::transaction(function (PDO $db) use ($categoryId, $name, $active): int {
                if ($categoryId === null) {
                    $stmt = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories WHERE vendor_id = ?');
                    $stmt->execute([$this->vendorId]);
                    $db->prepare('INSERT INTO categories (vendor_id, name, sort_order, is_active) VALUES (?, ?, ?, ?)')
                       ->execute([$this->vendorId, $name, min((int) $stmt->fetchColumn(), 32767), $active]);
                    $id = (int) $db->lastInsertId();
                } else {
                    $db->prepare('UPDATE categories SET name = ?, is_active = ? WHERE id = ? AND vendor_id = ?')
                       ->execute([$name, $active, $categoryId, $this->vendorId]);
                    $id = $categoryId;
                }
                $db->prepare(
                    "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id, detail_json)
                     VALUES (?, ?, ?, 'category', ?, ?)"
                )->execute([$this->vendorId, $this->userId ?: null, $categoryId === null ? 'category.create' : 'category.update', $id,
                            json_encode(['name' => $name, 'is_active' => $active], JSON_UNESCAPED_UNICODE)]);
                return $id;
            });
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new JobException(t('error.validation'), 422, ['name' => t('category.name_taken')]);
            }
            throw $e;
        }
        return ['id' => $id];
    }
}
