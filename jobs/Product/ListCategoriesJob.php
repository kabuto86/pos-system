<?php
// Kategori vendor semasa (mockup admin/categories) dengan bilangan produk.
// Susunan di sini = susunan tab di skrin juruwang.

namespace Product;

use Database;

class ListCategoriesJob
{
    public function __construct(private int $vendorId) {}

    public function handle(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.name, c.sort_order, c.is_active,
                    (SELECT COUNT(*) FROM products p WHERE p.vendor_id = c.vendor_id AND p.category_id = c.id) AS product_count
               FROM categories c
              WHERE c.vendor_id = ?
              ORDER BY c.sort_order, c.name, c.id'
        );
        $stmt->execute([$this->vendorId]);
        return array_map(fn (array $c): array => [
            'id' => (int) $c['id'], 'name' => $c['name'], 'sort_order' => (int) $c['sort_order'],
            'is_active' => (int) $c['is_active'] === 1, 'product_count' => (int) $c['product_count'],
        ], $stmt->fetchAll());
    }
}
