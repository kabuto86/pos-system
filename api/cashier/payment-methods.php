<?php
// GET -> kaedah bayaran. Endpoint bayaran: waiter DITOLAK 403 (PELAN.md 5, 13).
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin', 'cashier']);
Api::run(fn () => (new Payment\ListPaymentMethodsJob(Auth::vendorId()))->handle());
