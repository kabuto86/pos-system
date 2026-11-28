<?php
// POST terminal_id -> batalkan pendaftaran peranti dari jauh (4.3)
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new Auth\RevokeDeviceJob(Auth::vendorId()))->handle(Request::int('terminal_id')));
