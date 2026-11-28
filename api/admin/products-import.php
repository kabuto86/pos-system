<?php
// POST multipart {file, mode: preview|import, dup: update|skip, outlet_id, checksum}
// preview: tiada apa disimpan. import: checksum mesti sepadan dengan pratonton.
// outlet_id (kedai stok awal) disahkan milik vendor dalam job.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new Product\ImportProductsCsvJob(Auth::vendorId(), Auth::userId()))->handle(
    $_FILES['file'] ?? [],
    Request::string('mode', 'preview'),
    Request::string('dup', 'update'),
    Request::int('outlet_id'),
    Request::string('checksum')
));
