<?php
// GET id -> butiran resit (pratonton & cetak semula). Resit kedai/vendor lain -> 404.
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin', 'cashier']);
Api::run(fn () => (new Transaction\GetReceiptJob(Auth::vendorId()))->handle(Request::int('id'), Auth::outletId()));
