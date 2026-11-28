<?php
// Token CSRF satu setiap sesi (PELAN.md 13). Setiap POST mesti membawanya,
// sama ada dalam pengepala X-CSRF-Token (fetch) atau medan _csrf (borang).

class Csrf
{
    public static function token(): string
    {
        Auth::start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function valid(): bool
    {
        Auth::start();
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
        $known = $_SESSION['csrf'] ?? '';
        return is_string($sent) && $known !== '' && hash_equals($known, $sent);
    }
}
