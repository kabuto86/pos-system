<?php
// POST {id} -> nyahaktif & arkib produk (tidak dipadam; laporan lama kekal).
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new Product\DeleteProductJob(Auth::vendorId(), Auth::userId()))->handle(Request::int('id')));
