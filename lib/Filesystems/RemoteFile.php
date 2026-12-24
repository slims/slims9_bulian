<?php
/**
 * @desc Rules for files that come from another server.
 *
 * The name, the type and the content of such a file are chosen by the remote
 * server, so none of them may decide what is written to local storage.
 */

namespace SLiMS\Filesystems;

use Exception;

final class RemoteFile
{
    private const MAX_REDIRECTS = 5;
    // refuse images that would exhaust memory once decoded
    private const MAX_PIXELS = 40000000;

    /**
     * New random name for a remote attachment. Only the extension of the remote
     * name is kept, and only when it could also have been uploaded.
     */
    public static function attachmentName(string $remoteName): string
    {
        $extension = strtolower(pathinfo($remoteName, PATHINFO_EXTENSION));
        $allowed = array_map('strtolower', (array)config('allowed_file_att'));

        if (ForbiddenFile::matches($remoteName) || !in_array('.' . $extension, $allowed, true)) {
            throw new Exception(str_replace('{extension}', preg_replace('/[^a-z0-9]/', '', $extension), __('Extension {extension} is not allowed!')));
        }

        return bin2hex(random_bytes(16)) . '.' . $extension;
    }

    /**
     * Save image content as a book cover and return its new name. The image is
     * redrawn with GD, so anything hidden in the original file is left behind.
     */
    public static function storeCover(string $content): string
    {
        $info = @getimagesizefromstring($content);
        if (!$info) throw new Exception(__('Image is not valid!'));

        $writers = [IMAGETYPE_JPEG => 'imagejpeg', IMAGETYPE_PNG => 'imagepng', IMAGETYPE_GIF => 'imagegif'];
        $extension = image_type_to_extension($info[2]);
        if (!isset($writers[$info[2]]) || !in_array($extension, (array)config('allowed_images'), true)) {
            throw new Exception(__('Image type not allowed!'));
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) throw new Exception(__('Image is not valid!'));

        if (!extension_loaded('gd')) throw new Exception(__('PHP GD extension is not loaded, image sanitization failed.'));
        $image = @imagecreatefromstring($content);
        if (!$image) throw new Exception(__('Image is not valid!'));
        if ($info[2] === IMAGETYPE_PNG) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $writers[$info[2]]($image);
        $clean = ob_get_clean();

        $name = 'cover_' . bin2hex(random_bytes(16)) . $extension;
        Storage::images()->put('docs/' . $name, $clean);
        return $name;
    }

    /**
     * Check one URL before it is requested: http/https only and the host must
     * resolve to a public address. Returns [host, port, ip] so the request can
     * be pinned to the address that was checked.
     */
    public static function checkPublicUrl(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new Exception(__('Must be http/https URL!'));
        }
        // no private ip addresses
        $ip = gethostbyname($parts['host']);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new Exception('Access to addresses is not allowed');
        }
        return [$parts['host'], $parts['port'] ?? ($scheme === 'https' ? 443 : 80), $ip];
    }

    /**
     * Get the content of a public URL that was not chosen by the administrator.
     *
     * Redirects are followed by hand so every hop goes through the same check.
     * Letting the HTTP client follow them would allow a public URL to redirect
     * the request to an internal address.
     */
    public static function fetchPublic(string $url): string
    {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

        for ($hop = 0; ; $hop++) {
            if ($hop > self::MAX_REDIRECTS) throw new Exception(__('URL not valid!'));
            [$targetHost, $targetPort, $targetIp] = self::checkPublicUrl($url);
            $location = null;

            if (function_exists('curl_init')) {
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
                // connect to the address that was validated above
                curl_setopt($ch, CURLOPT_RESOLVE, [$targetHost . ':' . $targetPort . ':' . $targetIp]);
                curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                $content = curl_exec($ch);
                if (curl_errno($ch)) {
                    throw new Exception('Curl error: ' . curl_error($ch));
                }
                $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($status >= 300 && $status < 400) {
                    $location = curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: null;
                }
            } else {
                $context = stream_context_create([
                    'http' => [
                        'method' => 'GET',
                        'header' => "User-Agent: " . $userAgent . "\r\n",
                        'timeout' => 15,
                        'follow_location' => 0,
                        'ignore_errors' => true
                    ]
                ]);
                $content = @file_get_contents($url, false, $context);
                if ($content === false) {
                    throw new Exception('file_get_contents failed to fetch image');
                }
                $status = 0;
                foreach ($http_response_header ?? [] as $headerLine) {
                    if (preg_match('@^HTTP/\S+\s+(\d{3})@', $headerLine, $m)) $status = (int)$m[1];
                    if (preg_match('@^Location:\s*(\S+)@i', $headerLine, $m)) $location = $m[1];
                }
                if ($status < 300 || $status >= 400) $location = null;
            }

            if ($location === null) return (string)$content;
            // only absolute redirect targets are followed
            if (!filter_var($location, FILTER_VALIDATE_URL)) throw new Exception(__('URL not valid!'));
            $url = $location;
        }
    }
}
