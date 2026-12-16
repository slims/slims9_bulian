<?php
/**
 * Router for PHP's built-in web server, used by the "Preview SLiMS" workflow.
 *
 *  - answers 404 for repository metadata, dependency manifests and deployment files
 *  - builds SERVER_NAME / SERVER_PORT from the public host (the preview sits behind
 *    an HTTPS tunnel), so absolute URLs made by SLiMS point to the tunnel
 */

$root = dirname(__DIR__);
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

$blocked = '#(^|/)(\.(?!well-known)[^/]*|composer\.(json|lock)|README\.md|changes\.txt|supports\.txt|Dockerfile|docker-compose\.yml|entrypoint\.sh|vendor(/|$))#i';
// the installer folder is only reachable until SLiMS is installed
$installed = is_file($root . '/config/database.php');
if (preg_match($blocked, $path) || strpos($path, '..') !== false || ($installed && preg_match('#(^|/)install(/|$)#i', $path))) {
    http_response_code(404);
    header('Content-Type: text/plain');
    echo "Not Found";
    return true;
}

// real visitor address given by the tunnel (otherwise every visitor looks like 127.0.0.1)
if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
    $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_CF_CONNECTING_IP'];
}

// public host of the request (through the tunnel)
$host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
$host = trim(explode(',', $host)[0]);
$https = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$name = preg_replace('/:\d+$/', '', $host);
$_SERVER['SERVER_NAME'] = $name;
// SLiMS ties the admin session to SERVER_ADDR; keep it constant (the tunnel may connect via ::1 or 127.0.0.1)
$_SERVER['SERVER_ADDR'] = '127.0.0.1';
$_SERVER['LOCAL_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = $https ? 443 : (int)(preg_match('/:(\d+)$/', $host, $m) ? $m[1] : 80);
if ($https) $_SERVER['HTTPS'] = 'on';

$file = $root . $path;
if (is_dir($file)) {
    $file = rtrim($file, '/') . '/index.php';
    if (!is_file($file)) return false;
    $path = rtrim($path, '/') . '/index.php';
}

if (is_file($file) && substr($file, -4) === '.php') {
    $_SERVER['SCRIPT_FILENAME'] = $file;
    $_SERVER['SCRIPT_NAME'] = $path;
    $_SERVER['PHP_SELF'] = $path;
    chdir(dirname($file));
    require $file;
    return true;
}

// static files and everything else: let the built-in server handle it
return false;
