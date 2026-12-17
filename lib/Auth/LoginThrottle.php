<?php
/**
 * Limit failed login attempts.
 *
 * Failed attempts are counted per (client IP + username) and per client IP in a
 * sliding window. Counters live in small files, so no database change is needed
 * and the limit survives clearing the system log. Usernames are only stored as
 * a hash.
 */

namespace SLiMS\Auth;

class LoginThrottle
{
    /** seconds a failed attempt is remembered */
    public const WINDOW = 900;
    /** failed attempts allowed per IP + username inside the window */
    public const MAX_PER_USER = 5;
    /** failed attempts allowed per IP (any username) inside the window */
    public const MAX_PER_IP = 30;

    private string $dir;
    private string $ip;
    private string $scope;

    public function __construct(string $scope = 'staff', ?string $ip = null, ?string $dir = null)
    {
        $this->scope = $scope;
        $this->ip = $ip ?? (string)(function_exists('ip') ? ip()->get() : ($_SERVER['REMOTE_ADDR'] ?? ''));
        $this->dir = $dir ?? $this->defaultDir();
    }

    private function defaultDir(): string
    {
        $candidates = [];
        if (defined('SB')) $candidates[] = rtrim(SB, '/\\') . '/files/cache/login_throttle';
        $candidates[] = sys_get_temp_dir() . '/slims_login_throttle';
        foreach ($candidates as $dir) {
            if (!is_dir($dir) && is_writable(dirname($dir))) mkdir($dir, 0775, true);
            if (is_dir($dir) && is_writable($dir)) return $dir;
        }
        return $candidates[count($candidates) - 1];
    }

    private function file(string $kind, string $subject): string
    {
        return $this->dir . '/' . hash('sha256', $this->scope . '|' . $kind . '|' . $subject);
    }

    private function userKey(string $username): string
    {
        return $this->file('user', $this->ip . '|' . mb_strtolower(trim($username)));
    }

    private function ipKey(): string
    {
        return $this->file('ip', $this->ip);
    }

    /** read the attempt timestamps that are still inside the window */
    private function read(string $path): array
    {
        // SLiMS turns warnings into exceptions (even with @), so never touch a missing file
        $raw = is_file($path) ? file_get_contents($path) : '';
        $list = $raw ? json_decode($raw, true) : [];
        $limit = time() - self::WINDOW;
        return array_values(array_filter(is_array($list) ? $list : [], fn($t) => is_int($t) && $t > $limit));
    }

    private function mutate(string $path, callable $fn): void
    {
        if (!is_dir($this->dir) || !is_writable($this->dir)) return;
        $fp = fopen($path, 'c+');
        if (!$fp) return;
        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $list = $raw ? json_decode($raw, true) : [];
            $limit = time() - self::WINDOW;
            $list = array_values(array_filter(is_array($list) ? $list : [], fn($t) => is_int($t) && $t > $limit));
            $list = $fn($list);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($list));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    private function remaining(array $list, int $max): int
    {
        if (count($list) < $max) return 0;
        sort($list);
        // locked until enough old attempts leave the window
        $release = $list[count($list) - $max] + self::WINDOW;
        return max(1, $release - time());
    }

    /**
     * Seconds the client must wait before trying again (0 = allowed)
     */
    public function lockedFor(string $username): int
    {
        $wait = max(
            $this->remaining($this->read($this->userKey($username)), self::MAX_PER_USER),
            $this->remaining($this->read($this->ipKey()), self::MAX_PER_IP)
        );
        return $wait;
    }

    public function recordFailure(string $username): void
    {
        $now = time();
        $this->mutate($this->userKey($username), function ($l) use ($now) { $l[] = $now; return $l; });
        $this->mutate($this->ipKey(), function ($l) use ($now) { $l[] = $now; return $l; });
        $this->cleanup();
    }

    /** a successful login clears the IP + username counter */
    public function reset(string $username): void
    {
        $file = $this->userKey($username);
        if (is_file($file)) unlink($file);
    }

    /** remove stale counter files now and then */
    private function cleanup(): void
    {
        if (random_int(1, 50) !== 1) return;
        $limit = time() - self::WINDOW;
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < $limit) unlink($f);
        }
    }
}
