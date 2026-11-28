<?php
// Ringkasan satu syif: jualan ikut kaedah bayaran, void, dan tunai yang
// sepatutnya ada dalam laci. Bayaran online tidak masuk laci (wang terus ke
// gerbang vendor), jadi tidak dikira dalam expected_cash.

namespace Shift;

use Database;
use JobException;

class ShiftReportJob
{
    public function __construct(private int $vendorId) {}

    // $terminalId: juruwang hanya boleh melihat syif kaunter perantinya sendiri.
    public function handle(int $shiftId, ?int $terminalId = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'SELECT s.id, s.terminal_id, s.opened_at, s.closed_at, s.opening_float, s.status,
                    s.closing_cash, s.expected_cash, s.variance, s.note,
                    u.full_name AS opened_by, t.name AS terminal_name
               FROM shifts s
               JOIN users u ON u.id = s.user_id AND u.vendor_id = s.vendor_id
               JOIN terminals t ON t.id = s.terminal_id AND t.vendor_id = s.vendor_id
              WHERE s.id = ? AND s.vendor_id = ? AND (? IS NULL OR s.terminal_id = ?)'
        );
        $stmt->execute([$shiftId, $this->vendorId, $terminalId, $terminalId]);
        $shift = $stmt->fetch();
        if (!$shift) {
            throw JobException::notFound();
        }

        $stmt = $db->prepare(
            "SELECT pm.code, pm.label, pm.icon, pm.needs_cash,
                    SUM(CASE WHEN tx.type = 'sale' THEN tx.total ELSE -tx.total END) AS amount,
                    COUNT(*) AS count
               FROM transactions tx
               JOIN payment_methods pm ON pm.id = tx.payment_method_id AND pm.vendor_id = tx.vendor_id
              WHERE tx.vendor_id = ? AND tx.shift_id = ? AND tx.status = 'paid' AND tx.online_payment_id IS NULL
              GROUP BY pm.id, pm.code, pm.label, pm.icon, pm.needs_cash, pm.sort_order
              ORDER BY pm.sort_order"
        );
        $stmt->execute([$this->vendorId, $shiftId]);
        $methods = $stmt->fetchAll();

        $stmt = $db->prepare(
            "SELECT COUNT(*) AS count, COALESCE(SUM(total), 0) AS amount
               FROM transactions WHERE vendor_id = ? AND shift_id = ? AND status = 'void'"
        );
        $stmt->execute([$this->vendorId, $shiftId]);
        $void = $stmt->fetch();

        $cashSales = 0.0;
        $count = 0;
        foreach ($methods as $m) {
            $count += (int) $m['count'];
            if ((int) $m['needs_cash'] === 1) {
                $cashSales += (float) $m['amount'];
            }
        }

        return [
            'shift'         => $shift,
            'methods'       => $methods,
            'void'          => $void,
            'transactions'  => $count,
            'cash_sales'    => number_format($cashSales, 2, '.', ''),
            'expected_cash' => number_format((float) $shift['opening_float'] + $cashSales, 2, '.', ''),
        ];
    }
}
