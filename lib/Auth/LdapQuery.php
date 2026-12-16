<?php
/**
 * @license GPL-3.0
 * @desc Build LDAP bind DNs and search filters from the configured
 *       "#loginUserName" templates, and pick the entry of the user who
 *       logged in. The login name is typed by the user, so it is escaped
 *       for the context it is put in (DN or filter). Otherwise a name such
 *       as "*" or "a)(uid=*" changes the filter, and the login could
 *       resolve to another account.
 */

namespace SLiMS\Auth;

class LdapQuery
{
    const PLACEHOLDER = '#loginUserName';

    /**
     * Put the login name into a DN template (bind DN or search base).
     */
    public static function dn(string $template, string $username): string
    {
        return str_ireplace(self::PLACEHOLDER, ldap_escape($username, '', LDAP_ESCAPE_DN), $template);
    }

    /**
     * Put the login name into a search filter template.
     */
    public static function filter(string $template, string $username): string
    {
        return str_ireplace(self::PLACEHOLDER, ldap_escape($username, '', LDAP_ESCAPE_FILTER), $template);
    }

    /**
     * Bind as the user. An empty password is refused: most servers accept
     * it as an unauthenticated bind, which would let anyone in.
     *
     * @return string|null the DN that was bound, or null on failure
     */
    public static function bind($connection, string $template, string $username, string $password): ?string
    {
        if (trim($username) === '' || $password === '') return null;
        $dn = self::dn($template, $username);
        return @ldap_bind($connection, $dn, $password) ? $dn : null;
    }

    /**
     * Pick the entry of the bound user from ldap_get_entries() output.
     *
     * When the bind DN is a real DN, only the entry with that DN is
     * accepted. Otherwise (e.g. "user@domain" binds) the search must
     * return exactly one entry.
     */
    public static function entryOf($entries, string $boundDn): ?array
    {
        $count = is_array($entries) ? (int)($entries['count'] ?? 0) : 0;
        $bound = self::normalizeDn($boundDn);

        if ($bound === null) return $count === 1 ? $entries[0] : null;

        for ($i = 0; $i < $count; $i++) {
            if (self::normalizeDn($entries[$i]['dn'] ?? '') === $bound) return $entries[$i];
        }
        return null;
    }

    private static function normalizeDn(string $dn): ?string
    {
        $parts = strpos($dn, '=') === false ? false : @ldap_explode_dn($dn, 0);
        if (!is_array($parts) || ($parts['count'] ?? 0) < 1) return null;
        unset($parts['count']);
        return implode(',', array_map(fn($rdn) => strtolower(trim($rdn)), $parts));
    }
}
