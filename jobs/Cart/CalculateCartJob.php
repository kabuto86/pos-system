<?php
// Kira troli di PELAYAN — fungsi yang mengira setiap sen sistem ini.
// Harga, variasi, promosi dan cukai dari pelayar DIABAIKAN; pelayar hanya
// menghantar product_id, option_ids, qty, nota (PELAN.md 7.4, 13).
//
// Dipindah dari js/data.js + js/app.js (PELAN.md 16):
//   calcUnitPrice()     -> unitCents()
//   makeLineId()        -> lineKey()
//   buildVariantLabel() -> label dalam resolveLine()
//   getTotals()         -> totals()
//
// Susunan pengiraan PELAN.md 7.5:
//   1. Harga unit      = harga kedai + price_delta variasi
//   2. Promosi ITEM    (ApplyPromotionsJob 'items')
//   3. Subjumlah       = jumlah item selepas promosi item
//   4. Diskaun BIL     = promosi bil (ApplyPromotionsJob 'bill') + diskaun manual
//   5. Cukai           ikut discount_tax_mode (diskaun BIL sahaja; promosi item
//                      sentiasa menurunkan asas cukai). is_tax_exempt dikecualikan.
//   6. Caj perkhidmatan (dine_in) / caj bungkus (takeaway, pickup)
//   7. Jumlah
//
// Semua aritmetik dalam SEN (integer) supaya tiada ralat titik terapung.
//
// Bentuk wang yang dipulangkan (transactions menyimpan bentuk yang sama):
//   subtotal = jumlah harga baris SEBELUM promosi (gross, seperti resit)
//   discount = promo_discount (item + bil) + manual_discount
//   total    = subtotal - discount + tax + service_charge + packaging_fee

namespace Cart;

use BusinessDay;
use Database;
use DateTimeImmutable;
use JobException;
use Promotion\ApplyPromotionsJob;
use Setting\GetSettingsJob;

class CalculateCartJob
{
    public const MAX_LINES = 100;
    public const MAX_QTY = 9999;

    public function __construct(private int $vendorId) {}

