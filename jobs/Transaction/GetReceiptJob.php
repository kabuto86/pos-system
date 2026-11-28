<?php
// Butiran satu resit — SATU sumber untuk pratonton skrin (api/cashier/receipt.php)
// dan halaman cetak (print/receipt.php), jadi resit asal dan cetakan semula
// tidak mungkin berbeza (PROGRES.md Fasa 5).
//
// - Label resit ikut BAHASA VENDOR, bukan bahasa juruwang (PELAN.md 7.11).
// - paper_width: tindihan kedai dahulu, kemudian lalai vendor; selain 58/80 -> 58.
// - $forPrint = true: emoji dibuang dari semua teks (nama produk, variasi, nota,
//   promosi, tetapan kedai). Skrin juruwang kekal papar emoji.
// - Resit vendor lain / kedai lain -> 404 (WHERE vendor_id dari sesi).

namespace Transaction;

use Database;
use Emoji;
use JobException;
use Lang;
use Setting\GetSettingsJob;

class GetReceiptJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $transactionId, ?int $outletId, bool $forPrint = false): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT tx.id, tx.outlet_id, tx.receipt_no, tx.business_day, tx.type, tx.order_type, tx.table_label,
                    tx.takeaway_no, tx.subtotal, tx.tax_rate, tx.tax, tx.service_charge, tx.packaging_fee,
                    tx.promo_discount, tx.manual_discount, tx.discount, tx.discount_tax_mode, tx.total,
                    tx.cash_received, tx.change_amount, tx.status, tx.void_reason, tx.voided_at, tx.created_at,
                    tx.print_count, ref.receipt_no AS ref_receipt_no,
                    pm.label AS payment_label, pm.needs_cash,
                    u.full_name AS cashier_name, vu.full_name AS voided_by_name, t.name AS terminal_name,
                    o.name AS outlet_name, o.phone AS outlet_phone
               FROM transactions tx
               JOIN outlets o ON o.id = tx.outlet_id AND o.vendor_id = tx.vendor_id
               LEFT JOIN transactions ref ON ref.id = tx.ref_transaction_id AND ref.vendor_id = tx.vendor_id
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

        // Teks data vendor: dibuang emoji untuk kertas, asal untuk skrin
        $text = fn (?string $v): string => $forPrint ? Emoji::strip($v) : trim((string) $v);

        $s = (new GetSettingsJob($this->vendorId))->handle((int) $tx['outlet_id'], [
            'shop_name', 'shop_address', 'receipt_footer', 'paper_width', 'default_language',
        ]);
        $lang = $s['default_language'] ?? Lang::DEFAULT;
        $l = fn (string $key, array $p = []) => Lang::get($key, $p, $lang);

        $stmt = $db->prepare(
            'SELECT ti.product_name, ti.unit_price, ti.qty, ti.line_total, ti.discount_amount, ti.promotion_name,
                    ti.variant_label, ti.is_tax_exempt, oi.note
               FROM transaction_items ti
               LEFT JOIN order_items oi ON oi.id = ti.order_item_id AND oi.vendor_id = ti.vendor_id
              WHERE ti.transaction_id = ? AND ti.vendor_id = ? ORDER BY ti.id'
        );
        $stmt->execute([$transactionId, $this->vendorId]);
        $items = [];
        $hasExempt = false;
        $hasTaxed = false;
        foreach ($stmt->fetchAll() as $i) {
            $exempt = (int) $i['is_tax_exempt'] === 1;
            if ($exempt) {
                $hasExempt = true;
            } else {
                $hasTaxed = true;
            }
            $name = $text($i['product_name']);
            $items[] = [
                // Nama emoji sahaja -> "Barang", bukan baris tanpa nama
                'product_name'    => $name !== '' ? $name : $l('receipt.item'),
                'unit_price'      => $i['unit_price'],
                'qty'             => rtrim(rtrim($i['qty'], '0'), '.'),
                'line_total'      => $i['line_total'],
                'discount_amount' => $i['discount_amount'],
                'promotion_name'  => $text($i['promotion_name']),
                // Variasi / nota emoji sahaja -> null: tiada baris kosong
                'variant_label'   => $text($i['variant_label']) ?: null,
                'note'            => $text($i['note']) ?: null,
                'taxed'           => !$exempt,
            ];
        }
        // Tanda * hanya bermakna bila resit bercampur barang bercukai & dikecualikan
        $markTaxed = (float) $tx['tax'] > 0 && $hasExempt && $hasTaxed;
        foreach ($items as &$item) {
            $item['tax_mark'] = $markTaxed && $item['taxed'];
            unset($item['taxed']);
        }
        unset($item);

        $stmt = $db->prepare(
            'SELECT promotion_name, discount_amount FROM transaction_promotions WHERE transaction_id = ? AND vendor_id = ? ORDER BY id'
        );
        $stmt->execute([$transactionId, $this->vendorId]);
        $promotions = array_map(fn ($p) => ['promotion_name' => $text($p['promotion_name'])] + $p, $stmt->fetchAll());

        $pct = rtrim(rtrim(number_format((float) $tx['tax_rate'] * 100, 2, '.', ''), '0'), '.');
        $table = $text($tx['table_label']);
        $orderLabel = match ($tx['order_type']) {
            'dine_in'  => $table !== '' ? $l('order.dine_in_table', ['table' => $table]) : $l('order.dine_in'),
            'takeaway' => $l('order.takeaway_no', ['no' => sprintf('%03d', (int) $tx['takeaway_no'])]),
            'pickup'   => $l('order.pickup'),
            default    => $l('order.counter'),
        };
        $voidTime = $tx['voided_at'] ? date('H:i', strtotime($tx['voided_at'])) : '';
        $refund = $tx['type'] === 'refund';
        $mark = match (true) {
            $tx['status'] === 'void' => 'void',
            $refund                  => 'refund',
            default                  => null, // SALINAN ditentukan oleh RecordReceiptPrintJob
        };
        $lines = fn (?string $v) => array_values(array_filter(explode("\n", $text($v)), fn ($x) => $x !== ''));
        $paperWidth = (string) ($s['paper_width'] ?? '58') === '80' ? 80 : 58;

        return [
            'id'             => (int) $tx['id'],
            'receipt_no'     => $tx['receipt_no'],
            'type'           => $tx['type'],
            'status'         => $tx['status'],
            'mark'           => $mark,
            'printed'        => (int) $tx['print_count'] > 0,
            'ref_receipt_no' => $tx['ref_receipt_no'],
            'date'           => date('d/m/Y H:i', strtotime($tx['created_at'])),
            'time'           => date('H:i', strtotime($tx['created_at'])),
            'language'       => $lang,
            'paper_width'    => $paperWidth,
            'shop_name'      => $text($s['shop_name'] ?? ''),
            'outlet_name'    => $text($tx['outlet_name']),
            'shop_address'   => $text($s['shop_address'] ?? ''),
            'address_lines'  => $lines($s['shop_address'] ?? ''),
            'shop_phone'     => $tx['outlet_phone'],
            'footer'         => $text($s['receipt_footer'] ?? ''),
            'footer_lines'   => $lines($s['receipt_footer'] ?? ''),
            'cashier_name'   => $text($tx['cashier_name']),
            'terminal_name'  => $text($tx['terminal_name']),
            'order_type'     => $tx['order_type'],
            'order_label'    => $orderLabel,
            'items'          => $items,
            'tax_marked'     => $markTaxed,
            'promotions'     => $promotions,
            'subtotal'       => $tx['subtotal'],
            'promo_discount' => $tx['promo_discount'],
            'manual_discount'=> $tx['manual_discount'],
            'discount'       => $tx['discount'],
            'tax_rate'       => $tx['tax_rate'],
            'tax_percent'    => $pct,
            'tax'            => $tx['tax'],
            'service_charge' => $tx['service_charge'],
            'packaging_fee'  => $tx['packaging_fee'],
            'total'          => $tx['total'],
            'payment_label'  => $text($tx['payment_label']),
            'needs_cash'     => (int) $tx['needs_cash'] === 1,
            'cash_received'  => $tx['cash_received'],
            'change_amount'  => $tx['change_amount'],
            'void'           => $tx['status'] === 'void' ? [
                'time'   => $voidTime,
                'by'     => $text($tx['voided_by_name']),
                'reason' => $text($tx['void_reason']),
            ] : null,
            // Label resit dalam bahasa vendor
            'labels'         => [
                'receipt'        => $l('receipt.no'),
                'original'       => $l('receipt.original'),
                'date'           => $l('receipt.date'),
                'cashier'        => $l('receipt.cashier'),
                'terminal'       => $l('receipt.terminal'),
                'order'          => $l('receipt.order'),
                'tel'            => $l('receipt.tel'),
                'subtotal'       => $l('receipt.subtotal'),
                'discount'       => $l('receipt.manual_discount'),
                'promo_discount' => $l('receipt.promo_discount'),
                'manual_discount'=> $l('receipt.manual_discount'),
                'tax'            => $l('receipt.tax', ['rate' => $pct]) . ($markTaxed ? ' (*)' : ''),
                'tax_note'       => $l('receipt.tax_note'),
                'service_charge' => $l('receipt.service_charge'),
                'packaging_fee'  => $l('receipt.packaging_fee'),
                'total'          => $refund ? $l('receipt.refund_total') : $l('receipt.total'),
                'cash'           => $l('receipt.cash'),
                'change'         => $l('receipt.change'),
                'void'           => $l('receipt.void'),
                'refund'         => $l('receipt.refund'),
                'copy'           => $l('receipt.copy'),
                'void_by'        => $l('receipt.void_by', ['time' => $voidTime, 'name' => $text($tx['voided_by_name'])]),
                'void_reason'    => $l('receipt.void_reason', ['reason' => $text($tx['void_reason'])]),
                'not_sale'       => $l('receipt.void_copy'),
                'title'          => $l('receipt.title', ['no' => $tx['receipt_no']]),
            ],
        ];
    }
}
