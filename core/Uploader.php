<?php
// Muat naik gambar produk (PELAN.md 3.7, 11).
//
// - Jenis disahkan dengan finfo (kandungan fail), BUKAN sambungan atau
//   Content-Type dari pelayar: JPG, PNG, WEBP sahaja
// - Maksimum 2MB
// - Nama fail = hash rawak; sambungan dari jenis sebenar
// - Disimpan dalam uploads/products/{vendor_id}/ — folder vendor sendiri
//
//   $path = Uploader::productImage($vendorId, $_FILES['image']);  // 'uploads/products/1/ab12….jpg'

class Uploader
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    // Pulangkan laluan relatif kepada akar projek. Buang JobException 422 jika ditolak.
    public static function productImage(int $vendorId, mixed $file): string
    {
        $tmp = self::check($file);
        $ext = self::TYPES[self::mime($tmp)];

        $dir = 'uploads/products/' . $vendorId;
        if (!is_dir(APP_ROOT . '/' . $dir) && !mkdir(APP_ROOT . '/' . $dir, 0775, true) && !is_dir(APP_ROOT . '/' . $dir)) {
            throw new RuntimeException('Folder muat naik tidak dapat dicipta: ' . $dir);
        }
        $path = $dir . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $moved = is_uploaded_file($tmp) ? move_uploaded_file($tmp, APP_ROOT . '/' . $path) : rename($tmp, APP_ROOT . '/' . $path);
        if (!$moved) {
            throw new RuntimeException('Fail muat naik tidak dapat disimpan.');
        }
        @chmod(APP_ROOT . '/' . $path, 0644);
        return $path;
    }

    // Padam fail lama — hanya jika ia memang dalam folder vendor ini.
    public static function deleteProductImage(int $vendorId, ?string $path): void
    {
        if ($path === null || !preg_match('#^uploads/products/' . $vendorId . '/[a-f0-9]{32}\.(jpg|png|webp)$#', $path)) {
            return;
        }
        $full = APP_ROOT . '/' . $path;
        if (is_file($full)) {
            @unlink($full);
        }
    }

    // Semakan umum untuk sebarang fail muat naik (gambar & CSV). Pulangkan laluan sementara.
    public static function check(mixed $file, int $maxBytes = self::MAX_BYTES, string $field = 'image'): string
    {
        if (!is_array($file) || !isset($file['error'], $file['tmp_name']) || is_array($file['error'])) {
            throw new JobException(t('error.validation'), 422, [$field => t('upload.missing')]);
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new JobException(t('error.validation'), 422, [$field => t('upload.too_large', ['max' => self::megabytes($maxBytes)])]);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_file($file['tmp_name'])) {
            throw new JobException(t('error.validation'), 422, [$field => t('upload.missing')]);
        }
        $size = filesize($file['tmp_name']);
        if ($size === false || $size === 0) {
            throw new JobException(t('error.validation'), 422, [$field => t('upload.missing')]);
        }
        if ($size > $maxBytes) {
            throw new JobException(t('error.validation'), 422, [$field => t('upload.too_large', ['max' => self::megabytes($maxBytes)])]);
        }
        return $file['tmp_name'];
    }

    private static function mime(string $tmp): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!isset(self::TYPES[$mime])) {
            throw new JobException(t('error.validation'), 422, ['image' => t('upload.bad_type')]);
        }
        // Lapisan kedua: imej mesti boleh dibaca sebagai gambar sebenar.
        if (@getimagesize($tmp) === false) {
            throw new JobException(t('error.validation'), 422, ['image' => t('upload.bad_type')]);
        }
        return $mime;
    }

    private static function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1, '.', ''), '0'), '.') . 'MB';
    }
}