    // $items: [['product_id' => int, 'qty' => num, 'option_ids' => int[], 'note' => string], ...]
    // $manual: ['type' => 'amount'|'percent', 'value' => '1.50']
    public function handle(int $outletId, array $items, array $manual = [], string $orderType = 'counter', ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        if (!in_array($orderType, ['counter', 'dine_in', 'takeaway', 'pickup'], true)) {
            throw new JobException(t('error.validation'), 422, ['order_type' => t('validation.in')]);
        }
        if (count($items) > self::MAX_LINES) {
            throw new JobException(t('cart.too_many_lines', ['max' => self::MAX_LINES]), 422);
        }

        $settings = (new GetSettingsJob($this->vendorId))->handle($outletId, [
            'tax_rate', 'discount_tax_mode', 'service_charge_rate', 'packaging_fee',
            'manual_discount_max_percent', 'manual_discount_needs_approval',
        ]);
        $taxRate = max(0.0, (float) ($settings['tax_rate'] ?? 0));
        $taxMode = ($settings['discount_tax_mode'] ?? 'after_tax') === 'before_tax' ? 'before_tax' : 'after_tax';

        // Langkah 1: harga unit setiap baris (gabung baris yang sama kunci)
        $catalog = $this->loadCatalog($outletId, $items);
        $lines = [];
        foreach ($items as $i => $item) {
            $line = $this->resolveLine($catalog, is_array($item) ? $item : [], $i);
            $key = $line['key'];
            if (isset($lines[$key])) {
                $lines[$key]['qty'] = round($lines[$key]['qty'] + $line['qty'], 2);
                if ($lines[$key]['qty'] > self::MAX_QTY) {
                    throw new JobException(t('error.validation'), 422, ["items.{$i}.qty" => t('validation.max', ['max' => self::MAX_QTY])]);
                }
            } else {
                $lines[$key] = $line;
            }
        }
        $lines = array_values($lines);
        foreach ($lines as &$l) {
            $l['line_cents'] = (int) round($l['unit_cents'] * $l['qty']);
            $l['discount_cents'] = 0;
            $l['promotion_id'] = null;
            $l['promotion_name'] = null;
            $l['promotion_type'] = null;
        }
        unset($l);

        // Langkah 2 & 4 (promosi): titik masuk tunggal enjin promosi
        $day = BusinessDay::current($this->vendorId, $outletId, $now);
        $promo = (new ApplyPromotionsJob($this->vendorId))->handle($outletId, $day, $now, $lines);
        foreach ($promo['items'] as $idx => $p) {
            if (!isset($lines[$idx])) {
                continue;
            }
            $lines[$idx]['discount_cents'] = max(0, min($lines[$idx]['line_cents'], (int) $p['discount_cents']));
            $lines[$idx]['promotion_id'] = $p['promotion_id'];
            $lines[$idx]['promotion_name'] = $p['promotion_name'];
            $lines[$idx]['promotion_type'] = $p['promotion_type'];
        }

        // Langkah 3: subjumlah selepas promosi item
        $gross = array_sum(array_column($lines, 'line_cents'));
        $itemPromo = array_sum(array_column($lines, 'discount_cents'));
        $net = $gross - $itemPromo;
        $taxableNet = 0;
        foreach ($lines as $l) {
            if (!$l['is_tax_exempt']) {
                $taxableNet += $l['line_cents'] - $l['discount_cents'];
            }
        }

        // Langkah 4: diskaun bil = promosi bil + diskaun manual (selepas semua promosi, 7.8)
        $billPromo = 0;
        $billPromos = [];
        foreach ($promo['bill'] as $p) {
            $amount = max(0, min($net - $billPromo, (int) $p['discount_cents']));
            $billPromo += $amount;
            $billPromos[] = $p + ['discount_cents' => $amount];
        }
        $manualCents = $this->manualCents($manual, $net - $billPromo, $net, $settings);
        $billDiscount = $billPromo + $manualCents;

        // Langkah 5: cukai
        $taxBase = $taxableNet;
        if ($taxMode === 'before_tax' && $net > 0) {
            // Diskaun bil diagih ikut bahagian bercukai subjumlah
            $taxBase = $taxableNet - (int) round($billDiscount * $taxableNet / $net);
        }
        $tax = (int) round(max(0, $taxBase) * $taxRate);

        // Langkah 6: caj
        $afterDiscount = $net - $billDiscount;
        $service = $orderType === 'dine_in'
            ? (int) round($afterDiscount * max(0.0, (float) ($settings['service_charge_rate'] ?? 0)))
            : 0;
        $packaging = in_array($orderType, ['takeaway', 'pickup'], true) && $lines
            ? (int) round(max(0.0, (float) ($settings['packaging_fee'] ?? 0)) * 100)
            : 0;

        // Langkah 7: jumlah
        $total = max(0, $afterDiscount + $tax + $service + $packaging);
        $promoDiscount = $itemPromo + $billPromo;

        $money = fn (int $cents) => number_format($cents / 100, 2, '.', '');
        return [
            'order_type'        => $orderType,
            'business_day'      => $day,
            'lines'             => array_map(fn ($l) => [
                'key'            => $l['key'],
                'product_id'     => $l['product_id'],
                'product_name'   => $l['product_name'],
                'icon'           => $l['icon'],
                'base_price'     => $money($l['base_cents']),
                'unit_price'     => $money($l['unit_cents']),
                'qty'            => $l['qty'],
                'line_total'     => $money($l['line_cents']),
                'discount_amount'=> $money($l['discount_cents']),
                'promotion_id'   => $l['promotion_id'],
                'promotion_name' => $l['promotion_name'],
                'promotion_type' => $l['promotion_type'],
                'variant_label'  => $l['variant_label'],
                'option_ids'     => $l['option_ids'],
                'options'        => $l['options'],
                'note'           => $l['note'],
                'is_tax_exempt'  => $l['is_tax_exempt'],
                'stock'          => $l['stock'],
            ], $lines),
            'bill_promotions'   => array_map(fn ($p) => [
                'promotion_id'   => $p['promotion_id'],
                'promotion_name' => $p['promotion_name'],
                'promotion_type' => $p['promotion_type'],
                'discount_amount'=> $money($p['discount_cents']),
            ], $billPromos),
            'item_count'        => array_sum(array_column($lines, 'qty')),
            'subtotal'          => $money($gross),
            'promo_discount'    => $money($promoDiscount),
            'manual_discount'   => $money($manualCents),
            'discount'          => $money($promoDiscount + $manualCents),
            'tax_rate'          => number_format($taxRate, 4, '.', ''),
            'tax'               => $money($tax),
            'service_charge'    => $money($service),
            'packaging_fee'     => $money($packaging),
            'discount_tax_mode' => $taxMode,
            'total'             => $money($total),
        ];
    }

