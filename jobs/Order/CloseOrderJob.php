<?php
// Tutup pesanan selepas dibayar penuh: setiap baris paid_qty = qty, status paid.
// Untuk kaunter, dipanggil dalam DB transaction yang sama dengan
// CreateTransactionJob (PELAN.md 7.1, 14.7).

namespace Order;

use Database;
use JobException;

class CloseOrderJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $orderId): void
    {
        Database::transaction(function (\PDO $db) use ($orderId) {
            $stmt = $db->prepare(
                "SELECT id FROM orders WHERE id = ? AND vendor_id = ? AND status IN ('open', 'billed') FOR UPDATE"
            );
            $stmt->execute([$orderId, $this->vendorId]);
            if (!$stmt->fetch()) {
                throw JobException::notFound();
            }
            $db->prepare(
                "UPDATE order_items SET paid_qty = qty, status = 'served'
                  WHERE order_id = ? AND vendor_id = ? AND status <> 'cancelled'"
            )->execute([$orderId, $this->vendorId]);
            $db->prepare(
                "UPDATE orders SET status = 'paid', closed_at = NOW() WHERE id = ? AND vendor_id = ?"
            )->execute([$orderId, $this->vendorId]);
        });
    }
}
