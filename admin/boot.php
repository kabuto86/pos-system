<?php
// Permulaan setiap halaman admin kedai (Fasa 6): sesi + peranan admin, DAN
// vendor: VendorScope ditetapkan dari sesi oleh Auth, kedai dipilih disahkan
// milik vendor itu (PELAN.md 3.8). Tiada kedai sah -> pemilih kedai.
//
//   require __DIR__ . '/boot.php';   // memberi $user, $vendor, $outlet

require_once __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['admin'], '../auth/login.php');
if (Auth::outletId() === null) {
    View::redirect('../auth/outlet.php');
}
$vendor = (new Vendor\GetVendorJob(Auth::vendorId()))->handle();
try {
    $outlet = (new Outlet\ValidateOutletJob(Auth::vendorId()))->handle((int) Auth::outletId());
} catch (JobException) {
    View::redirect('../auth/outlet.php'); // kedai sudah ditutup / bukan milik vendor
}
