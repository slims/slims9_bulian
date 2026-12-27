<?php
/**
 * @author drajathasan20@gmail.com
 * @email drajathasan20@gmail.com
 * @create date 2022-09-11 12:22:46
 * @modify date 2022-09-11 14:47:13
 * @license GPLv3
 * @desc [description]
 */

namespace SLiMS;

class Ip
{
    /**
     * Class instance
     */
    private static $instance = null;

    /**
     * Array key of $_SERVER 
     * to get client IP
     */
    private $sourceRemoteIp = 'REMOTE_ADDR';

    /**
     * Default array key of $_SERVER 
     * to collect client ip from proxy server
     */
    private $proxyKey = 'HTTP_X_FORWARDED_FOR';

    /**
     * Variable to store $_SERVER
     */
    private array $server;

    /* Constructor */
    private function __construct()
    {
        $this->server = $_SERVER;
    }

    public static function getInstance()
    {
        if (is_null(self::$instance)) self::$instance = new Ip;
        return self::$instance;
    }

    /**
     * Method to check the application is behind
     * proxy or not
     */
    public function isBehindProxy()
    {
        return array_key_exists($this->proxyKey, $this->server);
    }

    /**
     * Get proxy ip address
     */
    public function getProxyIp()
    {
        if ($this->isBehindProxy()) return $this->server['REMOTE_ADDR']??null;
    }

    /**
     * Get client IP
     */
    public function get()
    {
        return $this->server[$this->sourceRemoteIp]??$this->server['REMOTE_ADDR'];
    }

    /**
     * Setter for default $_SERVER key to get ip address of client
     */
    public function setSourceRemoteIp(string $serverKey)
    {
        $this->sourceRemoteIp = $serverKey;
    }

    /**
     * Set key to get real ip client at reverse proxy
     */
    public function setProxyKey(string $proxyKey)
    {
        $this->proxyKey = $proxyKey;
    }

    /**
     * Is the client address in the list?
     * Behind a load balancer the header can hold several addresses: only the last
     * one was written by the balancer, the others are sent by the visitor.
     */
    public function isIn(array $rules): bool
    {
        $addresses = explode(',', (string)$this->get());
        $address = trim(end($addresses));
        foreach ($rules as $rule) {
            if (self::matches((string)$rule, $address)) return true;
        }
        return false;
    }

    /**
     * Compare an address with one rule: an address (10.0.0.5), the first parts of
     * an IPv4 address (10.0.0.* or 10.0.0.) or a network (10.0.0.0/24).
     * Anything else, an empty rule included, matches nothing.
     */
    public static function matches(string $rule, string $address): bool
    {
        $rule = trim($rule);
        $client = self::pack($address);
        if ($rule === '' || $client === null) return false;

        if (preg_match('@^([^/]+)/(\d{1,3})$@D', $rule, $network)) {
            $net = self::pack($network[1]);
            $bits = (int)$network[2];
            if ($net === null || strlen($net) !== strlen($client) || $bits > strlen($net) * 8) return false;
            $mask = str_pad(str_repeat("\xff", intdiv($bits, 8)) . ($bits % 8 ? chr(0xff << (8 - $bits % 8) & 0xff) : ''), strlen($net), "\0");
            return ($net & $mask) === ($client & $mask);
        }

        $exact = self::pack($rule);
        if ($exact !== null) return $exact === $client;

        if (strlen($client) !== 4 || !preg_match('/^(\d{1,3}|\d{0,2}\*)(\.(\d{1,3}|\d{0,2}\*)){0,3}\.?$/D', $rule)) return false;
        $octets = explode('.', inet_ntop($client));
        foreach (explode('.', rtrim($rule, '.')) as $i => $part) {
            if (!fnmatch($part, $octets[$i])) return false;
        }
        return true;
    }

    /**
     * Binary form of an address. IPv4 written as IPv6 becomes IPv4, and
     * ::1 becomes 127.0.0.1, because both are the server itself.
     */
    private static function pack(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) return null;
        $binary = inet_pton($address);
        if ($binary === inet_pton('::1')) return inet_pton('127.0.0.1');
        return str_starts_with($binary, str_repeat("\0", 10) . "\xff\xff") ? substr($binary, 12) : $binary;
    }

    /**
     * short cut for access "get" method
     */
    public function __toString()
    {
        return $this->get();
    }
}