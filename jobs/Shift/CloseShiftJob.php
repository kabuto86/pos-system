<?php
// Tutup syif: kiraan laci dibanding tunai yang sepatutnya. Beza bukan sifar
// -> catatan wajib. Kakitangan mana-mana pada kaunter yang sama boleh menutup
// (serah tugas), tetapi hanya syif kaunter peranti ini.

namespace Shift;

use Database;
use JobException;

class CloseShiftJob
{
    public function __construct(private int $vendorId, private int $terminalId) {}

    public function handle(int $shiftId, string $closingCash, string $note = ''): array
    {
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $closingCash)) {
            throw new JobException(t('error.validation'), 422, ['closing_cash' => t('validation.decimal')]);
        }
        $note = trim($note);
        if (mb_strlen($note) > 255) {
            throw new JobException(t('error.validation'), 422, ['note' => t('validation.max', ['max' => 255])]);
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                "SELECT id FROM shifts
                  WHERE id = ? AND vendor_id = ? AND terminal_id = ? AND status = 'open'
                  FOR UPDATE"
            );
            $stmt->execute([$shiftId, $this->vendorId, $this->terminalId]);
            if (!$stmt->fetch()) {
                throw JobException::notFound();
            }

            $report = (new ShiftReportJob($this->vendorId))->handle($shiftId);
            $expected = $report['expected_cash'];
            $variance = round((float) $closingCash - (float) $expected, 2);
            if ($variance != 0.0 && $note === '') {
                throw new JobException(t('shift.note_required'), 422, ['note' => t('shift.note_required')]);
            }

            $db->prepare(
                "UPDATE shifts
                    SET status = 'closed', closed_at = NOW(), closing_cash = ?, expected_cash = ?, variance = ?, note = ?
                  WHERE id = ? AND vendor_id = ?"
            )->execute([$closingCash, $expected, $variance, $note ?: null, $shiftId, $this->vendorId]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return (new ShiftReportJob($this->vendorId))->handle($shiftId);
    }
}
