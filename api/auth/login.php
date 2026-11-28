<?php
// POST email, password -> sesi admin/superadmin (PELAN.md 4.1, 4.5)
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Api::run(function () {
    $job = new Auth\LoginJob(new Auth\ThrottleJob(Api::ip(), Api::userAgent()));
    $result = $job->handle(Request::string('email'), (string) Request::input('password', ''));

    // Satu kedai sahaja -> terus dipilih; lebih -> pemilih kedai
    $outlets = $result['outlets'];
    Auth::login($result['user'], 'password', [
        'restricted' => $result['restricted'],
        'outlet_id'  => count($outlets) === 1 ? $outlets[0]['id'] : null,
    ]);
    return ['redirect' => Auth::home(Auth::user())];
});
