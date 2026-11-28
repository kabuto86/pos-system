<?php
// POST {id?, name, icon, category_id, unit, barcode, sku, price, cost_price,
//       is_tax_exempt, is_active, outlets: [{outlet_id, price_override, min_stock, is_available, stock?}]}
// id kosong = cipta. Barcode/SKU berulang -> 422 dengan mesej medan.
require __DIR__ . '/../../core/bootstrap.php';

Api::post();
Auth::api(['admin']);
Api::run(function () {
    $id = Request::int('id');
    return (new Product\SaveProductJob(Auth::vendorId(), Auth::userId()))->handle($id > 0 ? $id : null, Request::all());
});
