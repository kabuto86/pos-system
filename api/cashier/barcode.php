<?php
// GET ?code= -> satu produk kedai semasa ikut barcode (imbas). 404 jika tiada.
// Vendor dari sesi, kedai dari peranti/pemilih kedai — bukan dari input.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin', 'cashier', 'waiter']);
Api::run(fn () => (new Product\FindByBarcodeJob(Auth::vendorId()))
    ->handle((int) Auth::outletId(), Request::query('code', '')));
