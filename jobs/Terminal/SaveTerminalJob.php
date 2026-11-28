<?php
// Cipta peranti baharu dalam satu kedai: kaunter, waiter atau dapur.
// Peranti waiter perlukan modul waiter_app, dapur perlukan kitchen (PELAN.md 9.4).
// Had max_terminals_per_outlet pelan dikuatkuasakan di sini.

namespace Terminal;

use Database;
use JobException;
use Module;
use Outlet\ValidateOutletJob;

class SaveTerminalJob
{
    public const MODULE_FOR_TYPE = ['cashier' => 'pos', 'waiter' => 'waiter_app', 'kitchen' => 'kitchen'];
    private const PREFIX = ['cashier' => 'K', 'waiter' => 'W', 'kitchen' => 'D'];

    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, string $name, string $type): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new JobException(t('error.validation'), 422, ['name' => t('validation.required')]);
        }
        if (!isset(self::MODULE_FOR_TYPE[$type])) {
            throw new JobException(t('error.validation'), 422, ['type' => t('validation.in')]);
        }
        if (!Module::enabled($this->vendorId, self::MODULE_FOR_TYPE[$type])) {
            throw JobException::forbidden(t('error.module_unavailable'));
        }
        (new ValidateOutletJob($this->vendorId))->handle($outletId);

        $db = Database::connection();
        $db->beginTransaction();
        try {
            // Kunci baris kedai supaya dua pendaftaran serentak tidak melepasi had
            $db->prepare('SELECT id FROM outlets WHERE id = ? AND vendor_id = ? FOR UPDATE')
               ->execute([$outletId, $this->vendorId]);

            $stmt = $db->prepare(
                'SELECT p.max_terminals_per_outlet
                   FROM subscriptions s JOIN plans p ON p.id = s.plan_id
                  WHERE s.vendor_id = ? ORDER BY s.id DESC LIMIT 1'
            );
            $stmt->execute([$this->vendorId]);
            $max = (int) $stmt->fetchColumn();

            $stmt = $db->prepare(
                "SELECT COUNT(*) FROM terminals WHERE vendor_id = ? AND outlet_id = ? AND is_active = 1 AND type <> 'kitchen'"
            );
            $stmt->execute([$this->vendorId, $outletId]);
            if ($type !== 'kitchen' && (int) $stmt->fetchColumn() >= $max) {
                throw new JobException(t('device.limit_reached', ['max' => $max]), 422);
            }

            // Kod seterusnya untuk jenis ini: K1, K2 ... unik per kedai (3.5)
            $prefix = self::PREFIX[$type];
            $stmt = $db->prepare('SELECT code FROM terminals WHERE vendor_id = ? AND outlet_id = ? AND code LIKE ?');
            $stmt->execute([$this->vendorId, $outletId, $prefix . '%']);
            $next = 1;
            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $code) {
                $next = max($next, (int) substr($code, 1) + 1);
            }
            $code = $prefix . $next;

            $db->prepare(
                'INSERT INTO terminals (vendor_id, outlet_id, code, name, type, receipt_prefix, auto_print, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, 0, 1)'
            )->execute([$this->vendorId, $outletId, $code, $name, $type, $code]);
            $id = (int) $db->lastInsertId();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return ['id' => $id, 'code' => $code, 'name' => $name, 'type' => $type];
    }
}
