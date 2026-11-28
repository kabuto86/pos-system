<?php
// Kuki peranti berdaftar (PELAN.md 4.3). Kuki menyimpan token mentah;
// pangkalan data hanya menyimpan SHA-256 token itu (terminals.device_token_hash).
// Token sendiri tidak memberi capaian data: ia hanya menentukan kedai dan
// membenarkan skrin PIN.

class Device
{
    public const COOKIE = 'kp_device';
    private const LIFETIME = 5 * 365 * 24 * 3600; // jangka panjang: sehingga dibatalkan admin

    public static function token(): ?string
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) ? $token : null;
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function remember(string $token): void
    {
        setcookie(self::COOKIE, $token, [
            'expires'  => time() + self::LIFETIME,
            'path'     => '/',
            'secure'   => Auth::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $token;
    }

    public static function forget(): void
    {
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
        unset($_COOKIE[self::COOKIE]);
    }
}
