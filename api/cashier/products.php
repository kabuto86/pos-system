<?php
// GET -> katalog kedai semasa (produk, harga kedai, stok, variasi).
// Kedai dari peranti (PIN) atau pemilih kedai (admin), bukan dari input.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin', 'cashier', 'waiter']);
Api::run(fn () => (new Product\ListProductsJob(Auth::vendorId()))->handle((int) Auth::outletId()));
