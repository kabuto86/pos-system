<?php
// Kakitangan PIN yang sedang dikunci dalam satu kedai, untuk dibuka admin.

namespace User;

use Database;
use Outlet\ValidateOutletJob;

class ListLockedStaffJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $outletId): array
    {
        (new ValidateOutletJob($this->vendorId))->handle($outletId);
        $stmt = Database::connection()->prepare(
            "SELECT id, full_name, role, locked_until
               FROM users
              WHERE vendor_id = ? AND outlet_id = ? AND role IN ('cashier', 'waiter')
                AND locked_until IS NOT NULL AND locked_until > NOW()
              ORDER BY full_name"
        );
        $stmt->execute([$this->vendorId, $outletId]);
        return $stmt->fetchAll();
    }
}
