<?php
/**
 * Central CSRF protection for the admin area.
 *
 * Every admin module includes admin/default/session_check.inc.php, which calls
 * AdminCsrf::enforce(). Requests that can change data (anything but GET, HEAD
 * and OPTIONS) must:
 *  - come from the same site: the Origin header (or Referer when Origin is
 *    missing) has to match this host, and
 *  - carry a valid token when one is sent: header X-CSRF-Token or form field
 *    _csrf_admin (js/gui.js adds it to every AJAX call and POST form).
 * A request without Origin, Referer and token is refused.
 *
 * The token lives in the admin session and is handed to the page in a
 * script-readable cookie (double submit), so no template or module has to be
 * changed to receive it.
 */

namespace SLiMS;

class AdminCsrf
{
    public const COOKIE = 'slims_csrf';
    public const HEADER = 'X-CSRF-Token';
    public const FIELD = '_csrf_admin';
    private const SESSION_KEY = 'admin_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /** make the token readable by js/gui.js */
    private static function shareToken(): void
    {
        $token = self::token();
        if (($_COOKIE[self::COOKIE] ?? '') === $token || headers_sent()) return;
        $secure = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        setcookie(self::COOKIE, $token, [
            'expires' => 0,
            'path' => (defined('SWB') ? SWB : '/') . 'admin/',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Strict',
        ]);
    }

    /** "host" or "host:port", default ports removed, lower case */
    private static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        return preg_replace('/:(80|443)$/', '', $host);
    }

    private static function hostOfUrl(string $url): string
    {
        $p = parse_url($url);
        if (empty($p['host'])) return '';
        $host = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        return self::normalizeHost($host);
    }

    /** hosts that count as "this site" */
    private static function allowedHosts(): array
    {
        $hosts = [];
        if (!empty($_SERVER['HTTP_HOST'])) $hosts[] = self::normalizeHost($_SERVER['HTTP_HOST']);
        // reverse proxy
        if (!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $hosts[] = self::normalizeHost(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
        }
        // configured base url and extra trusted hosts (config/csrf.php or sysconf)
        global $sysconf;
        if (!empty($sysconf['baseurl'])) $hosts[] = self::hostOfUrl($sysconf['baseurl']);
        $extra = function_exists('config') ? config('csrf.trusted_hosts', []) : [];
        foreach ((array)$extra as $h) $hosts[] = self::normalizeHost((string)$h);
        return array_values(array_filter(array_unique($hosts)));
    }

    /**
     * true: Origin/Referer matches this site, false: it points somewhere else,
     * null: the browser sent neither
     */
    public static function sameOrigin(): ?bool
    {
        $source = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($source === '' ) $source = $_SERVER['HTTP_REFERER'] ?? '';
        if ($source === '') return null;
        // a literal "null" Origin (sandboxed frames, redirects across sites) is never same-site
        $host = self::hostOfUrl($source);
        if ($host === '') return false;
        return in_array($host, self::allowedHosts(), true);
    }

    private static function suppliedToken(): string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $name => $value) {
            if (strcasecmp($name, self::HEADER) === 0 && $value !== '') return (string)$value;
        }
        $field = $_POST[self::FIELD] ?? '';
        return is_string($field) ? $field : '';
    }

    public static function enforce(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            self::shareToken();
            return;
        }

        $origin = self::sameOrigin();
        $supplied = self::suppliedToken();
        $valid = $origin !== false;
        if ($valid && $supplied !== '') {
            $valid = hash_equals(self::token(), $supplied);
        } elseif ($valid && $origin === null) {
            // no Origin, no Referer and no token: nothing proves this request is ours
            $valid = false;
        }
        if ($valid) {
            // the token field is not data for the module
            unset($_POST[self::FIELD], $_REQUEST[self::FIELD]);
            self::shareToken();
            return;
        }

        if (function_exists('writeLog')) {
            try {
                writeLog('system', (string)($_SESSION['uname'] ?? ''), 'Security', 'Request blocked by CSRF check: ' . $method . ' ' . ($_SERVER['PHP_SELF'] ?? ''));
            } catch (\Throwable $e) {
                // logging must never break the response
            }
        }
        http_response_code(403);
        echo '<div class="errorBox">' . htmlspecialchars(function_exists('__') ? __('Request blocked: security check failed. Please reload the page and try again.') : 'Request blocked: security check failed.', ENT_QUOTES, 'UTF-8') . '</div>';
        exit;
    }
}
