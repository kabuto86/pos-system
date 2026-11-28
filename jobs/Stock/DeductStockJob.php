<?php
// Tolak stok satu produk di satu kedai dan rekod pergerakannya.
// SELECT ... FOR UPDATE: kaunter + waiter boleh memesan item terakhir yang
// sama serentak (PELAN.md 14.3). Yang kedua menunggu, kemudian ditolak.

namespace Stock;

use Database;
use JobException;

class DeductStockJob
{
    public function __construct(
        private int $vendorId,
        private int $outletId,
        private ?int $userId
    ) {}

    public function handle(int $productId, float $qty, ?int $orderId = null): array
    {
        if ($qty <= 0) {
            throw new JobException(t('error.validation'), 422);
        }

        return Database::transaction(function (\PDO $db) use ($productId, $qty, $orderId) {
            $stmt = $db->prepare(
                'SELECT po.stock, p.name
                   FROM product_outlets po
                   JOIN products p ON p.id = po.product_id AND p.vendor_id = po.vendor_id
                  WHERE po.vendor_id = ? AND po.outlet_id = ? AND po.product_id = ?
                  FOR UPDATE'
            );
            $stmt->execute([$this->vendorId, $this->outletId, $productId]);
            $row = $stmt->fetch();
            if (!$row) {
                throw JobException::notFound();
            }

            $stockCents = (int) round((float) $row['stock'] * 100);
            $qtyCents = (int) round($qty * 100);
            if ($qtyCents > $stockCents) {
                throw new JobException(t('stock.insufficient', [
                    'product' => $row['name'],
                    'left'    => rtrim(rtrim(number_format($stockCents / 100, 2, '.', ''), '0'), '.'),
                ]), 409);
            }
            $balance = number_format(($stockCents - $qtyCents) / 100, 2, '.', '');

            $db->prepare(
                'UPDATE product_outlets SET stock = ? WHERE vendor_id = ? AND outlet_id = ? AND product_id = ?'
            )->execute([$balance, $this->vendorId, $this->outletId, $productId]);

            $db->prepare(
                "INSERT INTO stock_movements (vendor_id, outlet_id, product_id, type, qty_change, balance_after,
                    ref_order_id, user_id)
                 VALUES (?, ?, ?, 'sale', ?, ?, ?, ?)"
            )->execute([
                $this->vendorId, $this->outletId, $productId,
                number_format(-$qtyCents / 100, 2, '.', ''), $balance, $orderId, $this->userId,
            ]);

            return ['product_id' => $productId, 'balance' => $balance];
        });
    }
}
