<?php
// Tambah satu baris ke pesanan terbuka. Baris datang dari CalculateCartJob
// (harga dikira pelayan), tidak pernah terus dari pelayar.
// Stok ditolak BILA PESANAN DIBUAT, bukan bila dibayar (PELAN.md 14.5).
// Nama, ikon, harga & pilihan disalin masuk sebagai gambaran (6.C).

namespace Order;

use Database;
use JobException;
use Stock\DeductStockJob;

class AddOrderItemJob
{
    public function __construct(
        private int $vendorId,
        private int $outletId,
        private ?int $userId
    ) {}

    public function handle(int $orderId, array $line): int
    {
        return Database::transaction(function (\PDO $db) use ($orderId, $line) {
            $stmt = $db->prepare(
                "SELECT id FROM orders
                  WHERE id = ? AND vendor_id = ? AND outlet_id = ? AND status = 'open'
                  FOR UPDATE"
            );
            $stmt->execute([$orderId, $this->vendorId, $this->outletId]);
            if (!$stmt->fetch()) {
                throw JobException::notFound();
            }

            $db->prepare(
                "INSERT INTO order_items (vendor_id, order_id, product_id, product_name, icon, base_price, unit_price,
                    variant_label, qty, line_total, status, note, added_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ordered', ?, ?)"
            )->execute([
                $this->vendorId, $orderId, $line['product_id'], $line['product_name'], $line['icon'],
                $line['base_price'], $line['unit_price'], $line['variant_label'], $line['qty'],
                $line['line_total'], $line['note'], $this->userId,
            ]);
            $itemId = (int) $db->lastInsertId();

            $option = $db->prepare(
                'INSERT INTO order_item_options (vendor_id, order_item_id, group_name, option_label, price_delta)
                 VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($line['options'] as $o) {
                $option->execute([$this->vendorId, $itemId, $o['group_name'], $o['option_label'], $o['price_delta']]);
            }

            (new DeductStockJob($this->vendorId, $this->outletId, $this->userId))
                ->handle((int) $line['product_id'], (float) $line['qty'], $orderId);

            return $itemId;
        });
    }
}
