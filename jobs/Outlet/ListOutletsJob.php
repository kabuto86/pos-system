<?php
// Kedai aktif milik vendor semasa: untuk pemilih kedai (PELAN.md 4.1).

namespace Outlet;

use Database;

class ListOutletsJob
{
    public function __construct(private int $vendorId) {}

    public function handle(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT o.id, o.code, o.name, o.address,
                    (SELECT COUNT(*) FROM shifts s
                      WHERE s.vendor_id = o.vendor_id AND s.outlet_id = o.id AND s.status = \'open\') AS open_shifts
               FROM outlets o
              WHERE o.vendor_id = ? AND o.is_active = 1
              ORDER BY o.id'
        );
        $stmt->execute([$this->vendorId]);
        return array_map(function (array $o): array {
            $o['id'] = (int) $o['id'];
            $o['open_shifts'] = (int) $o['open_shifts'];
            return $o;
        }, $stmt->fetchAll());
    }
}
