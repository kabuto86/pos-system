<?php
// Sejarah transaksi untuk skrin kaunter (mockup cashier/history.html).
//
// $terminalId diberi (sesi PIN) -> syif TERBUKA kaunter itu sahaja (PELAN.md 5:
// juruwang hanya nampak syifnya sendiri). Tiada syif -> senarai kosong.
// $terminalId null (admin) -> hari perniagaan semasa kedai itu.

namespace Transaction;

use BusinessDay;
use Database;
use Shift\CurrentShiftJob;

class ListTransactionsJob
{
    public const PAGE = 40;

    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, ?int $terminalId, string $status = 'all', string $search = '', int $offset = 0): array
    {
        $where = ['tx.vendor_id = ?', 'tx.outlet_id = ?'];
        $args = [$this->vendorId, $outletId];

        if ($terminalId !== null) {
            $shift = (new CurrentShiftJob($this->vendorId))->handle($terminalId)['shift'];
            if ($shift === null) {
                return ['rows' => [], 'summary' => ['count' => 0, 'total' => '0.00'], 'has_more' => false, 'scope' => 'shift'];
            }
            $where[] = 'tx.shift_id = ?';
            $args[] = $shift['id'];
            $scope = 'shift';
        } else {
            $where[] = 'tx.business_day = ?';
            $args[] = BusinessDay::current($this->vendorId, $outletId);
            $scope = 'day';
        }

        // Ringkasan sebelum tapisan carian/status: resit dibayar dalam skop ini
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) AS count, COALESCE(SUM(tx.total), 0) AS total
               FROM transactions tx WHERE " . implode(' AND ', $where) . " AND tx.status = 'paid' AND tx.type = 'sale'"
        );
        $stmt->execute($args);
        $summary = $stmt->fetch();

        if (in_array($status, ['paid', 'void'], true)) {
            $where[] = 'tx.status = ?';
            $args[] = $status;
        }
        $search = trim($search);
        if ($search !== '') {
            $where[] = '(tx.receipt_no LIKE ? OR tx.table_label LIKE ? OR LPAD(tx.takeaway_no, 3, \'0\') = ?)';
            $like = '%' . addcslashes(mb_substr($search, 0, 30), '%_\\') . '%';
            array_push($args, $like, $like, $search);
        }

        $limit = self::PAGE + 1;
        $offset = max(0, $offset);
        $stmt = Database::connection()->prepare(
            "SELECT tx.id, tx.receipt_no, tx.created_at, tx.order_type, tx.table_label, tx.takeaway_no,
                    tx.total, tx.status, pm.label AS payment_label,
                    (SELECT COALESCE(SUM(ti.qty), 0) FROM transaction_items ti
                      WHERE ti.transaction_id = tx.id AND ti.vendor_id = tx.vendor_id) AS item_count
               FROM transactions tx
               LEFT JOIN payment_methods pm ON pm.id = tx.payment_method_id AND pm.vendor_id = tx.vendor_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY tx.created_at DESC, tx.id DESC
              LIMIT {$limit} OFFSET {$offset}"
        );
        $stmt->execute($args);
        $rows = $stmt->fetchAll();
        $hasMore = count($rows) > self::PAGE;

        $rows = array_map(function ($r) {
            $r['id'] = (int) $r['id'];
            $r['item_count'] = (float) $r['item_count'];
            $r['time'] = date('H:i', strtotime($r['created_at']));
            $r['order_label'] = match ($r['order_type']) {
                'dine_in'  => $r['table_label'] ?? t('order.dine_in'),
                'takeaway' => t('order.takeaway_no', ['no' => sprintf('%03d', (int) $r['takeaway_no'])]),
                'pickup'   => t('order.pickup'),
                default    => t('order.counter'),
            };
            return $r;
        }, array_slice($rows, 0, self::PAGE));

        return [
            'rows'     => $rows,
            'summary'  => ['count' => (int) $summary['count'], 'total' => number_format((float) $summary['total'], 2, '.', '')],
            'has_more' => $hasMore,
            'scope'    => $scope,
        ];
    }
}
