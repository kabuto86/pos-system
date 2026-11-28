<?php
// POST -> tamatkan sesi. Kuki peranti kekal: peranti masih berdaftar.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
$home = (Auth::user()['method'] ?? '') === 'pin' ? '../cashier/login.php' : '../auth/login.php';
Auth::logout();
Response::ok(['redirect' => $home]);
