<?php
// POST items[], discount, payment_method_id, cash_received -> jualan kaunter.
// Endpoint bayaran: waiter DITOLAK 403 (PELAN.md 5, 13). Kedai, kaunter &
// syif dari sesi peranti; vendor dari sesi (3.1).
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
$user = Auth::api(['admin', 'cashier']);
$cash = Request::input('cash_received');
Api::run(fn () => (new Transaction\CheckoutCounterJob(Auth::vendorId(), Auth::outletId(), Auth::terminalId(), $user['id']))->handle(
    (array) Request::input('items', []),
    (array) Request::input('discount', []),
    Request::int('payment_method_id'),
    is_scalar($cash) && $cash !== '' ? trim((string) $cash) : null
));
