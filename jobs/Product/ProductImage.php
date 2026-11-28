<?php
// Rantai jatuh balik gambar produk (PELAN.md 11), satu tempat untuk semua skrin:
//   1. image_path ada, dalam folder vendor sendiri, dan fail wujud -> gambar
//   2. tiada gambar tetapi icon ada -> emoji (dipapar oleh skrin)
//   3. kedua-dua tiada -> assets/img/product-default.png

namespace Product;

class ProductImage
{
    public const DEFAULT = 'assets/img/product-default.png';

    // URL gambar dimuat naik, atau null. $root: laluan relatif ke akar projek dari halaman.
    public static function url(int $vendorId, ?string $path, string $root = '..'): ?string
    {
        if ($path === null || $path === '' || !str_starts_with($path, "uploads/products/{$vendorId}/")) {
            return null;
        }
        return is_file(APP_ROOT . '/' . $path) ? $root . '/' . $path : null;
    }

    public static function defaultUrl(string $root = '..'): string
    {
        return $root . '/' . self::DEFAULT;
    }
}
