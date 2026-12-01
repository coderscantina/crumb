<?php

declare(strict_types=1);

namespace Crumb\Installer;

use App\Actions\Install\CompleteInstall;
use App\Actions\Install\InstallRefused;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Validator;
use PDO;
use Throwable;

/**
 * The web installer's three steps: check the host, collect the settings,
 * install. Plain PHP until the settings are valid, because the app cannot
 * boot without them; then Laravel boots on them in memory and
 * App\Actions\Install\CompleteInstall migrates, creates the first account
 * and writes .env.
 *
 * Every request starts by asking whether crumb is installed, and the answer
 * only ever moves to yes: a .env, an install state in storage, or a
 * database with accounts each refuse. Forms carry a double-submit token
 * against a SameSite=Strict cookie, one install runs at a time under a file
 * lock, and no input names a path: SQLite always lives in
 * database/database.sqlite.
 *
 * Whoever installs becomes root, and the domain is public from the upload
 * on. So the settings step asks for a setup code the installer writes to
 * storage/app/setup/setup-code.txt, outside the document root: only someone
 * with the host's files (FTP, the file manager) can read it. It is deleted
 * once the install is done.
 *
 * Syntax stays at PHP 8.1, so an older host still sees which PHP to pick.
 */
final class Installer
{
    private const COOKIE = 'crumb_install';

    private const SETUP_CODE = '/storage/app/setup/setup-code.txt';

    private const MIN_PHP = '8.5.0';

    private const MIN_MYSQL = '8.0.0';

    private const MIN_MARIADB = '11.0.0';

    /** @var array<string, string> */
    private array $errors = [];

    public function __construct(private readonly string $base) {}

    public function handle(): void
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

        if ($this->installed()) {
            $this->render('installed', 409);

            return;
        }

        $checks = $this->requirements();
        $passed = ! in_array(false, array_column($checks, 'ok'), true);
        $step = ($_GET['step'] ?? '') === 'configure' && $passed ? 'configure' : 'check';

        if ($step === 'configure' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->install();

            return;
        }

        if ($passed) {
            $this->setupCode();
        }

