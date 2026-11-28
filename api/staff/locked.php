<?php
// GET outlet_id -> kakitangan PIN yang dikunci (admin)
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(fn () => (new User\ListLockedStaffJob(Auth::vendorId()))
    ->handle(Request::int('outlet_id', (int) Auth::outletId())));