    // Produk & variasi untuk semua product_id dalam troli, satu kali baca.
    // Produk vendor lain / kedai lain / tidak aktif tidak termuat -> 404.
    private function loadCatalog(int $outletId, array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $id = filter_var(is_array($item) ? ($item['product_id'] ?? null) : null, FILTER_VALIDATE_INT);
            if ($id !== false && $id > 0) {
                $ids[$id] = $id;
            }
        }
        if (!$ids) {
            return [];
        }
        $db = Database::connection();
        $in = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $db->prepare(
            "SELECT p.id, p.category_id, p.name, p.icon, p.is_tax_exempt,
                    COALESCE(po.price_override, p.price) AS price, po.stock
               FROM products p
               JOIN product_outlets po ON po.product_id = p.id AND po.vendor_id = p.vendor_id AND po.outlet_id = ?
              WHERE p.vendor_id = ? AND p.is_active = 1 AND po.is_available = 1 AND p.id IN ({$in})
                AND NOT EXISTS (SELECT 1 FROM categories c WHERE c.id = p.category_id AND c.vendor_id = p.vendor_id AND c.is_active = 0)"
        );
        $stmt->execute([$outletId, $this->vendorId, ...array_values($ids)]);
        $catalog = [];
        foreach ($stmt->fetchAll() as $p) {
            $p['groups'] = [];
            $catalog[(int) $p['id']] = $p;
        }

