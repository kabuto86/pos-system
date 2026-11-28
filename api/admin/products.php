<?php
// GET ?q=&category_id=&status=all|low|off&page= -> senarai produk admin (vendor sesi,
// stok kedai dipilih). Juga dipakai carian "tambah pilihan pada produk lain".
require __DIR__ . '/../../core/bootstrap.php';

Auth::api(['admin']);
Api::run(function () {
    $outlet = (new Outlet\ValidateOutletJob(Auth::vendorId()))->handle((int) Auth::outletId());
    return (new Product\ListCatalogJob(Auth::vendorId()))->handle($outlet['id'], [
        'q'           => Request::string('q'),
        'category_id' => Request::int('category_id'),
        'status'      => Request::string('status', 'all'),
    ], Request::int('page', 1), Request::int('per_page', Product\ListCatalogJob::PER_PAGE));
});
