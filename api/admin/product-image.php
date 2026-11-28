<?php
// POST multipart {id, image} -> muat naik gambar (JPG/PNG/WEBP, maks 2MB, finfo).
// POST {id, remove: 1}        -> buang gambar.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(function () {
    $file = Request::int('remove') === 1 ? null : ($_FILES['image'] ?? []);
    return (new Product\UploadProductImageJob(Auth::vendorId(), Auth::userId()))->handle(Request::int('id'), $file);
});
