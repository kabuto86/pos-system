<?php
// outlet_id ialah skop PERNIAGAAN: boleh datang dari input, TETAPI mesti
// disahkan milik vendor sesi (PELAN.md 3.8). Setiap endpoint yang menerima
// outlet_id mesti memanggil job ini. Milik vendor lain -> 404, bukan data.

namespace Outlet;

use Database;
use JobException;

class ValidateOutletJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $outletId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, vendor_id, code, name, address
               FROM outlets
              WHERE id = ? AND vendor_id = ? AND is_active = 1
              LIMIT 1'
        );
        $stmt->execute([$outletId, $this->vendorId]);
        $outlet = $stmt->fetch();
        if (!$outlet) {
            throw JobException::notFound();
        }
        $outlet['id'] = (int) $outlet['id'];
        return $outlet;
    }
}
