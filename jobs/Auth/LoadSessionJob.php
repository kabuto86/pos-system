<?php
// Sahkan semula sesi pada SETIAP permintaan (PELAN.md 4.3, 13):
//   - pengguna masih wujud, aktif, dan masih milik vendor yang sama
//   - status langganan (admin digantung -> restricted; kakitangan -> keluar)
//   - sesi PIN: peranti masih berdaftar dan masih terminal yang sama.
//     Admin membatalkan peranti -> sesi kakitangan di peranti itu terus mati.
//
// Input datang dari sesi pelayan dan kuki peranti, bukan dari borang.

namespace Auth;

use Database;

class LoadSessionJob
{
    public function handle(int $userId, ?int $vendorId, string $method, ?int $terminalId, ?string $deviceToken): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, vendor_id, outlet_id, full_name, role, language, locked_until
               FROM users
              WHERE id = ? AND vendor_id <=> ? AND is_active = 1
              LIMIT 1'
        );
        $stmt->execute([$userId, $vendorId]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        $user['id'] = (int) $user['id'];
        $user['vendor_id'] = $user['vendor_id'] === null ? null : (int) $user['vendor_id'];
        $user['method'] = $method;
        $user['restricted'] = false;
        $user['terminal_id'] = null;
        $user['terminal'] = null;

        if ($user['role'] === 'superadmin') {
            $user['outlet_id'] = null;
            return $user;
        }

        if (!(new CheckSubscriptionJob($user['vendor_id']))->handle()['allowed']) {
            if ($user['role'] !== 'admin') {
                return null;
            }
            $user['restricted'] = true;
        }

        if ($method === 'pin') {
            $terminal = (new ResolveDeviceJob())->handle($deviceToken);
            if ($terminal === null
                || (int) $terminal['id'] !== $terminalId
                || (int) $terminal['vendor_id'] !== $user['vendor_id']
                || (int) $terminal['outlet_id'] !== (int) $user['outlet_id']
                || ($user['locked_until'] !== null && strtotime($user['locked_until']) > time())) {
                return null;
            }
            $user['terminal_id'] = (int) $terminal['id'];
            $user['terminal'] = $terminal;
            $user['outlet_id'] = (int) $terminal['outlet_id'];
        } elseif ($method === 'password') {
            $user['outlet_id'] = null; // admin: kedai dipilih dalam sesi (pemilih kedai)
        } else {
            return null;
        }
        return $user;
    }
}
