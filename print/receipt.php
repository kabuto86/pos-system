<?php
// Halaman cetak resit termal (PROGRES.md Fasa 5) — print/receipt.php?id=123
//
// Halaman kosong: TIADA Bootstrap, tiada navbar, tiada modal. Hanya resit dan
// SATU lembaran gaya ikut paper_width kedai (css/receipt-58mm.css / -80mm.css).
// Juruwang tekan Cetak -> cashier/js/print.js muat halaman ini dalam iframe
// tersembunyi -> iframe.contentWindow.print().
//
// Keselamatan: id datang dari URL, jadi ini sasaran kebocoran paling jelas.
// vendor_id SENTIASA dari sesi; resit vendor lain / kedai lain -> 404 dengan
// mesej sama seperti id tidak wujud. Setiap paparan dikira sebagai satu cetakan
// (RecordReceiptPrintJob): cetakan pertama = asal, seterusnya = SALINAN.
require __DIR__ . '/../core/bootstrap.php';

// Ralat sebagai halaman teks ringkas (bukan redirect ke log masuk di dalam iframe)
$fail = function (int $status, string $message): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="' . e(Lang::current()) . '"><head><meta charset="UTF-8"><title>'
        . e($message) . '</title></head><body><p>' . e($message) . "</p></body></html>\n";
    exit;
};

// Pelayar moden menghantar Sec-Fetch-Site: laman lain tidak boleh memaksa cetakan
// (yang menaikkan kiraan cetak) melalui pautan atau iframe.
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
    $fail(403, t('error.forbidden'));
}

$user = Auth::user();
if ($user === null) {
    $fail(401, t('error.unauthenticated'));
}
if ($user['restricted'] || !in_array($user['role'], ['admin', 'cashier'], true)) {
    $fail(403, t('error.forbidden'));
}

try {
    $id = Request::int('id');
    $vendorId = Auth::vendorId();
    $outletId = Auth::outletId(); // juruwang: kedai peranti; admin: kedai dipilih
    $r = (new Transaction\GetReceiptJob($vendorId))->handle($id, $outletId, true);
    $print = (new Transaction\RecordReceiptPrintJob($vendorId, Auth::userId(), Auth::terminalId()))->handle($id, $outletId);
} catch (JobException $e) {
    $fail($e->status, $e->getMessage());
} catch (Throwable $e) {
    error_log('[KedaiPOS] ' . $e);
    $fail(500, t('error.server'));
}

$L = $r['labels'];
$l = fn (string $key, array $p = []) => Lang::get($key, $p, $r['language']);
$money = fn ($v) => number_format((float) $v, 2, '.', '');
$refund = $r['type'] === 'refund';
$void = $r['void'] !== null;
$copy = $print['copy'];
$topMark = match (true) {
    $void   => $L['void'],
    $refund => $L['refund'],
    $copy   => $L['copy'],
    default => null,
};
$row = function (string $left, string $right, string $class = 'r-row'): void {
    echo '  <div class="' . e($class) . '"><span>' . e($left) . '</span><span>' . e($right) . "</span></div>\n";
};

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store'); // setiap cetakan mesti sampai ke pelayan (kiraan SALINAN)
header('X-Robots-Tag: noindex');
?>
<!DOCTYPE html>
<html lang="<?= e($r['language']) ?>">
<head>
<meta charset="UTF-8">
<title><?= e($L['title']) ?></title>
<link rel="stylesheet" href="../css/receipt-<?= $r['paper_width'] ?>mm.css">
</head>
<body data-paper="<?= $r['paper_width'] ?>" data-copy="<?= $copy ? '1' : '0' ?>">
  <div class="r-shop"><?= e($r['shop_name']) ?></div>
  <div class="r-center"><?php
    $head = array_merge([$r['outlet_name']], $r['address_lines'], $r['shop_phone'] ? [$L['tel'] . ' ' . $r['shop_phone']] : []);
    echo implode('<br>', array_map('e', array_filter($head, fn ($x) => $x !== '')));
  ?></div>
