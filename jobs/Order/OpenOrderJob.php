<?php
// Buka satu pesanan. Semua jualan lalui `orders`, termasuk kaunter runcit
// (PELAN.md 7.1): pesanan kaunter dibuka dan ditutup dalam permintaan yang sama.
//
// order_no 4 digit, unik per kedai per hari perniagaan (UNIQUE outlet_id,
// business_day, order_no). Baris `outlets` dikunci FOR UPDATE supaya dua
// kaunter serentak tidak mendapat nombor yang sama. MAX() juga bacaan berkunci
// (FOR UPDATE): bacaan biasa dalam REPEATABLE READ memakai snapshot yang
// diambil SEBELUM menunggu kunci, lalu memulangkan nombor yang sudah diguna.

namespace Order;

use BusinessDay;
use Database;
use JobException;

class OpenOrderJob
{
    public function __construct(
        private int $vendorId,
        private int $outletId,
        private ?int $terminalId,
        private ?int $userId
    ) {}

    public function handle(string $orderType = 'counter', ?string $note = null): array
    {
        if (!in_array($orderType, ['counter', 'dine_in', 'takeaway', 'pickup'], true)) {
            throw new JobException(t('error.validation'), 422, ['order_type' => t('validation.in')]);
        }

        return Database::transaction(function (\PDO $db) use ($orderType, $note) {
            $stmt = $db->prepare('SELECT id FROM outlets WHERE id = ? AND vendor_id = ? AND is_active = 1 FOR UPDATE');
            $stmt->execute([$this->outletId, $this->vendorId]);
            if (!$stmt->fetch()) {
                throw JobException::notFound();
            }

            $day = BusinessDay::current($this->vendorId, $this->outletId);
            $stmt = $db->prepare(
                'SELECT COALESCE(MAX(CAST(order_no AS UNSIGNED)), 0) FROM orders
                  WHERE vendor_id = ? AND outlet_id = ? AND business_day = ?
                  FOR UPDATE'
            );
            $stmt->execute([$this->vendorId, $this->outletId, $day]);
            $orderNo = sprintf('%04d', (int) $stmt->fetchColumn() + 1);

            $db->prepare(
                "INSERT INTO orders (vendor_id, outlet_id, order_no, business_day, order_type, status, source,
                    opened_by, terminal_id, note)
                 VALUES (?, ?, ?, ?, ?, 'open', 'staff', ?, ?, ?)"
            )->execute([$this->vendorId, $this->outletId, $orderNo, $day, $orderType, $this->userId, $this->terminalId, $note]);

            return ['id' => (int) $db->lastInsertId(), 'order_no' => $orderNo, 'business_day' => $day, 'order_type' => $orderType];
        });
    }
}
