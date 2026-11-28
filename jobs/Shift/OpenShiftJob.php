<?php
// Buka syif pada kaunter berdaftar. Satu syif terbuka sahaja setiap kaunter.
// business_day dari BusinessDay, bukan CURDATE() (PELAN.md 7.3).

namespace Shift;

use BusinessDay;
use Database;
use JobException;

class OpenShiftJob
{
    public function __construct(
        private int $vendorId,
        private int $outletId,
        private int $terminalId,
        private int $userId
    ) {}

    public function handle(string $openingFloat): array
    {
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $openingFloat)) {
            throw new JobException(t('error.validation'), 422, ['opening_float' => t('validation.decimal')]);
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            // Kunci baris terminal supaya dua klik serentak tidak membuka dua syif
            $stmt = $db->prepare(
                "SELECT id FROM terminals
                  WHERE id = ? AND vendor_id = ? AND outlet_id = ? AND type = 'cashier' AND is_active = 1
                  FOR UPDATE"
            );
            $stmt->execute([$this->terminalId, $this->vendorId, $this->outletId]);
            if (!$stmt->fetch()) {
                throw JobException::notFound();
            }

            $stmt = $db->prepare("SELECT COUNT(*) FROM shifts WHERE vendor_id = ? AND terminal_id = ? AND status = 'open'");
            $stmt->execute([$this->vendorId, $this->terminalId]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new JobException(t('shift.already_open'), 409);
            }

            $day = BusinessDay::current($this->vendorId, $this->outletId);
            $db->prepare(
                "INSERT INTO shifts (vendor_id, outlet_id, terminal_id, user_id, business_day, opening_float, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'open')"
            )->execute([$this->vendorId, $this->outletId, $this->terminalId, $this->userId, $day, $openingFloat]);
            $id = (int) $db->lastInsertId();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return ['id' => $id, 'business_day' => $day, 'opening_float' => $openingFloat];
    }
}