<?php if ($topMark !== null): ?>
  <div class="r-mark"><?= e($topMark) ?></div>
<?php else: ?>
  <hr class="r-rule">
<?php endif; ?>
<?php
$row($L['receipt'], $r['receipt_no']);
if ($refund && $r['ref_receipt_no']) {
    $row($L['original'], $r['ref_receipt_no']);
}
$row($L['date'], $r['date']);
$row($L['cashier'], $r['cashier_name'] !== '' ? $r['cashier_name'] : '-');
if ($r['terminal_name'] !== '') {
    $row($L['terminal'], $r['terminal_name']);
}
if ($r['order_type'] !== 'counter') {
    $row($L['order'], $r['order_label']);
}
?>
  <hr class="r-rule">
<?php
foreach ($r['items'] as $i) {
    $name = $i['product_name'] . ' x' . $i['qty'] . ($i['tax_mark'] ? ' *' : '');
    $row($name, ($refund ? '-' : '') . $money($i['line_total']));
    if ($i['variant_label'] !== null) {
        echo '  <div class="r-sub">' . e($i['variant_label']) . "</div>\n";
    }
    if ($i['note'] !== null) {
        echo '  <div class="r-sub">' . e($i['note']) . "</div>\n";
    }
    if ((float) $i['discount_amount'] > 0) {
        $row($i['promotion_name'] !== '' ? $i['promotion_name'] : $L['promo_discount'], '-' . $money($i['discount_amount']), 'r-row r-sub');
    }
}
?>
  <hr class="r-rule">
<?php
$row($L['subtotal'], $money($r['subtotal']));
if ((float) $r['discount'] > 0) {
    $row($L['discount'], '-' . $money($r['discount']));
}
if ((float) $r['tax_rate'] > 0) {
    $row($L['tax'], $money($r['tax']));
}
if ((float) $r['service_charge'] > 0 || $r['order_type'] === 'dine_in') {
    $row($L['service_charge'], $money($r['service_charge']));
}
if ((float) $r['packaging_fee'] > 0) {
    $row($L['packaging_fee'], $money($r['packaging_fee']));
}
$row($L['total'], $money($r['total']), 'r-row r-total');
if (!$void) {
    $method = $r['payment_label'] !== '' ? $r['payment_label'] : $L['cash'];
    $paid = $r['needs_cash'] && $r['cash_received'] !== null && !$refund ? $r['cash_received'] : $r['total'];
    $row($method, $money($paid));
    if ($r['needs_cash'] && $r['change_amount'] !== null && !$refund) {
        $row($L['change'], $money($r['change_amount']));
    }
}
?>
  <hr class="r-rule">
<?php if ($void): ?>
  <div><?= e($L['void_by']) ?></div>
<?php if ($r['void']['reason'] !== ''): ?>
  <div><?= e($L['void_reason']) ?></div>
<?php endif; ?>
  <div class="r-center r-note"><?= e($L['not_sale']) ?></div>
<?php else: ?>
<?php $foot = array_merge($r['tax_marked'] ? [$L['tax_note']] : [], $r['footer_lines']); ?>
<?php if ($foot): ?>
  <div class="r-center"><?= implode('<br>', array_map('e', $foot)) ?></div>
<?php endif; ?>
<?php if ($copy): ?>
  <div class="r-center r-note"><?= e($l('receipt.reprinted', ['date' => date('d/m/Y H:i', strtotime($print['printed_at']))])) ?><br><?php
    $by = Emoji::strip((string) ($user['full_name'] ?? ''));
    $term = Emoji::strip((string) ($user['terminal']['name'] ?? ''));
    echo e($l('receipt.reprinted_by', ['name' => $term !== '' ? $by . ', ' . $term : $by]));
  ?></div>
  <div class="r-mark"><?= e($L['copy']) ?></div>
<?php endif; ?>
<?php endif; ?>
  <div class="r-gap"></div>
</body>
</html>
