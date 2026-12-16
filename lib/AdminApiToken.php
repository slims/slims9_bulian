<?php
/**
 * Short lived token that lets the admin dashboard call the "admin" API routes.
 *
 * The admin session cookie is only sent by the browser to /admin/, but the API
 * lives under index.php?p=api/..., so the API cannot read the admin session.
 * The dashboard (rendered inside the authenticated admin session) therefore
 * receives a signed, expiring token and sends it in the X-SLiMS-Admin-Token
 * header. The signing secret is random, stored in the setting table and never
 * leaves the server.
 */

namespace SLiMS;

class AdminApiToken
{
    public const HEADER = 'X-SLiMS-Admin-Token';
    public const TTL = 3600;
    private const SECRET_NAME = 'admin_api_secret';

    private static function db(): \mysqli
    {
        return DB::getInstance('mysqli');
    }

    private static function secret(): string
    {
        $db = self::db();
        for ($try = 0; $try < 2; $try++) {
            $stmt = $db->prepare('SELECT setting_value FROM setting WHERE setting_name=? LIMIT 1');
            $name = self::SECRET_NAME;
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_row();
            $stmt->close();
            if ($row) {
                $value = @unserialize($row[0]);
                if (is_string($value) && strlen($value) >= 32) return $value;
            }
            // first use (or damaged value): create a random secret
            $new = serialize(bin2hex(random_bytes(32)));
            $ins = $db->prepare('INSERT INTO setting (setting_name, setting_value) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value=IF(setting_value IS NULL OR setting_value=\'\', VALUES(setting_value), setting_value)');
            $ins->bind_param('ss', $name, $new);
            $ins->execute();
            $ins->close();
        }
        throw new \RuntimeException('Unable to prepare API secret');
    }

    /**
     * Issue a token for the current admin session (call only after the admin session check)
     */
    public static function issue(): string
    {
        $uid = (int)($_SESSION['uid'] ?? 0);
        if ($uid < 1) return '';
        $exp = time() + self::TTL;
        $payload = $uid . '.' . $exp;
        return $payload . '.' . hash_hmac('sha256', $payload, self::secret());
    }

    /**
     * Verify a token: valid signature, not expired and the user still exists
     */
    public static function verify(string $token): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])) return false;
        [$uid, $exp, $sig] = $parts;
        if ((int)$exp < time() || (int)$uid < 1) return false;
        if (!hash_equals(hash_hmac('sha256', $uid . '.' . $exp, self::secret()), $sig)) return false;

        $stmt = self::db()->prepare('SELECT 1 FROM user WHERE user_id=? LIMIT 1');
        $id = (int)$uid;
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    }

    /**
     * Read the token from the request headers
     */
    public static function fromRequest(): string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $name => $value) {
            if (strcasecmp($name, self::HEADER) === 0) return trim((string)$value);
        }
        return '';
    }

    /**
     * Stop with 401 (JSON) unless the request carries a valid admin token
     */
    public static function require(): void
    {
        if (!self::verify(self::fromRequest())) {
            http_response_code(401);
            header('Content-Type: application/json');
            header('Cache-Control: no-store');
            header('WWW-Authenticate: X-SLiMS-Admin-Token');
            echo json_encode(['error' => 'Unauthorized', 'message' => 'Admin authentication required']);
            exit;
        }
        // personal statistics: never cache in shared caches
        header('Vary: ' . self::HEADER);
        header_remove('Cache-Control');
        header('Cache-Control: private, no-cache');
    }
}