        $this->render($step, $passed ? 200 : 503, ['checks' => $checks, 'values' => $this->defaults()]);
    }

    /**
     * The code that proves access to the host's files, written on first use.
     * Null when it cannot be written, which the check step reports through
     * the writable storage/ check.
     */
    private function setupCode(): ?string
    {
        $path = $this->base.self::SETUP_CODE;

        if (! is_file($path)) {
            if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0700, true)) {
                return null;
            }

            $handle = @fopen($path, 'x');
            if ($handle !== false) {
                fwrite($handle, implode('-', str_split(bin2hex(random_bytes(12)), 6))."\n");
                fclose($handle);
                @chmod($path, 0600);
            }
        }

        $code = @file_get_contents($path);

        return is_string($code) && trim($code) !== '' ? trim($code) : null;
    }

    /** Whether any sign of an install exists. Checked again under the lock. */
    private function installed(): bool
    {
        return is_file($this->base.'/.env')
            || is_file($this->base.'/storage/app/setup/install-state.json');
    }

    private function install(): void
    {
        $values = $this->input();

        if (! $this->tokenMatches()) {
            $this->errors['form'] = 'The form expired. It was sent again with the values below; check them and install.';
            $this->render('configure', 403, ['values' => $values]);

            return;
        }

        $lock = fopen($this->base.'/storage/framework/install.lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->errors['form'] = 'Another install is running right now. Wait a minute and reload.';
            $this->render('configure', 409, ['values' => $values]);

            return;
        }

        try {
            if ($this->installed()) {
                $this->render('installed', 409);

                return;
            }

            $code = $this->setupCode();
            if ($code === null || ! hash_equals($code, strtolower(str_replace(' ', '', $values['setup_code'])))) {
                $this->errors['setup_code'] = 'This is not the setup code. Open storage/app/setup/setup-code.txt in the crumb folder with your FTP program or the host\'s file manager and copy the code from there.';
            }

            $env = $this->validate($values);

            if ($env === null) {
                $this->render('configure', 422, ['values' => $values]);

                return;
            }

            $this->complete($values, $env);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Boots the app on the new settings without writing them, then hands over
     * to CompleteInstall, which writes .env only once everything else worked.
     *
     * @param  array<string, string>  $values
     * @param  array<string, string>  $env
     */
    private function complete(array $values, array $env): void
    {
        foreach ($env as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        try {
            require $this->base.'/vendor/autoload.php';
            $app = require $this->base.'/bootstrap/app.php';
            $app->make(Kernel::class)->bootstrap();

            $owner = Validator::make($values, CompleteInstall::ownerRules());

            if ($owner->fails()) {
                foreach ($owner->errors()->messages() as $field => $messages) {
                    $this->errors[$field] = (string) $messages[0];
                }
                $this->render('configure', 422, ['values' => $values]);

                return;
            }

            $app->make(CompleteInstall::class)->execute(
                ['name' => $values['name'], 'email' => $values['email'], 'password' => $values['password']],
                $env,
            );
        } catch (InstallRefused $refused) {
            $this->render('installed', 409, ['reason' => $refused->getMessage()]);

            return;
        } catch (Throwable $failed) {
            $this->errors['form'] = 'The install stopped: '.$failed->getMessage();
            $this->render('configure', 500, ['values' => $values]);

            return;
        }

        $this->forgetSetupCode();
        $this->render('done', 200, ['url' => $env['APP_URL'], 'base' => $this->base]);
    }

    /**
     * Checks every field, tests the database connection and returns the
     * environment to write, or null with $this->errors filled.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>|null
     */
    private function validate(array $values): ?array
    {
        foreach ($values as $field => $value) {
            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                $this->errors[$field] = 'Line breaks and control characters are not allowed.';
            }
        }

        $url = rtrim($values['app_url'], '/');
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['host'] ?? '') === ''
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            $this->errors['app_url'] = 'Enter the address crumb runs at, such as https://crumb.example.com.';
        }

        $env = [
            'APP_NAME' => 'crumb',
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $url,
            'CRUMB_MODE' => 'shared',
            'LOG_CHANNEL' => 'stack',
            'LOG_STACK' => 'single',
            'SMS_DRIVER' => 'null',
        ];

        $env += $this->validateDatabase($values);
        $env += $this->validateMail($values);

        if (trim($values['name']) === '') {
            $this->errors['name'] = 'Enter your name.';
        }

        if (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $this->errors['email'] = 'Enter the address you sign in with.';
        }

        if ($values['password'] !== $values['password_confirmation']) {
            $this->errors['password'] = 'The two passwords differ.';
        }

        return $this->errors === [] ? $env : null;
    }

    /** Deletes the setup code once the install is done; it proves nothing any more. */
    private function forgetSetupCode(): void
    {
        @unlink($this->base.self::SETUP_CODE);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function validateDatabase(array $values): array
    {
        if ($values['db_connection'] === 'sqlite') {
            if (! extension_loaded('pdo_sqlite')) {
                $this->errors['db_connection'] = 'This PHP has no pdo_sqlite. Pick MySQL or MariaDB.';

                return [];
            }

            $file = $this->base.'/database/database.sqlite';

            if (! is_file($file) && @touch($file) === false) {
                $this->errors['db_connection'] = 'database/database.sqlite cannot be created. Make the database folder writable.';

                return [];
            }

            $this->testDatabase('sqlite:'.$file, null, null);

            return ['DB_CONNECTION' => 'sqlite'];
        }

        // A semicolon would add a parameter to the PDO DSN.
        foreach (['db_host' => 'the database server', 'db_database' => 'the database name'] as $field => $what) {
            if (preg_match('/\A[^;\s]+\z/', $values[$field]) !== 1) {
                $this->errors[$field] = "Enter {$what}, without spaces or semicolons.";
            }
        }

        $port = filter_var($values['db_port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

        if ($port === false) {
            $this->errors['db_port'] = 'Enter a port between 1 and 65535, usually 3306.';
        }

        if ($values['db_username'] === '') {
            $this->errors['db_username'] = 'Enter the database user.';
        }

        if (! extension_loaded('pdo_mysql')) {
            $this->errors['db_connection'] = 'This PHP has no pdo_mysql. Turn it on in the hosting panel.';
        }

        if (array_intersect_key($this->errors, array_flip(['db_connection', 'db_host', 'db_port', 'db_database', 'db_username', 'db_password'])) === []) {
            $this->testDatabase(
                "mysql:host={$values['db_host']};port={$port};dbname={$values['db_database']};charset=utf8mb4",
                $values['db_username'],
                $values['db_password'],
            );
        }

        return [
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $values['db_host'],
            'DB_PORT' => (string) $port,
            'DB_DATABASE' => $values['db_database'],
            'DB_USERNAME' => $values['db_username'],
            'DB_PASSWORD' => $values['db_password'],
        ];
    }

    /** Connects once, checks the server version and that the database holds no crumb accounts. */
    private function testDatabase(string $dsn, ?string $username, ?string $password): void
    {
        try {
            $pdo = new PDO($dsn, $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);

            if (str_starts_with($dsn, 'mysql:')) {
                $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
                [$name, $minimum] = stripos($version, 'mariadb') !== false ? ['MariaDB', self::MIN_MARIADB] : ['MySQL', self::MIN_MYSQL];

                if (version_compare($version, $minimum, '<')) {
                    $this->errors['db_connection'] = "crumb needs {$name} {$minimum} or later; this server runs {$version}.";

                    return;
                }

                $hasUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn() !== false;
            } else {
                $hasUsers = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn() !== false;
            }

            if ($hasUsers && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                $this->errors['db_connection'] = 'This database holds a crumb install already. Use an empty database.';
            }
        } catch (Throwable $failed) {
            $this->errors['db_connection'] = 'The database did not answer: '.$failed->getMessage();
        }
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function validateMail(array $values): array
    {
        if (filter_var($values['mail_from'], FILTER_VALIDATE_EMAIL) === false) {
            $this->errors['mail_from'] = 'Enter the address crumb sends from.';
        }

        $env = ['MAIL_MAILER' => $values['mail_mailer'], 'MAIL_FROM_ADDRESS' => $values['mail_from'], 'MAIL_FROM_NAME' => 'crumb'];

        if ($values['mail_mailer'] !== 'smtp') {
            return $env;
        }

        if (preg_match('/\A[^\s]+\z/', $values['mail_host']) !== 1) {
            $this->errors['mail_host'] = 'Enter the mail server, such as smtp.example.com.';
        }

        $port = filter_var($values['mail_port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

        if ($port === false) {
            $this->errors['mail_port'] = 'Enter a port between 1 and 65535, usually 587 or 465.';
        }

        return $env + [
            'MAIL_HOST' => $values['mail_host'],
            'MAIL_PORT' => (string) $port,
            'MAIL_USERNAME' => $values['mail_username'],
            'MAIL_PASSWORD' => $values['mail_password'],
        ];
    }

    /**
     * Every field the form posts, as strings; anything else in the request is
     * ignored, and a choice outside its list falls back to the default.
     *
     * @return array<string, string>
     */
    private function input(): array
    {
        $values = $this->defaults();

        foreach (array_keys($values) as $field) {
            $value = $_POST[$field] ?? null;

            if (is_string($value)) {
                $values[$field] = str_contains($field, 'password') ? $value : trim($value);
            }
        }

        $values['db_connection'] = in_array($values['db_connection'], ['mysql', 'sqlite'], true) ? $values['db_connection'] : 'mysql';
        $values['mail_mailer'] = in_array($values['mail_mailer'], ['smtp', 'sendmail', 'log'], true) ? $values['mail_mailer'] : 'smtp';

        return $values;
    }

    /** @return array<string, string> */
    private function defaults(): array
    {
        $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' || ($_SERVER['REQUEST_SCHEME'] ?? '') === 'https';
        $host = preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        return [
            'setup_code' => '',
            'app_url' => ($https ? 'https://' : 'http://').$host,
            'db_connection' => 'mysql',
            'db_host' => 'localhost',
            'db_port' => '3306',
            'db_database' => '',
            'db_username' => '',
            'db_password' => '',
            'mail_mailer' => 'smtp',
            'mail_host' => '',
            'mail_port' => '587',
            'mail_username' => '',
            'mail_password' => '',
            'mail_from' => '',
            'name' => '',
            'email' => '',
            'password' => '',
            'password_confirmation' => '',
        ];
    }

    /**
     * @return array<int, array{label: string, ok: bool, detail: string}>
     */
    private function requirements(): array
    {
        $checks = [[
            'label' => 'PHP '.self::MIN_PHP.' or later',
            'ok' => version_compare(PHP_VERSION, self::MIN_PHP, '>='),
            'detail' => 'This host runs PHP '.PHP_VERSION.'. Pick PHP 8.5 for this domain in the hosting panel.',
        ]];

        $missing = array_values(array_filter($this->extensions(), fn (string $extension): bool => ! extension_loaded($extension)));
        $checks[] = [
            'label' => 'PHP extensions',
            'ok' => $missing === [],
            'detail' => 'Missing: '.implode(', ', $missing).'. Turn them on in the hosting panel.',
        ];
        $checks[] = [
            'label' => 'A database driver',
            'ok' => extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'),
            'detail' => 'Turn on pdo_mysql in the hosting panel.',
        ];

        $incomplete = array_values(array_filter(
            ['vendor/autoload.php', 'public/build/manifest.json', 'packages/runtime/dist/manifest.json', 'artisan'],
            fn (string $file): bool => ! is_file($this->base.'/'.$file),
        ));
        $checks[] = [
            'label' => 'Every file uploaded',
            'ok' => $incomplete === [],
            'detail' => 'Missing: '.implode(', ', $incomplete).'. Upload the whole crumb folder from the zip again.',
        ];

        $readonly = array_values(array_filter(
            ['.', 'storage', 'storage/app', 'storage/framework', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache', 'database', 'public/crumb'],
            fn (string $directory): bool => ! is_dir($this->base.'/'.$directory) || ! is_writable($this->base.'/'.$directory),
        ));
        $checks[] = [
            'label' => 'Writable folders',
            'ok' => $readonly === [],
            'detail' => 'PHP cannot write to: '.implode(', ', array_map(fn (string $d): string => $d === '.' ? 'the crumb folder itself' : $d, $readonly)).'. Allow writing in your FTP program or file manager.',
        ];

        // With the app folder inside the document root, .env and storage would
        // be served to anyone who asks for them.
        $root = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $base = (string) realpath($this->base);
        $exposed = $root !== false && $root !== realpath($this->base.'/public')
            && ($base === $root || str_starts_with($base.DIRECTORY_SEPARATOR, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR));
        $checks[] = [
            'label' => 'Document root on the public folder',
            'ok' => ! $exposed,
            'detail' => 'The domain serves the whole crumb folder, so the settings this installer writes would be public. Point the domain\'s document root at the public folder inside it.',
        ];

        return $checks;
    }

    /**
     * The extensions the installed packages ask for, read from Composer's own
     * record so the list follows the dependencies.
     *
     * @return array<int, string>
     */
    private function extensions(): array
    {
        $installed = json_decode((string) @file_get_contents($this->base.'/vendor/composer/installed.json'), true);
        $root = json_decode((string) @file_get_contents($this->base.'/composer.json'), true);
        $required = array_keys($root['require'] ?? []);

        foreach ($installed['packages'] ?? [] as $package) {
            $required = [...$required, ...array_keys($package['require'] ?? [])];
        }

        $extensions = [];

        foreach ($required as $name) {
            if (str_starts_with($name, 'ext-')) {
                $extensions[] = strtolower(substr($name, 4));
            }
        }

        $extensions = array_values(array_unique([...$extensions, 'ctype', 'curl', 'dom', 'fileinfo', 'mbstring', 'openssl', 'pdo', 'tokenizer']));
        sort($extensions);

        return $extensions;
    }

    /** The form's token, set once per browser as a SameSite=Strict cookie. */
    private function token(): string
    {
        $cookie = $_COOKIE[self::COOKIE] ?? '';

        if (is_string($cookie) && preg_match('/\A[0-9a-f]{64}\z/', $cookie) === 1) {
            return $cookie;
        }

        $token = bin2hex(random_bytes(32));
        $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off';
        setcookie(self::COOKIE, $token, ['path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Strict']);
        $_COOKIE[self::COOKIE] = $token;

        return $token;
    }

    private function tokenMatches(): bool
    {
        $cookie = $_COOKIE[self::COOKIE] ?? null;
        $field = $_POST['_token'] ?? null;
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;

        if (is_string($origin) && $origin !== 'null' && parse_url($origin, PHP_URL_HOST) !== parse_url('//'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
            return false;
        }

        return is_string($cookie) && is_string($field) && strlen($cookie) === 64 && hash_equals($cookie, $field);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $view, int $status, array $data = []): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');

        $page = new Page($view, $data, $this->errors, $view === 'configure' ? $this->token() : '', (string) file_get_contents(__DIR__.'/mark.svg'));

        require __DIR__.'/page.php';
    }
}

/**
 * What the template needs, with escaping close at hand.
 */
final class Page
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $errors
     */
    public function __construct(
        public readonly string $view,
        public readonly array $data,
        public readonly array $errors,
        public readonly string $token,
        public readonly string $mark,
    ) {}

    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** A posted value to show again; passwords are never sent back. */
    public function value(string $field): string
    {
        $values = $this->data['values'] ?? [];

        return str_contains($field, 'password') || ! is_array($values) ? '' : self::e((string) ($values[$field] ?? ''));
    }

    public function checked(string $field, string $option): string
    {
        $values = $this->data['values'] ?? [];

        return is_array($values) && ($values[$field] ?? null) === $option ? ' checked' : '';
    }

    public function error(string $field): ?string
    {
        return isset($this->errors[$field]) ? self::e($this->errors[$field]) : null;
    }

    /** The attributes that tie a field to its error. */
    public function invalid(string $field): string
    {
        return isset($this->errors[$field]) ? ' aria-invalid="true" aria-describedby="'.$field.'-error"' : '';
    }
}
