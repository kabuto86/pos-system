<?php
// Peranti (kaunter / waiter / dapur) satu kedai, dengan status pendaftaran
// dan syif terbuka. outlet_id disahkan milik vendor dahulu (PELAN.md 3.8).

namespace Terminal;

use Database;
use Outlet\ValidateOutletJob;

class ListTerminalsJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $outletId): array
    {
        (new ValidateOutletJob($this->vendorId))->handle($outletId);
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.code, t.name, t.type, t.registered_at, t.last_seen_at,
                    t.device_token_hash IS NOT NULL AS registered,
                    (SELECT COUNT(*) FROM shifts s
                      WHERE s.vendor_id = t.vendor_id AND s.terminal_id = t.id AND s.status = \'open\') AS open_shift
               FROM terminals t
              WHERE t.vendor_id = ? AND t.outlet_id = ? AND t.is_active = 1
              ORDER BY t.type, t.code'
        );
        $stmt->execute([$this->vendorId, $outletId]);
        return array_map(function (array $t): array {
            $t['id'] = (int) $t['id'];
            $t['registered'] = (bool) $t['registered'];
            $t['open_shift'] = (bool) $t['open_shift'];
            return $t;
        }, $stmt->fetchAll());
    }
}
