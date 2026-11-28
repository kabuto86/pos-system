<?php
// POST user_id -> buka kunci PIN kakitangan (admin, 4.2)
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(fn () => (new User\UnlockUserJob(Auth::vendorId()))->handle(Request::int('user_id')));
