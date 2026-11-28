<?php
// GET -> syif terbuka kaunter peranti ini (juruwang)
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['cashier']);
Api::run(fn () => (new Shift\CurrentShiftJob(Auth::vendorId()))->handle((int) Auth::terminalId()));
