<?php
// Dashboard admin (mockup admin/index): angka HARI PERNIAGAAN semasa untuk satu
// kedai vendor semasa — jualan, transaksi, carta jam, paling laku, cara bayar,
// kaunter dibuka, stok rendah (ambang min_stock kedai). Resit BATAL tidak dikira;
// pemulangan ditolak (sama seperti laporan syif).

namespace Report;

use BusinessDay;
use Database;
use DateTimeImmutable;
use Product\LowStockJob;

class DashboardJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, ?DateTimeImmutable $now = null): array
    {
        $db = Database::connection();
        $now ??= new DateTimeImmutable();
        $day = BusinessDay::current($this->vendorId, $outletId, $now);
        $net = "CASE WHEN t.type = 'sale' THEN t.total ELSE -t.total END";

        $stmt = $db->prepare(
            "SELECT COALESCE(SUM({$net}), 0) AS sales, COALESCE(SUM(t.type = 'sale'), 0) AS count
               FROM transactions t
              WHERE t.vendor_id = ? AND t.outlet_id = ? AND t.business_day = ? AND t.status = 'paid'"
        );
        $stmt->execute([$this->vendorId, $outletId, $day]);
        $today = $stmt->fetch();
        $sales = (float) $today['sales'];
        $count = (int) $today['count'];

        // Minggu lepas, hari yang sama, sehingga jam yang sama (mockup "+12% berbanding Jumaat lepas")
        $lastDay = (new DateTimeImmutable($day))->modify('-7 days')->format('Y-m-d');
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM({$net}), 0)
               FROM transactions t
              WHERE t.vendor_id = ? AND t.outlet_id = ? AND t.business_day = ? AND t.status = 'paid'
                AND t.created_at <= ?"
        );
        $stmt->execute([$this->vendorId, $outletId, $lastDay, $now->modify('-7 days')->format('Y-m-d H:i:s')]);
        $last = (float) $stmt->fetchColumn();
        $delta = $last > 0 ? (int) round(($sales - $last) / $last * 100) : null;

        $stmt = $db->prepare(
            "SELECT HOUR(t.created_at) AS h, SUM({$net}) AS amount
               FROM transactions t
              WHERE t.vendor_id = ? AND t.outlet_id = ? AND t.business_day = ? AND t.status = 'paid'
              GROUP BY HOUR(t.created_at)"
        );
        $stmt->execute([$this->vendorId, $outletId, $day]);
        $byHour = [];
        foreach ($stmt->fetchAll() as $r) {
            $byHour[(int) $r['h']] = (float) $r['amount'];
        }

        $stmt = $db->prepare(
            "SELECT ti.product_id, ti.product_name,
                    SUM(CASE WHEN t.type = 'sale' THEN ti.qty ELSE -ti.qty END) AS qty,
                    SUM(CASE WHEN t.type = 'sale' THEN ti.line_total ELSE -ti.line_total END) AS amount
               FROM transaction_items ti
               JOIN transactions t ON t.id = ti.transaction_id AND t.vendor_id = ti.vendor_id
              WHERE t.vendor_id = ? AND t.outlet_id = ? AND t.business_day = ? AND t.status = 'paid'
              GROUP BY ti.product_id, ti.product_name
              HAVING qty > 0
              ORDER BY amount DESC, qty DESC
              LIMIT 5"
        );
        $stmt->execute([$this->vendorId, $outletId, $day]);
        $top = $stmt->fetchAll();
        $topMax = $top ? max(array_map(fn ($r) => (float) $r['amount'], $top)) : 0;
        $top = array_map(fn (array $r): array => [
            'name' => $r['product_name'], 'qty' => $r['qty'], 'amount' => $r['amount'],
            'share' => $topMax > 0 ? (int) round((float) $r['amount'] / $topMax * 100) : 0,
        ], $top);

        $stmt = $db->prepare(
            "SELECT pm.label, pm.icon, SUM({$net}) AS amount
               FROM transactions t
               JOIN payment_methods pm ON pm.id = t.payment_method_id AND pm.vendor_id = t.vendor_id
              WHERE t.vendor_id = ? AND t.outlet_id = ? AND t.business_day = ? AND t.status = 'paid'
              GROUP BY pm.id, pm.label, pm.icon, pm.sort_order
              ORDER BY amount DESC"
        );
        $stmt->execute([$this->vendorId, $outletId, $day]);
        $payments = $stmt->fetchAll();

        $stmt = $db->prepare(
            "SELECT tm.name AS terminal, u.full_name AS cashier, s.opened_at
               FROM shifts s
               JOIN terminals tm ON tm.id = s.terminal_id AND tm.vendor_id = s.vendor_id
               JOIN users u ON u.id = s.user_id AND u.vendor_id = s.vendor_id
              WHERE s.vendor_id = ? AND s.outlet_id = ? AND s.status = 'open'
              ORDER BY s.opened_at"
        );
        $stmt->execute([$this->vendorId, $outletId]);
        $shifts = $stmt->fetchAll();

        return [
            'business_day' => $day,
            'sales'        => number_format($sales, 2, '.', ''),
            'count'        => $count,
            'average'      => $count > 0 ? number_format($sales / $count, 2, '.', '') : '0.00',
            'delta'        => $delta,
            'hours'        => $this->hours($byHour, (int) $now->format('G'), $day === $now->format('Y-m-d')),
            'busiest'      => $byHour ? array_search(max($byHour), $byHour, true) : null,
            'top'          => $top,
            'payments'     => $payments,
            'shifts'       => $shifts,
            'low_stock'    => (new LowStockJob($this->vendorId))->handle($outletId, 5),
        ];
    }

    // Bar setiap jam, dari jam jualan pertama (atau 8 pagi) hingga jam semasa. Tinggi 0–100.
    private function hours(array $byHour, int $nowHour, bool $isToday): array
    {
        $first = $byHour ? min(min(array_keys($byHour)), 8) : 8;
        $last = $byHour ? max(array_keys($byHour)) : $first;
        if ($isToday) {
            $last = max($last, $nowHour);
        }
        $first = max(0, min($first, $last - 1));
        $max = $byHour ? max($byHour) : 0;
        $bars = [];
        for ($h = $first; $h <= $last; $h++) {
            $amount = $byHour[$h] ?? 0;
            $bars[] = [
                'hour' => $h, 'amount' => $amount, 'now' => $isToday && $h === $nowHour,
                'height' => $max > 0 ? max(0, (int) round($amount / $max * 100)) : 0,
            ];
        }
        return $bars;
    }
}
