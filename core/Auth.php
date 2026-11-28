<?php
// Sesi pengguna (PELAN.md 3.1, 4, 5).
//
// Sesi menyimpan vendor_id, user_id, role, language. vendor_id SENTIASA
// diambil dari baris pengguna dalam pangkalan data semasa log masuk, tidak
// pernah dari borang. Setiap permintaan mengesahkan semula sesi (pengguna
// masih aktif, langganan, peranti PIN masih berdaftar), kemudian menetapkan
// VendorScope. Job menerima vendor_id dari sini melalui constructor (3.2).
//
//   $user = Auth::api(['admin']);                     // api/: 401/403 JSON
//   $user = Auth::page(['cashier'], 'login.php');     // halaman: redirect

class Auth
{
    public const ROLES = ['superadmin', 'admin', 'cashier', 'waiter'];

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI === 'cli' && !isset($_SERVER['REQUEST_METHOD'])) {
            $_SESSION ??= []; // ujian CLI: tiada kuki, tiada pengepala
            return;
        }
        session_name('kp_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? null) == 443;
    }

    // $user: baris dari LoginJob / PinLoginJob, bukan input pelayar.
    public static function login(array $user, string $method, array $context = []): void
    {
        self::start();
        $csrf = $_SESSION['csrf'] ?? null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true); // PELAN.md 4.5
        }
        $_SESSION = [
            'csrf'        => $csrf ?? bin2hex(random_bytes(32)),
            'user_id'     => (int) $user['id'],
            'vendor_id'   => $user['vendor_id'] === null ? null : (int) $user['vendor_id'],
            'role'        => $user['role'],
            'language'    => $user['language'] ?? Lang::DEFAULT,
            'method'      => $method, // 'password' | 'pin'
            'outlet_id'   => $context['outlet_id'] ?? null,
            'terminal_id' => $context['terminal_id'] ?? null,
            'restricted'  => (bool) ($context['restricted'] ?? false),
        ];
        self::$loaded = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$user = null;
        self::$loaded = true;
        VendorScope::clear();
    }

    // Pengguna semasa, disahkan semula setiap permintaan. null = tiada sesi sah.
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        self::start();

        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $user = (new Auth\LoadSessionJob())->handle(
            (int) $_SESSION['user_id'],
            $_SESSION['vendor_id'] ?? null,
            (string) ($_SESSION['method'] ?? ''),
            $_SESSION['terminal_id'] ?? null,
            Device::token()
        );
        if ($user === null) {
            self::logout();
            return null;
        }

        $_SESSION['restricted'] = $user['restricted'];
        $user['outlet_id'] = $user['outlet_id'] ?? ($_SESSION['outlet_id'] ?? null);
        if ($user['vendor_id'] !== null) {
            VendorScope::set((int) $user['vendor_id']);
        }
        Lang::use($user['language'] ?: Lang::DEFAULT);
        return self::$user = $user;
    }

    // Untuk api/. Menyorok butang di UI bukan kawalan keselamatan (PELAN.md 5).
    public static function api(array $roles, bool $allowRestricted = false): array
    {
        $user = self::user();
        if ($user === null) {
            Response::error(t('error.unauthenticated'), 401);
        }
        if ($user['restricted'] && !$allowRestricted) {
            Response::error(t('auth.subscription_ended'), 403);
        }
        if (!in_array($user['role'], $roles, true)) {
            Response::forbidden();
        }
        return $user;
    }

    // Untuk halaman satu tingkat di bawah akar (auth/, admin/, cashier/ ...).
    public static function page(array $roles, string $loginUrl, bool $allowRestricted = false): array
    {
        $user = self::user();
        if ($user === null) {
            View::redirect($loginUrl);
        }
        if ($user['restricted'] && !$allowRestricted) {
            View::redirect('../admin/subscription.php');
        }
        if (!in_array($user['role'], $roles, true)) {
            View::redirect(self::home($user));
        }
        return $user;
    }

    // Halaman permulaan setiap peranan, relatif kepada halaman satu tingkat.
    public static function home(array $user): string
    {
        if ($user['restricted'] ?? false) {
            return '../admin/subscription.php';
        }
        return match ($user['role']) {
            'superadmin' => '../superadmin/index.php',
            'admin'      => empty($user['outlet_id']) ? '../auth/outlet.php' : '../admin/index.php',
            'cashier'    => '../cashier/shift.php',
            'waiter'     => '../waiter/index.php',
        };
    }

    public static function vendorId(): int
    {
        return VendorScope::id(); // superadmin tiada vendor: gagal serta-merta
    }

    public static function userId(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    public static function outletId(): ?int
    {
        $id = self::user()['outlet_id'] ?? null;
        return $id === null ? null : (int) $id;
    }

    public static function terminalId(): ?int
    {
        $id = self::user()['terminal_id'] ?? null;
        return $id === null ? null : (int) $id;
    }

    // Panggil HANYA selepas ValidateOutletJob mengesahkan outlet milik vendor sesi.
    public static function setOutlet(int $outletId): void
    {
        self::start();
        $_SESSION['outlet_id'] = $outletId;
        if (self::$user !== null) {
            self::$user['outlet_id'] = $outletId;
        }
    }

    // Untuk ujian CLI sahaja.
    public static function reset(): void
    {
        self::$user = null;
        self::$loaded = false;
        $_SESSION = [];
        VendorScope::clear();
    }
}