        $stmt = $db->prepare(
            "SELECT g.id AS group_id, g.product_id, g.code AS group_code, g.name AS group_name, g.type, g.is_required,
                    o.id AS option_id, o.code AS option_code, o.label, o.price_delta
               FROM variation_groups g
               LEFT JOIN variation_options o ON o.group_id = g.id AND o.vendor_id = g.vendor_id AND o.is_active = 1
              WHERE g.vendor_id = ? AND g.product_id IN ({$in})
              ORDER BY g.sort_order, g.id, o.sort_order, o.id"
        );
        $stmt->execute([$this->vendorId, ...array_values($ids)]);
        foreach ($stmt->fetchAll() as $r) {
            $pid = (int) $r['product_id'];
            if (!isset($catalog[$pid])) {
                continue;
            }
            $gid = (int) $r['group_id'];
            $catalog[$pid]['groups'][$gid] ??= [
                'code' => $r['group_code'], 'name' => $r['group_name'], 'type' => $r['type'],
                'required' => (int) $r['is_required'] === 1, 'options' => [],
            ];
            if ($r['option_id'] !== null) {
                $catalog[$pid]['groups'][$gid]['options'][(int) $r['option_id']] = [
                    'code' => $r['option_code'], 'label' => $r['label'], 'delta' => $r['price_delta'],
                ];
            }
        }
        return $catalog;
    }

    private function resolveLine(array $catalog, array $item, int $i): array
    {
        $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
        if ($productId === false || !isset($catalog[$productId])) {
            throw JobException::notFound();
        }
        $product = $catalog[$productId];

        $qty = $item['qty'] ?? null;
        if (!is_numeric($qty) || !preg_match('/^\d{1,4}(\.\d{1,2})?$/', (string) $qty) || (float) $qty <= 0 || (float) $qty > self::MAX_QTY) {
            throw new JobException(t('error.validation'), 422, ["items.{$i}.qty" => t('validation.decimal')]);
        }

        $note = trim((string) (is_scalar($item['note'] ?? null) ? $item['note'] : ''));
        if (mb_strlen($note) > 255) {
            throw new JobException(t('error.validation'), 422, ["items.{$i}.note" => t('validation.max', ['max' => 255])]);
        }

        // Pilihan: setiap id mesti milik kumpulan produk INI (dan vendor ini)
        $optionIds = array_values(array_unique(array_map('intval', is_array($item['option_ids'] ?? null) ? $item['option_ids'] : [])));
        $picked = []; // [group_id => [option_id, ...]]
        foreach ($optionIds as $oid) {
            $found = null;
            foreach ($product['groups'] as $gid => $g) {
                if (isset($g['options'][$oid])) {
                    $found = $gid;
                    break;
                }
            }
            if ($found === null) {
                throw new JobException(t('cart.invalid_option', ['product' => $product['name']]), 422);
            }
            $picked[$found][] = $oid;
        }

        $unit = (int) round((float) $product['price'] * 100);
        $sig = [];
        $labels = [];
        $options = [];
        foreach ($product['groups'] as $gid => $g) {
            $chosen = $picked[$gid] ?? [];
            if ($g['required'] && !$chosen) {
                throw new JobException(t('cart.option_required', ['group' => $g['name'], 'product' => $product['name']]), 422);
            }
            if ($g['type'] === 'single' && count($chosen) > 1) {
                throw new JobException(t('cart.option_single', ['group' => $g['name']]), 422);
            }
            // calcUnitPrice(): harga asas + price_delta setiap pilihan (ikut susunan pilihan)
            $codes = [];
            foreach ($g['options'] as $oid => $o) {
                if (!in_array($oid, $chosen, true)) {
                    continue;
                }
                $unit += (int) round((float) $o['delta'] * 100);
                $codes[] = $o['code'];
                $labels[] = $o['label'];
                $options[] = ['group_name' => $g['name'], 'option_label' => $o['label'], 'price_delta' => $o['delta']];
            }
            if ($codes) {
                sort($codes);
                $sig[] = $g['code'] . ':' . implode(',', $codes);
            }
        }
        sort($sig);
        $unit = max(0, $unit); // Math.max(0, price)

        return [
            // makeLineId(): pilihan sama + nota sama = baris sama
            'key'           => $this->lineKey($productId, $sig, $note),
            'product_id'    => $productId,
            'category_id'   => $product['category_id'] === null ? null : (int) $product['category_id'],
            'product_name'  => $product['name'],
            'icon'          => $product['icon'],
            'base_cents'    => (int) round((float) $product['price'] * 100),
            'unit_cents'    => $unit,
            'qty'           => round((float) $qty, 2),
            'variant_label' => $labels ? implode(', ', $labels) : null,
            'option_ids'    => array_merge(...array_values($picked ?: [[]])),
            'options'       => $options,
            'note'          => $note === '' ? null : $note,
            'is_tax_exempt' => (int) $product['is_tax_exempt'] === 1,
            'stock'         => $product['stock'],
        ];
    }

    private function lineKey(int $productId, array $sig, string $note): string
    {
        $key = $productId . '#' . implode('|', $sig);
        return $note === '' ? $key : $key . '~' . md5($note);
    }

    // Diskaun manual juruwang (7.8). Kawalan tetapan dimatikan secara lalai.
    private function manualCents(array $manual, int $base, int $net, array $settings): int
    {
        $value = trim((string) (is_scalar($manual['value'] ?? null) ? $manual['value'] : ''));
        if ($value === '') {
            return 0;
        }
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value)) {
            throw new JobException(t('error.validation'), 422, ['discount' => t('validation.decimal')]);
        }
        if ((float) $value == 0.0) {
            return 0;
        }
        $type = ($manual['type'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
        if ($type === 'percent' && (float) $value > 100) {
            throw new JobException(t('error.validation'), 422, ['discount' => t('validation.max', ['max' => 100])]);
        }
        if ((int) ($settings['manual_discount_needs_approval'] ?? 0) === 1) {
            throw new JobException(t('cart.discount_needs_approval'), 403, ['discount' => t('cart.discount_needs_approval')]);
        }

        $cents = $type === 'percent'
            ? (int) round($base * (float) $value / 100)
            : (int) round((float) $value * 100);
        $cents = min($cents, max(0, $base)); // tidak boleh melebihi subjumlah

        $maxPercent = (float) ($settings['manual_discount_max_percent'] ?? 0);
        if ($maxPercent > 0 && $net > 0 && $cents * 100 > $net * $maxPercent) {
            $message = t('cart.discount_over_limit', ['max' => rtrim(rtrim(number_format($maxPercent, 2, '.', ''), '0'), '.')]);
            throw new JobException($message, 422, ['discount' => $message]);
        }
        return $cents;
    }
}
