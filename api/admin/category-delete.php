<?php
// POST {id} -> padam kategori KOSONG sahaja (409 jika masih ada produk).
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new Product\DeleteCategoryJob(Auth::vendorId(), Auth::userId()))->handle(Request::int('id')));
