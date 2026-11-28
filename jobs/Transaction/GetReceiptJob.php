<?php
// Butiran satu resit untuk pratonton & cetak (mockup receipt/index.html).
// Label resit ikut BAHASA VENDOR, bukan bahasa juruwang (PELAN.md 7.11).
// Lebar kertas ikut tetapan paper_width (lalai vendor, boleh ditindih per kedai).
// Resit vendor lain / kedai lain -> 404.

namespace Transaction;

use Database;
use JobException;
use Lang;
use Setting\GetSettingsJob;

class GetReceiptJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $transactionId, ?int $outletId): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT tx.id, tx.outlet_id, tx.receipt_no, tx.business_day, tx.type, tx.order_type, tx.table_label,
                    tx.takeaway_no, tx.subtotal, tx.tax_rate, tx.tax, tx.service_charge, tx.packaging_fee,
                    tx.promo_discount, tx.manual_discount, tx.discount, tx.discount_tax_mode, tx.total,
                    tx.cash_received, tx.change_amount, tx.status, tx.void_reason, tx.voided_at, tx.created_at,
                    pm.label AS payment_label, pm.needs_cash,
                    u.full_name AS cashier_name, vu.full_name AS voided_by_name, t.name AS terminal_name,
                    o.name AS outlet_name, o.phone AS outlet_phone
               FROM transactions tx
               JOIN outlets o ON o.id = tx.outlet_id AND o.vendor_id = tx.vendor_id
               LEFT JOIN payment_methods pm ON pm.id = tx.payment_method_id AND pm.vendor_id = tx.vendor_id
               LEFT JOIN users u ON u.id = tx.user_id AND u.vendor_id = tx.vendor_id
               LEFT JOIN users vu ON vu.id = tx.voided_by AND vu.vendor_id = tx.vendor_id
               LEFT JOIN terminals t ON t.id = tx.terminal_id AND t.vendor_id = tx.vendor_id
              WHERE tx.id = ? AND tx.vendor_id = ? AND (? IS NULL OR tx.outlet_id = ?)"
        );
        $stmt->execute([$transactionId, $this->vendorId, $outletId, $outletId]);
        $tx = $stmt->fetch();
        if (!$tx) {
            throw JobException::notFound();
        }

        $stmt = $db->prepare(
            'SELECT id, product_name, unit_price, qty, line_total, discount_amount, promotion_name, variant_label
               FROM transaction_items WHERE transaction_id = ? AND vendor_id = ? ORDER BY id'
        );
        $stmt->execute([$transactionId, $this->vendorId]);
        $items = array_map(function ($i) {
            $i['qty'] = rtrim(rtrim($i['qty'], '0'), '.');
            unset($i['id']);
            return $i;
        }, $stmt->fetchAll());

        $stmt = $db->prepare(
            'SELECT promotion_name, discount_amount FROM transaction_promotions WHERE transaction_id = ? AND vendor_id = ? ORDER BY id'
        );
        $stmt->execute([$transactionId, $this->vendorId]);
        $promotions = $stmt->fetchAll();

        $s = (new GetSettingsJob($this->vendorId))->handle((int) $tx['outlet_id'], [
            'shop_name', 'shop_address', 'receipt_footer', 'paper_width', 'default_language',
        ]);
        $lang = $s['default_language'] ?? Lang::DEFAULT;
        $l = fn (string $key, array $p = []) => Lang::get($key, $p, $lang);
        $pct = rtrim(rtrim(number_format((float) $tx['tax_rate'] * 100, 2, '.', ''), '0'), '.');

        $orderLabel = match ($tx['order_type']) {
            'dine_in'  => $tx['table_label'] ?? $l('order.dine_in'),
            'takeaway' => $l('order.takeaway_no', ['no' => sprintf('%03d', (int) $tx['takeaway_no'])]),
            'pickup'   => $l('order.pickup'),
            default    => $l('order.counter'),
        };

        return [
            'id'             => (int) $tx['id'],
            'receipt_no'     => $tx['receipt_no'],
            'status'         => $tx['status'],
            'date'           => date('d/m/Y H:i', strtotime($tx['created_at'])),
            'time'           => date('H:i', strtotime($tx['created_at'])),
            'paper_width'    => ($s['paper_width'] ?? '58') === '80' ? 80 : 58,
            'shop_name'      => $s['shop_name'] ?? '',
            'outlet_name'    => $tx['outlet_name'],
            'shop_address'   => $s['shop_address'] ?? '',
            'shop_phone'     => $tx['outlet_phone'],
            'footer'         => $s['receipt_footer'] ?? '',
            'cashier_name'   => $tx['cashier_name'],
            'terminal_name'  => $tx['terminal_name'],
            'order_label'    => $orderLabel,
            'items'          => $items,
            'promotions'     => $promotions,
            'subtotal'       => $tx['subtotal'],
            'promo_discount' => $tx['promo_discount'],
            'manual_discount'=> $tx['manual_discount'],
            'discount'       => $tx['discount'],
            'tax_percent'    => $pct,
            'tax'            => $tx['tax'],
            'service_charge' => $tx['service_charge'],
            'packaging_fee'  => $tx['packaging_fee'],
            'total'          => $tx['total'],
            'payment_label'  => $tx['payment_label'],
            'needs_cash'     => (int) $tx['needs_cash'] === 1,
            'cash_received'  => $tx['cash_received'],
            'change_amount'  => $tx['change_amount'],
            'void'           => $tx['status'] === 'void' ? [
                'time'   => $tx['voided_at'] ? date('H:i', strtotime($tx['voided_at'])) : '',
                'by'     => $tx['voided_by_name'],
                'reason' => $tx['void_reason'],
            ] : null,
            // Label resit dalam bahasa vendor
            'labels'         => [
                'receipt'        => $l('receipt.no'),
                'date'           => $l('receipt.date'),
                'cashier'        => $l('receipt.cashier'),
                'order'          => $l('receipt.order'),
                'tel'            => $l('receipt.tel'),
                'subtotal'       => $l('receipt.subtotal'),
                'promo_discount' => $l('receipt.promo_discount'),
                'manual_discount'=> $l('receipt.manual_discount'),
                'tax'            => $l('receipt.tax', ['rate' => $pct]),
                'service_charge' => $l('receipt.service_charge'),
                'packaging_fee'  => $l('receipt.packaging_fee'),
                'total'          => $l('receipt.total'),
                'change'         => $l('receipt.change'),
                'void'           => $l('receipt.void'),
                'void_by'        => $l('receipt.void_by', ['time' => $tx['voided_at'] ? date('H:i', strtotime($tx['voided_at'])) : '', 'name' => (string) $tx['voided_by_name']]),
                'void_reason'    => $l('receipt.void_reason', ['reason' => (string) $tx['void_reason']]),
                'copy'           => $l('receipt.void_copy'),
            ],
        ];
    }
}
