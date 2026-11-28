<?php
// POST outlet_id -> kedai semasa admin. outlet_id disahkan milik vendor sesi (3.8).
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(function () {
    $outlet = (new Outlet\ValidateOutletJob(Auth::vendorId()))->handle(Request::int('outlet_id'));
    Auth::setOutlet($outlet['id']);
    return ['outlet' => $outlet, 'redirect' => '../admin/index.php'];
});
