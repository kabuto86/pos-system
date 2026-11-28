<?php
// Kaedah bayaran aktif vendor untuk modal bayaran kaunter.
// Endpointnya menolak peranan waiter (PELAN.md 5, 13).

namespace Payment;

use Database;

class ListPaymentMethodsJob
{
    public function __construct(private int $vendorId) {}

    public function handle(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, code, label, icon, needs_cash, note
               FROM payment_methods
              WHERE vendor_id = ? AND is_active = 1
              ORDER BY sort_order, id'
        );
        $stmt->execute([$this->vendorId]);
        return $stmt->fetchAll();
    }
}
