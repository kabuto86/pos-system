<?php
// POST {product_id, groups: [...]} -> simpan semua kumpulan & pilihan produk.
// Kod dijana dari label dan dikunci; beza harga negatif dibenarkan.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new Variation\SaveVariationsJob(Auth::vendorId(), Auth::userId()))
    ->handle(Request::int('product_id'), Request::input('groups')));
