<?php
// GET ?product_id= -> kumpulan & pilihan produk (termasuk tidak aktif). Vendor lain -> 404.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(fn () => (new Variation\GetVariationsJob(Auth::vendorId()))->handle(Request::int('product_id')));
