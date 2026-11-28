<?php
// POST opening_float -> buka syif. Kedai & kaunter dari sesi PIN, bukan input.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
$user = Auth::api(['cashier']);
Api::run(fn () => (new Shift\OpenShiftJob(Auth::vendorId(), (int) Auth::outletId(), (int) Auth::terminalId(), $user['id']))
    ->handle(Request::string('opening_float')));
