<?php
// GET shift_id -> ringkasan syif kaunter peranti ini sahaja (juruwang)
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['cashier']);
Api::run(fn () => (new Shift\ShiftReportJob(Auth::vendorId()))
    ->handle(Request::int('shift_id'), (int) Auth::terminalId()));
