<?php
// Pembantu halaman PHP: escape output (PELAN.md 13) dan kepala/kaki HTML
// yang sama untuk setiap skrin. Gaya: Bootstrap + css/theme.css sahaja.

class View
{
    // $styles: lembaran gaya tambahan projek (cth. css/receipt.css), relatif kepada $root.
    public static function head(string $title, string $root = '..', array $styles = [], string $bodyClass = ''): void
    {
        $extra = '';
        foreach ($styles as $href) {
            $extra .= '<link rel="stylesheet" href="' . e($root . '/' . $href) . "\">\n";
        }
        $bodyAttr = $bodyClass === '' ? '' : ' class="' . e($bodyClass) . '"';
        $lang = e(Lang::current());
        $title = e($title);
        $csrf = e(Csrf::token());
        $network = e(t('error.network'));
        echo <<<HTML
<!DOCTYPE html>
<html lang="{$lang}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{$csrf}">
<title>KedaiPOS — {$title}</title>
<link rel="stylesheet" href="{$root}/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="{$root}/vendor/fontawesome/css/all.min.css">
<link rel="stylesheet" href="{$root}/css/theme.css">
{$extra}</head>
<body{$bodyAttr} data-network-error="{$network}">

HTML;
    }

    public static function foot(array $scripts = [], string $root = '..'): void
    {
        echo "\n<script src=\"{$root}/vendor/bootstrap/bootstrap.bundle.min.js\"></script>\n";
        echo "<script src=\"{$root}/js/api.js\"></script>\n";
        foreach ($scripts as $src) {
            echo '<script src="' . e($src) . "\"></script>\n";
        }
        echo "</body>\n</html>\n";
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('qty')) {
    // Kuantiti/stok DECIMAL(10,2) untuk paparan: "12.00" -> "12", "1.50" -> "1.5".
    function qty(mixed $value): string
    {
        $s = (string) $value;
        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }
}
