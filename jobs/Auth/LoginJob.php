<?php
// Log masuk e-mel + kata laluan — superadmin dan admin/tauke SAHAJA (PELAN.md 4.1).
// Juruwang & waiter guna PinLoginJob pada peranti berdaftar.
//
// vendor_id diambil dari baris pengguna, bukan dari borang (3.1).
// Mesej yang SAMA untuk e-mel tidak wujud dan kata laluan salah (4.5).

namespace Auth;

use Database;
use JobException;
use Outlet\ListOutletsJob;
use Password;

class LoginJob
{
    // Hash palsu supaya e-mel tidak wujud mengambil masa yang sama (tiada bocoran masa)
    private const DUMMY_HASH = '$argon2id$v=19$m=19456,t=2,p=1$NGxYekRFMTNzcFBoOGkvSw$rqx31k4QddmyO+OLB/Gvi/koIQBlJtIiVj6rweUsVXs';

    public function __construct(private ThrottleJob $throttle) {}

    // ['user' => baris, 'restricted' => bool, 'outlets' => [...]]
    public function handle(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || $password === '') {
            throw new JobException(t('auth.invalid_credentials'), 401);
        }

        $stmt = Database::connection()->prepare(
            "SELECT id, vendor_id, email, password_hash, full_name, role, language,
                    failed_attempts, locked_until
               FROM users
              WHERE email = ? AND is_active = 1 AND role IN ('superadmin', 'admin')
              LIMIT 1"
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch() ?: null;

        // Kunci disemak dahulu: cubaan ke-7 ditolak walaupun kata laluan betul
        $minutes = $this->throttle->lockedMinutes($user, $email);
        if ($minutes > 0) {
            $this->throttle->record($user, $email, false);
            throw new JobException(t('auth.account_locked', ['minutes' => $minutes]), 429);
        }

        $valid = Password::verify($password, $user['password_hash'] ?? self::DUMMY_HASH) && $user !== null;
        if (!$valid) {
            $this->throttle->record($user, $email, false);
            throw new JobException(t('auth.invalid_credentials'), 401);
        }

        $this->throttle->record($user, $email, true);

        // Parameter Argon2id dinaikkan kemudian -> hash lama dinaik taraf senyap (4.5)
        if (Password::needsRehash($user['password_hash'])) {
            Database::connection()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([Password::hash($password), $user['id']]);
        }
        unset($user['password_hash']);

        if ($user['role'] === 'superadmin') {
            return ['user' => $user, 'restricted' => false, 'outlets' => []];
        }

        // Langganan disemak SELEPAS pengesahan (4.5). Admin vendor digantung
        // masih boleh masuk, tetapi hanya untuk melihat mesej langganan.
        $vendorId = (int) $user['vendor_id'];
        $subscription = (new CheckSubscriptionJob($vendorId))->handle();
        $restricted = !$subscription['allowed'];

        return [
            'user'       => $user,
            'restricted' => $restricted,
            'outlets'    => $restricted ? [] : (new ListOutletsJob($vendorId))->handle(),
        ];
    }
}
