<?php
// Titik masuk enjin promosi dalam CalculateCartJob (PELAN.md 7.4 hingga 7.7).
//
// Fasa 3: belum ada promosi aktif, jadi kedua-dua senarai sentiasa kosong.
// Kontraknya ditetapkan SEKARANG supaya Fasa 10 hanya mengisi badan kelas
// ini tanpa menyentuh CalculateCartJob:
//
//   input  $lines  — baris troli selepas langkah 1 (harga unit + variasi),
//                    setiap satu: product_id, category_id, qty, unit_cents, line_cents
//          $day    — business_day (julat tarikh promosi ikut hari perniagaan, 7.7)
//          $now    — jam dinding (happy hour ikut jam sebenar, 7.7)
//   output 'items' — [indeks baris => ['promotion_id', 'promotion_name',
//                    'promotion_type', 'discount_cents']]  (langkah 2:
//                    product_price, product_percent, category_percent, buy_x_get_y)
//          'bill'  — [['promotion_id', 'promotion_name', 'promotion_type',
//                    'discount_cents']]  (langkah 4: bill_percent, bill_fixed),
//                    dikira atas subjumlah SELEPAS promosi item
//
// Peraturan Fasa 10: satu promosi setiap item ikut `priority` menurun,
// kecuali `is_stackable` (7.6). Promosi tidak pernah dikira di pelayar.

namespace Promotion;

class ApplyPromotionsJob
{
    public function __construct(private int $vendorId) {}

    public function handle(int $outletId, string $day, \DateTimeInterface $now, array $lines): array
    {
        return ['items' => [], 'bill' => []];
    }
}
