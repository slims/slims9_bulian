<?php
/**
 * Baseline HTTP security headers for OPAC, API and admin area.
 *
 * Content-Security-Policy for the OPAC stays in config/csp.php (Opac::setCsp()).
 */

namespace SLiMS;

class SecurityHeaders
{
    /** is the client connection HTTPS (directly or through a reverse proxy)? */
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
            || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || strtolower($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on';
    }

    /** headers for every web response */
    public static function send(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) return;

        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        // camera stays available to this site: the admin barcode scanner uses it
        header('Permissions-Policy: geolocation=(), microphone=(), camera=(self)');

        // HSTS is only meaningful (and only allowed) on HTTPS responses
        if (self::isHttps()) {
            $value = 'max-age=31536000';
            if (function_exists('config') && config('security.hsts_include_subdomains', false)) $value .= '; includeSubDomains';
            header('Strict-Transport-Security: ' . $value);
        }
    }

    /**
     * Extra headers for the admin area (called from admin/default/session_check.inc.php).
     * Admin pages still rely on inline scripts, so script-src is left alone here;
     * these directives only close the doors that need no inline-script refactor.
     */
    public static function sendAdmin(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) return;

        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
    }
}
