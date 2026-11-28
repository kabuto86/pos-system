<?php
// Maklumat ringkas vendor sesi untuk bar atas dan mesej langganan.

namespace Vendor;

use Database;
use JobException;

class GetVendorJob
{
    public function __construct(private int $vendorId) {}

    public function handle(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT v.id, v.code, v.name, v.business_type, v.status,
                    s.status AS subscription_status, s.trial_ends_at, p.name AS plan_name
               FROM vendors v
               LEFT JOIN subscriptions s
                      ON s.vendor_id = v.id
                     AND s.id = (SELECT MAX(id) FROM subscriptions WHERE vendor_id = v.id)
               LEFT JOIN plans p ON p.id = s.plan_id
              WHERE v.id = ?'
        );
        $stmt->execute([$this->vendorId]);
        $vendor = $stmt->fetch();
        if (!$vendor) {
            throw JobException::notFound();
        }
        return $vendor;
    }
}
