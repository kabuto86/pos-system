<?php
// Log masuk nama + PIN untuk juruwang & waiter (PELAN.md 4.1, 4.2).
//
// Hanya berfungsi pada peranti berdaftar: pemanggil memberikan terminal yang
// diperoleh ResolveDeviceJob dari kuki, dan vendor/kedai diambil dari terminal
// itu. 3 PIN salah -> dikunci sehingga admin membukanya.

namespace Auth;

use Database;
use JobException;
use Module;
use Password;

class PinLoginJob
{
    public function __construct(
        private int $vendorId,
        private array $terminal,
        private ThrottleJob $throttle
    ) {}

    public function handle(int $userId, string $pin): array
    {
        $role = TerminalRole::for($this->terminal['type']);
        if ($role === null) {
            throw JobException::forbidden(t('device.no_pin'));
        }
        if (!preg_match('/^\d{4,6}$/', $pin)) {
            throw new JobException(t('auth.pin_format'), 422);
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, vendor_id, outlet_id, full_name, role, language, pin_hash,
                    failed_attempts, locked_until
               FROM users
              WHERE id = ? AND vendor_id = ? AND outlet_id = ? AND role = ?
                AND is_active = 1 AND pin_hash IS NOT NULL
              LIMIT 1'
        );
        $stmt->execute([$userId, $this->vendorId, (int) $this->terminal['outlet_id'], $role]);
        $user = $stmt->fetch();
        if (!$user) {
            throw JobException::notFound();
        }

        // Tanpa modul waiter_app, peranan waiter tidak boleh log masuk (9.4)
        if ($role === 'waiter' && !Module::enabled($this->vendorId, 'waiter_app')) {
            throw JobException::forbidden(t('error.module_unavailable'));
        }

        $identifier = 'pin#' . $user['id'];
        if ($this->throttle->lockedMinutes($user, $identifier) > 0) {
            $this->throttle->record($user, $identifier, false, true);
            throw new JobException(t('auth.pin_locked'), 423);
        }

        if (!Password::verify($pin, $user['pin_hash'])) {
            $failed = $this->throttle->record($user, $identifier, false, true);
            $left = ThrottleJob::PIN_MAX - $failed;
            throw $left > 0
                ? new JobException(t('auth.pin_wrong', ['left' => $left]), 401)
                : new JobException(t('auth.pin_locked'), 423);
        }

        // Langganan disemak selepas pengesahan; kakitangan tidak boleh masuk langsung
        if (!(new CheckSubscriptionJob($this->vendorId))->handle()['allowed']) {
            throw JobException::forbidden(t('auth.subscription_ended'));
        }

        $this->throttle->record($user, $identifier, true, true);
        if (Password::needsRehash($user['pin_hash'])) {
            Database::connection()->prepare('UPDATE users SET pin_hash = ? WHERE id = ? AND vendor_id = ?')
                ->execute([Password::hash($pin), $user['id'], $this->vendorId]);
        }
        unset($user['pin_hash']);
        return $user;
    }
}
