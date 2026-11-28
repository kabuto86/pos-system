<?php
// GET -> peranti ini + senarai nama kakitangan. Peranti dari kuki, bukan input (4.3).
require __DIR__ . '/../../core/bootstrap.php';

Api::run(function () {
    $terminal = (new Auth\ResolveDeviceJob())->handle(Device::token());
    if ($terminal === null) {
        throw new JobException(t('device.not_registered'), 403);
    }
    $staff = (new Auth\ListPinStaffJob((int) $terminal['vendor_id'], (int) $terminal['outlet_id']))->handle($terminal['type']);
    return ['terminal' => array_diff_key($terminal, ['vendor_id' => 1]), 'staff' => $staff];
});
