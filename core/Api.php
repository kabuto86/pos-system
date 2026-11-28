<?php
// Pembantu kecil untuk fail api/ supaya kekal nipis (PELAN.md 2):
//
//   Api::post();                        // POST + CSRF sahaja
//   $user = Auth::api(['admin']);       // sesi + peranan
//   Api::run(fn () => (new SomeJob(Auth::vendorId()))->handle(...));

class Api
{
    public static function post(): void
    {
        if (!Request::isPost()) {
            Response::error(t('error.method'), 405);
        }
        if (!Csrf::valid()) {
            Response::error(t('error.csrf'), 403);
        }
    }

    public static function run(callable $work): never
    {
        try {
            Response::ok($work());
        } catch (JobException $e) {
            Response::error($e->getMessage(), $e->status, $e->fields);
        } catch (Throwable $e) {
            error_log('[KedaiPOS] ' . $e);
            Response::error(t('error.server'), 500);
        }
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }
}
