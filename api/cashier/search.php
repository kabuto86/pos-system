<?php
// GET ?q= -> carian pantas produk kedai semasa (nama / barcode / SKU).
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin', 'cashier', 'waiter']);
Api::run(fn () => (new Product\SearchProductsJob(Auth::vendorId()))
    ->handle((int) Auth::outletId(), Request::query('q', '')));
