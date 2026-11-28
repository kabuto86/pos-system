<?php
// POST {id?, name, is_active} -> cipta / kemas kini kategori.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(function () {
    $id = Request::int('id');
    return (new Product\SaveCategoryJob(Auth::vendorId(), Auth::userId()))->handle($id > 0 ? $id : null, Request::all());
});
