<?php
// Syif terbuka pada satu kaunter, atau null. Turut memulangkan wang permulaan
// syif terakhir kaunter itu untuk butang "Sama seperti semalam".

namespace Shift;

use Database;

class CurrentShiftJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $terminalId): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT s.id, s.outlet_id, s.terminal_id, s.user_id, s.business_day, s.opened_at,
                    s.opening_float, u.full_name AS opened_by
               FROM shifts s JOIN users u ON u.id = s.user_id AND u.vendor_id = s.vendor_id
              WHERE s.vendor_id = ? AND s.terminal_id = ? AND s.status = 'open'
              ORDER BY s.id DESC LIMIT 1"
        );
        $stmt->execute([$this->vendorId, $terminalId]);
        $shift = $stmt->fetch() ?: null;

        $stmt = $db->prepare(
            "SELECT opening_float FROM shifts
              WHERE vendor_id = ? AND terminal_id = ? AND status = 'closed'
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$this->vendorId, $terminalId]);
        $last = $stmt->fetchColumn();

        if ($shift) {
            $shift['id'] = (int) $shift['id'];
        }
        return ['shift' => $shift, 'last_float' => $last === false ? null : $last];
    }
}
