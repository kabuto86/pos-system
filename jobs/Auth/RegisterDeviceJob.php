<?php
// Daftar peranti ini ke satu kedai (PELAN.md 4.3). Dibuat SEKALI oleh admin.
//
// Sama ada ikat peranti sedia ada ($terminalId), atau cipta peranti baharu
// ($name + $type). Token rawak 256-bit dipulangkan untuk kuki; pangkalan data
// simpan SHA-256 sahaja. Daftar semula peranti yang sama -> token lama mati.

namespace Auth;

use Database;
use Device;
use JobException;
use Module;
use Outlet\ValidateOutletJob;
use Terminal\SaveTerminalJob;

class RegisterDeviceJob
{
    public function __construct(private int $vendorId, private int $adminUserId) {}

    // ['token' => mentah untuk kuki, 'terminal' => [...]]
    public function handle(int $outletId, ?int $terminalId, string $name = '', string $type = 'cashier'): array
    {
        $outlet = (new ValidateOutletJob($this->vendorId))->handle($outletId);

        if ($terminalId === null) {
            $terminalId = (new SaveTerminalJob($this->vendorId))->handle($outletId, $name, $type)['id'];
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, outlet_id, code, name, type FROM terminals
              WHERE id = ? AND vendor_id = ? AND outlet_id = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$terminalId, $this->vendorId, $outletId]);
        $terminal = $stmt->fetch();
        if (!$terminal) {
            throw JobException::notFound();
        }
        if (!Module::enabled($this->vendorId, SaveTerminalJob::MODULE_FOR_TYPE[$terminal['type']])) {
            throw JobException::forbidden(t('error.module_unavailable'));
        }

        $token = Device::newToken();
        Database::connection()->prepare(
            'UPDATE terminals
                SET device_token_hash = ?, registered_at = NOW(), registered_by = ?
              WHERE id = ? AND vendor_id = ?'
        )->execute([Device::hash($token), $this->adminUserId, $terminal['id'], $this->vendorId]);

        $terminal['id'] = (int) $terminal['id'];
        $terminal['outlet_name'] = $outlet['name'];
        return ['token' => $token, 'terminal' => $terminal];
    }
}
