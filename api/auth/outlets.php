<?php
// GET -> kedai milik vendor sesi (pemilih kedai)
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(fn () => (new Outlet\ListOutletsJob(Auth::vendorId()))->handle());
