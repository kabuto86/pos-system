<?php
// POST shift_id, closing_cash, note -> tutup syif; beza tunai perlukan catatan
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['cashier']);
Api::run(fn () => (new Shift\CloseShiftJob(Auth::vendorId(), (int) Auth::terminalId()))
    ->handle(Request::int('shift_id'), Request::string('closing_cash'), Request::string('note')));
