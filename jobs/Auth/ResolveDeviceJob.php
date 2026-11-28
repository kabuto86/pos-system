<?php
// Cari peranti berdaftar dari token kuki (PELAN.md 4.3).
//
// Seperti halaman awam (3.9): vendor TIDAK dihantar oleh pelayar. Pelayan
// mencarinya dari hash token yang disimpan dalam pangkalan data kita sendiri.
// Token yang dibatalkan admin (hash NULL) terus tidak dijumpai.

namespace Auth;

use Database;
use Device;

class ResolveDeviceJob
{
    public function handle(?string $token): ?array
    {
        if ($token === null) {
            return null;
        }
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.vendor_id, t.outlet_id, t.code, t.name, t.type, t.receipt_prefix,
                    o.name AS outlet_name, v.name AS vendor_name, v.business_type
               FROM terminals t
               JOIN outlets o ON o.id = t.outlet_id AND o.vendor_id = t.vendor_id
               JOIN vendors v ON v.id = t.vendor_id
              WHERE t.device_token_hash = ? AND t.is_active = 1 AND o.is_active = 1
              LIMIT 1'
        );
        $stmt->execute([Device::hash($token)]);
        $terminal = $stmt->fetch();
        if (!$terminal) {
            return null;
        }

        Database::connection()
            ->prepare('UPDATE terminals SET last_seen_at = NOW() WHERE id = ? AND vendor_id = ?')
            ->execute([$terminal['id'], $terminal['vendor_id']]);
        return $terminal;
    }
}
