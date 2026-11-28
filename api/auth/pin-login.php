<?php
// POST user_id, pin -> sesi juruwang/waiter. HANYA pada peranti berdaftar (4.2).
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Api::run(function () {
    $terminal = (new Auth\ResolveDeviceJob())->handle(Device::token());
    if ($terminal === null) {
        throw new JobException(t('device.not_registered'), 403);
    }
    $throttle = new Auth\ThrottleJob(Api::ip(), Api::userAgent());
    $user = (new Auth\PinLoginJob((int) $terminal['vendor_id'], $terminal, $throttle))
        ->handle(Request::int('user_id'), Request::string('pin'));

    Auth::login($user, 'pin', ['outlet_id' => (int) $terminal['outlet_id'], 'terminal_id' => (int) $terminal['id']]);
    return ['redirect' => Auth::home(Auth::user())];
});
