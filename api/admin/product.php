<?php
// GET ?id= -> satu produk + baris setiap kedai. Vendor lain / tiada -> 404.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(fn () => (new Product\GetProductJob(Auth::vendorId()))->handle(Request::int('id')));
