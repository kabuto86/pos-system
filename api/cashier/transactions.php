<?php
// GET status, q, offset -> sejarah transaksi syif semasa kaunter ini.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin', 'cashier']);
Api::run(fn () => (new Transaction\ListTransactionsJob(Auth::vendorId()))->handle(
    (int) Auth::outletId(),
    Auth::terminalId(),
    Request::string('status', 'all'),
    Request::string('q'),
    Request::int('offset')
));
