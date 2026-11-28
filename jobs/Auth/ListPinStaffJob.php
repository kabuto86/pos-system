<?php
// Senarai nama kakitangan pada skrin PIN (PELAN.md 4.1, 4.2).
// Hanya kakitangan kedai peranti ini, peranan yang sepadan dengan jenis peranti.
// Tiada e-mel dan tiada penomboran: tekan nama, kemudian PIN.

namespace Auth;

use Database;
use Module;

class ListPinStaffJob
{
    public function __construct(private int $vendorId, private int $outletId) {}

    public function handle(string $terminalType): array
    {
        $role = TerminalRole::for($terminalType);
        if ($role === null || ($role === 'waiter' && !Module::enabled($this->vendorId, 'waiter_app'))) {
            return [];
        }
        $stmt = Database::connection()->prepare(
            'SELECT id, full_name, role, locked_until
               FROM users
              WHERE vendor_id = ? AND outlet_id = ? AND role = ?
                AND is_active = 1 AND pin_hash IS NOT NULL
              ORDER BY full_name'
        );
        $stmt->execute([$this->vendorId, $this->outletId, $role]);

        return array_map(fn (array $u) => [
            'id'        => (int) $u['id'],
            'full_name' => $u['full_name'],
            'role'      => $u['role'],
            'locked'    => $u['locked_until'] !== null && strtotime($u['locked_until']) > time(),
        ], $stmt->fetchAll());
    }
}
