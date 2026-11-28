<?php
// Admin membuka kunci PIN / akaun kakitangan vendornya sendiri (PELAN.md 4.2).

namespace User;

use Database;
use JobException;

class UnlockUserJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "UPDATE users SET failed_attempts = 0, locked_until = NULL
              WHERE id = ? AND vendor_id = ? AND role IN ('cashier', 'waiter')"
        );
        $stmt->execute([$userId, $this->vendorId]);

        $check = Database::connection()->prepare(
            "SELECT id, full_name FROM users WHERE id = ? AND vendor_id = ? AND role IN ('cashier', 'waiter')"
        );
        $check->execute([$userId, $this->vendorId]);
        $user = $check->fetch();
        if (!$user) {
            throw JobException::notFound();
        }
        return $user;
    }
}
