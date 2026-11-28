<?php
// POST outlet_id, terminal_id | (name, type) -> daftar peranti INI (4.3).
// Selepas didaftar, sesi admin ditamatkan: peranti kongsi terus ke skrin PIN.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
$admin = Auth::api(['admin']);
Api::run(function () use ($admin) {
    $terminalId = Request::int('terminal_id');
    $result = (new Auth\RegisterDeviceJob(Auth::vendorId(), $admin['id']))->handle(
        Request::int('outlet_id'),
        $terminalId > 0 ? $terminalId : null,
        Request::string('name'),
        Request::string('type', 'cashier')
    );
    Device::remember($result['token']);
    Auth::logout();
    return ['terminal' => $result['terminal'], 'redirect' => '../cashier/login.php'];
});
