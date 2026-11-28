<?php
// Status langganan vendor (PELAN.md 4.5, 9). Dipanggil SELEPAS pengesahan
// kata laluan / PIN (supaya penyerang tidak dapat mengenal pasti vendor yang
// wujud), dan pada setiap permintaan melalui LoadSessionJob.
//
// Ditolak: vendor suspended/cancelled, tiada langganan, langganan cancelled,
// atau percubaan yang sudah tamat. past_due masih dibenarkan (tempoh tangguh).

namespace Auth;

use Database;

class CheckSubscriptionJob
{
    public function __construct(private int $vendorId) {}

    // ['allowed' => bool, 'vendor_status' => ..., 'subscription_status' => ...]
    public function handle(): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT v.status AS vendor_status, s.status AS subscription_status, s.trial_ends_at
               FROM vendors v
               LEFT JOIN subscriptions s
                      ON s.vendor_id = v.id
                     AND s.id = (SELECT MAX(id) FROM subscriptions WHERE vendor_id = v.id)
              WHERE v.id = ?'
        );
        $stmt->execute([$this->vendorId]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['allowed' => false, 'vendor_status' => null, 'subscription_status' => null];
        }

        $allowed = !in_array($row['vendor_status'], ['suspended', 'cancelled'], true)
            && $row['subscription_status'] !== null
            && $row['subscription_status'] !== 'cancelled'
            && !($row['subscription_status'] === 'trial'
                 && $row['trial_ends_at'] !== null
                 && strtotime($row['trial_ends_at']) < time());

        return [
            'allowed'             => $allowed,
            'vendor_status'       => $row['vendor_status'],
            'subscription_status' => $row['subscription_status'],
        ];
    }
}
