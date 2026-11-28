<?php
// Had cubaan log masuk (PELAN.md 4.2, 4.5).
//
//   E-mel + kata laluan : 5 gagal -> dikunci 15 minit
//   PIN kakitangan      : 3 gagal -> dikunci sehingga admin membukanya
//
// Setiap cubaan direkod dalam login_attempts bersama IP. Cubaan PIN direkod
// dengan pengecam 'pin#{user_id}' kerana kakitangan PIN tiada e-mel.
// E-mel yang tidak wujud turut dikunci selepas 5 cubaan (dikira dari
// login_attempts) supaya mesej "dikunci" tidak membocorkan akaun mana wujud.

namespace Auth;

use Database;

class ThrottleJob
{
    public const PASSWORD_MAX = 5;
    public const PASSWORD_LOCK_MINUTES = 15;
    public const PIN_MAX = 3;
    // PIN dikunci tanpa tarikh tamat sebenar: hanya admin boleh membukanya.
    public const ADMIN_LOCK = '9999-12-31 23:59:59';

    public function __construct(private string $ip, private string $userAgent = '') {}

    // Minit lagi sebelum boleh cuba semula; 0 = tidak dikunci.
    public function lockedMinutes(?array $user, string $identifier): int
    {
        if ($user !== null) {
            $until = $user['locked_until'] ?? null;
            if ($until === null || strtotime($until) <= time()) {
                return 0;
            }
            return (int) max(1, ceil((strtotime($until) - time()) / 60));
        }

        // Akaun tidak wujud: kira cubaan gagal dalam 15 minit terakhir
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*), MIN(attempted_at) FROM login_attempts
              WHERE email = ? AND success = 0 AND attempted_at > NOW() - INTERVAL ? MINUTE'
        );
        $stmt->execute([$identifier, self::PASSWORD_LOCK_MINUTES]);
        [$count, $first] = $stmt->fetch(\PDO::FETCH_NUM);
        if ((int) $count < self::PASSWORD_MAX) {
            return 0;
        }
        $until = strtotime($first) + self::PASSWORD_LOCK_MINUTES * 60;
        return (int) max(1, ceil(($until - time()) / 60));
    }

    // Pulangkan bilangan gagal berturut-turut selepas cubaan ini.
    public function record(?array $user, string $identifier, bool $success, bool $isPin = false): int
    {
        $db = Database::connection();
        $db->prepare('INSERT INTO login_attempts (email, ip_address, user_agent, success) VALUES (?, ?, ?, ?)')
           ->execute([$identifier, $this->ip, $this->userAgent ?: null, $success ? 1 : 0]);

        if ($user === null) {
            return 0;
        }

        if ($success) {
            $db->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
               ->execute([$user['id']]);
            return 0;
        }

        // Kunci yang sudah tamat: mula kira semula dari 1
        $expired = $user['locked_until'] !== null && strtotime($user['locked_until']) <= time();
        $failed = ($expired ? 0 : (int) $user['failed_attempts']) + 1;
        $max = $isPin ? self::PIN_MAX : self::PASSWORD_MAX;

        $lockedUntil = null;
        if ($failed >= $max) {
            $lockedUntil = $isPin
                ? self::ADMIN_LOCK
                : date('Y-m-d H:i:s', time() + self::PASSWORD_LOCK_MINUTES * 60);
        }
        $db->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?')
           ->execute([min($failed, 255), $lockedUntil, $user['id']]);
        return $failed;
    }
}
