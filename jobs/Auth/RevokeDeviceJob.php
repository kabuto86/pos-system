<?php
// Batalkan pendaftaran peranti dari jauh (PELAN.md 4.3): tablet hilang,
// pekerja berhenti. Hash token dipadam, jadi kuki pada peranti itu tidak lagi
// dijumpai dan sesi PIN yang sedang aktif di situ mati pada permintaan seterusnya.

namespace Auth;

use Database;
use JobException;

class RevokeDeviceJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $terminalId): array
    {
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id, name FROM terminals WHERE id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$terminalId, $this->vendorId]);
        $terminal = $stmt->fetch();
        if (!$terminal) {
            throw JobException::notFound();
        }

        $db->prepare(
            'UPDATE terminals SET device_token_hash = NULL, registered_at = NULL, registered_by = NULL
              WHERE id = ? AND vendor_id = ?'
        )->execute([$terminalId, $this->vendorId]);

        return ['id' => (int) $terminal['id'], 'name' => $terminal['name']];
    }
}
