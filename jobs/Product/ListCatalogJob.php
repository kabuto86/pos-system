<?php
// Senarai produk admin (mockup admin/products): katalog VENDOR SEMASA, dengan
// stok & stok minimum kedai yang dipilih. Tapisan: carian nama/barcode/SKU,
// kategori, status (semua / stok rendah / tidak aktif). Berhalaman.
//
//   (new ListCatalogJob($vendorId))->handle($outletId, ['q' => 'gula', 'status' => 'low'], 1)

namespace Product;

use Database;

class ListCatalogJob
{
    public const PER_PAGE = 25;

    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, array $filters = [], int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $db = Database::connection();
        $perPage = max(1, min($perPage, 100));

        $where = ['p.vendor_id = ?'];
        $params = [$outletId, $this->vendorId];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%';
            $where[] = '(p.name LIKE ? OR p.barcode LIKE ? OR p.sku LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $category = (int) ($filters['category_id'] ?? 0);
        if ($category > 0) {
            $where[] = 'p.category_id = ?';
            $params[] = $category;
        }
        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'low') {
            $where[] = 'p.is_active = 1 AND po.is_available = 1 AND ' . LowStockJob::CONDITION;
        } elseif ($status === 'off') {
            $where[] = 'p.is_active = 0';
        }

        $from = 'FROM products p
                 LEFT JOIN product_outlets po ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
                 LEFT JOIN categories c ON c.id = p.category_id AND c.vendor_id = p.vendor_id
                WHERE ' . implode(' AND ', $where);

        $stmt = $db->prepare("SELECT COUNT(*) {$from}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        $stmt = $db->prepare(
            "SELECT p.id, p.name, p.icon, p.image_path, p.unit, p.barcode, p.sku, p.price, p.cost_price,
                    p.is_tax_exempt, p.is_active, c.name AS category_name,
                    po.price_override, po.stock, po.min_stock, po.is_available,
                    (SELECT COUNT(*) FROM variation_groups g WHERE g.vendor_id = p.vendor_id AND g.product_id = p.id) AS group_count
             {$from}
             ORDER BY p.is_active DESC, p.sort_order, p.name, p.id
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage)
        );
        $stmt->execute($params);
        $rows = array_map(fn (array $r): array => $this->row($r), $stmt->fetchAll());

        return [
            'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage,
            'from' => $total === 0 ? 0 : ($page - 1) * $perPage + 1,
            'to' => min($total, $page * $perPage),
        ];
    }

    // Kad ringkasan atas senarai (semua produk vendor; stok ikut kedai dipilih).
    public function summary(int $outletId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(p.is_active = 1), 0) AS active,
                    COALESCE(SUM(p.is_active = 1 AND po.is_available = 1 AND ' . LowStockJob::CONDITION . '), 0) AS low,
                    COALESCE(SUM(p.is_active = 1 AND po.is_available = 1 AND po.stock <= 0), 0) AS out_of_stock,
                    COALESCE(SUM(p.is_active = 1 AND (p.barcode IS NULL OR p.barcode = \'\')), 0) AS no_barcode
               FROM products p
               LEFT JOIN product_outlets po ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
              WHERE p.vendor_id = ?'
        );
        $stmt->execute([$outletId, $this->vendorId]);
        return array_map('intval', $stmt->fetch());
    }

    private function row(array $r): array
    {
        $price = $r['price_override'] ?? $r['price'];
        $margin = null;
        if ($r['cost_price'] !== null && (float) $price > 0) {
            $margin = round(((float) $price - (float) $r['cost_price']) / (float) $price * 100, 1);
        }
        $stock = $r['stock'];
        return [
            'id'            => (int) $r['id'],
            'name'          => $r['name'],
            'icon'          => $r['icon'],
            'image_url'     => ProductImage::url($this->vendorId, $r['image_path']),
            'unit'          => $r['unit'],
            'category_name' => $r['category_name'],
            'barcode'       => $r['barcode'],
            'sku'           => $r['sku'],
            'price'         => $price,
            'overridden'    => $r['price_override'] !== null,
            'cost_price'    => $r['cost_price'],
            'margin'        => $margin,
            'is_tax_exempt' => (int) $r['is_tax_exempt'] === 1,
            'is_active'     => (int) $r['is_active'] === 1,
            'available'     => $r['is_available'] === null || (int) $r['is_available'] === 1,
            'stock'         => $stock,
            'min_stock'     => $r['min_stock'],
            'out'           => $stock !== null && (float) $stock <= 0,
            'low'           => $stock !== null && ((float) $stock <= 0 || ((float) $r['min_stock'] > 0 && (float) $stock <= (float) $r['min_stock'])),
            'group_count'   => (int) $r['group_count'],
        ];
    }
}
