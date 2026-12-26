<?php
/**
 * @author Drajat Hasan
 * @email drajathasan20@gmail.com
 * @create date 2022-12-17 07:14:29
 * @modify date 2023-05-28 06:59:56
 * @license GPLv3
 * @desc [description]
 */

namespace SLiMS;

class Url
{
    /**
     * This property is used to make
     * some magic method to generate result
     * based on availibility method
     *
     * Example:
     * - Url::getSlimsBaseUri(); 
     * * it will be return combination value from Url::getScheme(), Url::getDomain(), Url::getPath()
     * 
     * @var array
     */
    private static $scopes = [
        'slimsBaseUri' => ['scheme','domain', 'path'],
        'slimsFullUri' => ['scheme','domain','self','query']
    ];

    /**
     * Result from scope method process
     *
     * @var string
     */
    private string $scopeResult = '';

    /**
     * Generate https urls in the current request
     */
    public static bool $forceHttps = false;

    /**
     * Retrieve server name from $_SERVER
     *
     * @return string
     */
    public static function getDomain(bool $strict = true)
    {
        $loadBalance = self::getConfig('loadbalanced');
        $domain = $loadBalance && $loadBalance['env'] ? $loadBalance['options']['host'] : $_SERVER['SERVER_NAME'];
        if (!in_array(self::getPort(), [80,443]) && $strict) return $domain . ':' . self::getPort();
        return $domain;
    }

    /**
     * The domain usually comes from the Host header, which the client controls.
     * Check it before sending a link to someone else, e.g. by e-mail.
     *
     * @return boolean true if the domain is set in the config or was used by the super administrator
     */
    public static function isKnownDomain(): bool
    {
        if (self::getConfig('loadbalanced.env')) return true;
        $hosts = array_merge((array)self::getConfig('url.hosts'), (array)self::getConfig('site_hosts'));
        return in_array(strtolower(self::getDomain()), array_map(fn($host) => strtolower((string)$host), $hosts), true);
    }

    /**
     * Save the current domain as an address of this site.
     * Call it for the super administrator only, see isKnownDomain()
     *
     * @return void
     */
    public static function rememberDomain(): void
    {
        $domain = strtolower(self::getDomain());
        if (self::isKnownDomain() || !preg_match('/^[a-z0-9.:_\[\]-]+$/D', $domain)) return;
        Config::createOrUpdate('site_hosts', array_merge(array_values((array)self::getConfig('site_hosts')), [$domain]));
    }

    private static function getConfig(string $path)
    {
        return Config::getInstance()->get($path);
    }

    /**
     * Retrieve server port from $_SERVER
     *
     * @return string
     */
    public static function getPort()
    {
        $loadBalance = self::getConfig('loadbalanced');
        return  $loadBalance && $loadBalance['env'] ? $loadBalance['options']['port'] : $_SERVER['SERVER_PORT'];
    }

    /**
     * Retrieve url scheme from from $_SERVER
     *
     * @return string
     */
    public static function getScheme()
    {
        $forceHttps = self::$forceHttps || self::getConfig('url.force_https');
        $loadBalance = self::getConfig('loadbalanced');
        return ($forceHttps ? 'https' : ($loadBalance && $loadBalance['env'] ? $loadBalance['options']['scheme'] : 'http')) . '://';
    }

    /**
     * Path is string after domain without filename
     *
     * @return string
     */
    public static function getPath($callBack = '')
    {
        if (is_callable($callBack)) return $callBack(SWB);
        return SWB;
    }

    /**
     * Path with file
     *
     * @return string
     */
    public static function getSelf($callBack = '')
    {
        if (is_callable($callBack)) return $callBack($_SERVER['PHP_SELF']);
        return $_SERVER['PHP_SELF'];
    }

    /**
     * $_GET is QueryString 
     *
     * @param string $callBack
     * @return string
     */
    public static function getQuery($callBack = '')
    {
        if (is_callable($callBack)) return $callBack($_SERVER['QUERY_STRING']);
        return '?' . $_SERVER['QUERY_STRING'];
    }

    /**
     * @return string
     */
    public static function getReferer()
    {
        return $_SERVER['HTTP_REFERER']??self::getSlimsFullUri();
    }

    /**
     * @param string $url
     * @return boolean
     */
    public static function isValid(string $url)
    {
        return filter_var($url, FILTER_VALIDATE_URL);
    }

    /**
     * Sometimes we must check inputed url
     * is our selfUrl (same domain) or not to protected our System
     * from RCE etc, via URL.
     *
     * @param string $url
     * @return boolean
     */
    public static function isSelf(string $url)
    {
        return self::parse($url)->getDomain() === self::getDomain($strict = false);
    }

    public static function isAdmin()
    {
        $self = self::getSelf() ?? '';
        // return true when any path segment is "admin" (e.g. /admin/index.php, /slims/admin/, /slims/subpath/admin/)
        return (bool) preg_match('#(?:/|^)admin(?:/|$)#i', $self);
    }

    public static function isOpac()
    {
        return self::isAdmin() === false;
    }

    public static function inXml()
    {
        return isset($_GET['resultXML']) || isset($_GET['inXML']);
    }

    /**
     * Parsing URL with style!
     *
     * @param string $url
     * @return string|null
     */
    public static function parse(string $url)
    {
        return new Class($url) {
            private $url;
            private $methods = [
                'domain' => PHP_URL_HOST,
                'scheme' => PHP_URL_SCHEME,
                'user' => PHP_URL_USER,
                'password' => PHP_URL_PASS,
                'port' => PHP_URL_PORT,
                'path' => PHP_URL_PATH,
                'query' => PHP_URL_QUERY,
                'anchor' => PHP_URL_FRAGMENT
            ];

            public function __construct(string $url)
            {
                $this->url = $url;
            }

            public function __call($method, $arguments)
            {
                $method = strtolower(str_replace('get', '', $method));
                if (!isset($this->methods[$method])) return;
                
                return parse_url($this->url, $this->methods[$method]);
            }
        };
    }
    
    /**
     * Megic method to process
     * scopes property
     *
     * @param string $method
     * @param array $arguments
     * @return string
     */
    public static function __callStatic($method, $arguments)
    {
        if (php_sapi_name() === 'cli') return;
        
        $static = new Static;
        $method = lcfirst(str_replace('get', '', $method));
        if (!isset(self::$scopes[$method])) return;

        $url = '';
        foreach (self::$scopes[$method] as $mixedMethods) {
            $url .= self::{'get' . ucfirst($mixedMethods)}();
        }

        $static->scopeResult = trim($url . ($arguments[0]??''));
        return $static;
    }

    /**
     * @return string
     */
    public function decode()
    {
        return urldecode($this->scopeResult);
    }

    /**
     * @return string
     */
    public function encode()
    {
        return urlencode($this->scopeResult);
    }

    public function __toString()
    {
        return $this->scopeResult;
    }
}