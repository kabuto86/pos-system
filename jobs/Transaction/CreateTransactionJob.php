<?php
// Satu bayaran: tulis transactions + transaction_items (+ pilihan, promosi,
// transaction_orders) dalam SATU DB transaction sebenar (PELAN.md 14.2).
//
// - receipt_no unik PER KEDAI (UNIQUE outlet_id, receipt_no; 3.5), dijana dalam
//   transaksi yang sama selepas baris `outlets` dikunci FOR UPDATE (14.4).
//   Format {receipt_prefix kaunter}-{0001}; nombor berjujukan per kedai.
// - $cart datang dari CalculateCartJob (pelayan), setiap baris membawa
//   order_item_id pesanan yang dibayar. Harga dari pelayar tidak pernah sampai sini.
// - promotions.used_count dinaikkan dalam transaksi yang sama (14.12).
// - discount_tax_mode disalin ke transaksi supaya resit lama boleh
//   diterangkan semula walaupun tetapan vendor bertukar (7.5).

namespace Transaction;

use Database;
use JobException;

class CreateTransactionJob
{
    public function __construct(
        private int $vendorId,
        private int $outletId,
        private ?int $terminalId,
        private ?int $shiftId,
        private ?int $userId
    ) {}

    public function handle(array $orderIds, array $cart, int $paymentMethodId, ?string $cashReceived): array
    {
        if (!$orderIds || !$cart['lines']) {
            throw new JobException(t('cart.empty'), 422);
        }

        return Database::transaction(function (\PDO $db) use ($orderIds, $cart, $paymentMethodId, $cashReceived) {
            // Kaedah bayaran milik vendor ini
            $stmt = $db->prepare('SELECT id, needs_cash FROM payment_methods WHERE id = ? AND vendor_id = ? AND is_active = 1');
            $stmt->execute([$paymentMethodId, $this->vendorId]);
            $method = $stmt->fetch();
            if (!$method) {
                throw new JobException(t('error.validation'), 422, ['payment_method_id' => t('validation.in')]);
            }

            $totalCents = (int) round((float) $cart['total'] * 100);
            $cash = null;
            $change = null;
            if ((int) $method['needs_cash'] === 1) {
                if ($cashReceived === null || !preg_match('/^\d{1,7}(\.\d{1,2})?$/', $cashReceived)) {
                    throw new JobException(t('error.validation'), 422, ['cash_received' => t('validation.decimal')]);
                }
                $cashCents = (int) round((float) $cashReceived * 100);
                if ($cashCents < $totalCents) {
                    throw new JobException(t('payment.cash_short'), 422, ['cash_received' => t('payment.cash_short')]);
                }
                $cash = number_format($cashCents / 100, 2, '.', '');
                $change = number_format(($cashCents - $totalCents) / 100, 2, '.', '');
            }

            // Kunci kedai: nombor resit berjujukan tanpa bertembung
            $stmt = $db->prepare('SELECT id FROM outlets WHERE id = ? AND vendor_id = ? FOR UPDATE');
            $stmt->execute([$this->outletId, $this->vendorId]);
            if (!$stmt->fetch()) {
                throw JobException::notFound();
            }

            // Pesanan yang dibayar mesti milik vendor + kedai ini dan masih terbuka
            $in = implode(',', array_fill(0, count($orderIds), '?'));
            $stmt = $db->prepare(
                "SELECT o.id, o.order_type, o.takeaway_no, o.business_day, t.name AS table_label
                   FROM orders o
                   LEFT JOIN dining_tables t ON t.id = o.table_id AND t.vendor_id = o.vendor_id
                  WHERE o.vendor_id = ? AND o.outlet_id = ? AND o.status IN ('open', 'billed') AND o.id IN ({$in})
                  ORDER BY o.id
                  FOR UPDATE"
            );
            $stmt->execute([$this->vendorId, $this->outletId, ...$orderIds]);
            $orders = $stmt->fetchAll();
            if (count($orders) !== count(array_unique($orderIds))) {
                throw JobException::notFound();
            }
            $first = $orders[0];

            $receiptNo = $this->nextReceiptNo($db);

            $db->prepare(
                "INSERT INTO transactions (vendor_id, outlet_id, receipt_no, business_day, type, terminal_id, shift_id, user_id,
                    order_type, table_label, takeaway_no, subtotal, tax_rate, tax, service_charge, packaging_fee,
                    promo_discount, manual_discount, discount, discount_tax_mode, total,
                    payment_method_id, cash_received, change_amount, status)
                 VALUES (?, ?, ?, ?, 'sale', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid')"
            )->execute([
                $this->vendorId, $this->outletId, $receiptNo, $first['business_day'],
                $this->terminalId, $this->shiftId, $this->userId,
                $first['order_type'], $first['table_label'], $first['takeaway_no'],
                $cart['subtotal'], $cart['tax_rate'], $cart['tax'], $cart['service_charge'], $cart['packaging_fee'],
                $cart['promo_discount'], $cart['manual_discount'], $cart['discount'], $cart['discount_tax_mode'], $cart['total'],
                $paymentMethodId, $cash, $change,
            ]);
            $txnId = (int) $db->lastInsertId();

            $item = $db->prepare(
                'INSERT INTO transaction_items (vendor_id, transaction_id, order_item_id, product_id, product_name, icon,
                    base_price, unit_price, promotion_id, promotion_name, discount_amount, qty, line_total, variant_label, is_tax_exempt)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $option = $db->prepare(
                'INSERT INTO transaction_item_options (vendor_id, item_id, group_name, option_label, price_delta)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $promos = []; // [promotion_id => [nama, jenis, amaun sen]]
            foreach ($cart['lines'] as $l) {
                $item->execute([
                    $this->vendorId, $txnId, $l['order_item_id'] ?? null, $l['product_id'], $l['product_name'], $l['icon'],
                    $l['base_price'], $l['unit_price'], $l['promotion_id'], $l['promotion_name'], $l['discount_amount'],
                    $l['qty'], $l['line_total'], $l['variant_label'], empty($l['is_tax_exempt']) ? 0 : 1,
                ]);
                $itemId = (int) $db->lastInsertId();
                foreach ($l['options'] as $o) {
                    $option->execute([$this->vendorId, $itemId, $o['group_name'], $o['option_label'], $o['price_delta']]);
                }
                if ($l['promotion_id'] !== null) {
                    $promos[$l['promotion_id']] ??= [$l['promotion_name'], $l['promotion_type'], 0];
                    $promos[$l['promotion_id']][2] += (int) round((float) $l['discount_amount'] * 100);
                }
            }
            foreach ($cart['bill_promotions'] as $p) {
                $promos[$p['promotion_id']] ??= [$p['promotion_name'], $p['promotion_type'], 0];
                $promos[$p['promotion_id']][2] += (int) round((float) $p['discount_amount'] * 100);
            }
            foreach ($promos as $pid => [$name, $type, $cents]) {
                $db->prepare(
                    'INSERT INTO transaction_promotions (vendor_id, transaction_id, promotion_id, promotion_name, promotion_type, discount_amount)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$this->vendorId, $txnId, $pid, $name, $type, number_format($cents / 100, 2, '.', '')]);
                $db->prepare('UPDATE promotions SET used_count = used_count + 1 WHERE id = ? AND vendor_id = ?')
                   ->execute([$pid, $this->vendorId]);
            }

            $link = $db->prepare('INSERT INTO transaction_orders (vendor_id, transaction_id, order_id) VALUES (?, ?, ?)');
            foreach ($orders as $o) {
                $link->execute([$this->vendorId, $txnId, $o['id']]);
            }
            // Pergerakan stok jualan pesanan ini dirujuk ke resit
            $db->prepare(
                "UPDATE stock_movements SET ref_transaction_id = ?
                  WHERE vendor_id = ? AND ref_order_id IN ({$in}) AND type = 'sale' AND ref_transaction_id IS NULL"
            )->execute([$txnId, $this->vendorId, ...$orderIds]);

            return [
                'id'            => $txnId,
                'receipt_no'    => $receiptNo,
                'business_day'  => $first['business_day'],
                'total'         => $cart['total'],
                'cash_received' => $cash,
                'change_amount' => $change,
            ];
        });
    }

    // Dipanggil selepas `outlets` dikunci. Jujukan per kedai, awalan per kaunter.
    private function nextReceiptNo(\PDO $db): string
    {
        $prefix = 'ON'; // bayaran online: tiada kaunter (Fasa 9D)
        if ($this->terminalId !== null) {
            $stmt = $db->prepare('SELECT COALESCE(NULLIF(receipt_prefix, \'\'), code) FROM terminals WHERE id = ? AND vendor_id = ? AND outlet_id = ?');
            $stmt->execute([$this->terminalId, $this->vendorId, $this->outletId]);
            $prefix = $stmt->fetchColumn();
            if ($prefix === false) {
                throw JobException::notFound();
            }
        }
        $stmt = $db->prepare(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(receipt_no, '-', -1) AS UNSIGNED)), 0)
               FROM transactions WHERE vendor_id = ? AND outlet_id = ?
                FOR UPDATE" // bacaan berkunci: snapshot biasa boleh basi (lihat OpenOrderJob)
        );
        $stmt->execute([$this->vendorId, $this->outletId]);
        return sprintf('%s-%04d', $prefix, (int) $stmt->fetchColumn() + 1);
    }
}
