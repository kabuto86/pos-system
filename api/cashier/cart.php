<?php
// POST items[], discount{type,value} -> jumlah troli dikira pelayan.
// Pelayar hanya memaparkan angka ini; harga dari pelayar diabaikan (PELAN.md 7.4).
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin', 'cashier']);
Api::run(fn () => (new Cart\CalculateCartJob(Auth::vendorId()))->handle(
    (int) Auth::outletId(),
    (array) Request::input('items', []),
    (array) Request::input('discount', [])
));
