<?php
// Susun semula kategori (seret di admin/categories). Senarai id mesti SAMA
// dengan set kategori vendor ini — id vendor lain / tertinggal -> 422, tiada
// perubahan separuh jalan.

namespace Product;

use Database;
use JobException;
use PDO;

class ReorderCategoriesJob
{
    public function __construct(private int $vendorId) {}

    public function handle(mixed $ids): array
    {
        $ids = is_array($ids) ? array_map(fn ($v) => filter_var($v, FILTER_VALIDATE_INT), $ids) : [];
        if (!$ids || in_array(false, $ids, true) || count($ids) !== count(array_unique($ids))) {
            throw new JobException(t('category.order_invalid'), 422);
        }
        return Database::transaction(function (PDO $db) use ($ids): array {
            $stmt = $db->prepare('SELECT id FROM categories WHERE vendor_id = ? FOR UPDATE');
            $stmt->execute([$this->vendorId]);
            $own = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $sortedOwn = $own;
            $sortedIds = $ids;
            sort($sortedOwn);
            sort($sortedIds);
            if ($sortedOwn !== $sortedIds) {
                throw new JobException(t('category.order_invalid'), 422);
            }
            $update = $db->prepare('UPDATE categories SET sort_order = ? WHERE id = ? AND vendor_id = ?');
            foreach ($ids as $i => $id) {
                $update->execute([$i + 1, $id, $this->vendorId]);
            }
            return ['ids' => $ids];
        });
    }
}
