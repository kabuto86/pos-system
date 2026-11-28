<?php
// POST {ids: [..]} -> susunan baharu SEMUA kategori vendor.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new Product\ReorderCategoriesJob(Auth::vendorId()))->handle(Request::input('ids')));
