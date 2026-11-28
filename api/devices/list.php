<?php
// GET outlet_id -> peranti satu kedai (admin)
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(fn () => (new Terminal\ListTerminalsJob(Auth::vendorId()))
    ->handle(Request::int('outlet_id', (int) Auth::outletId())));
