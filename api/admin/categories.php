<?php
// GET -> kategori vendor sesi + bilangan produk.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(fn () => (new Product\ListCategoriesJob(Auth::vendorId()))->handle());
