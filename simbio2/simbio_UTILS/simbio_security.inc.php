<?php
/**
 * simbio_security class
 * A Collection of static function for web security
 *
 * Copyright (C) 2007,2008  Arie Nugraha (dicarve@yahoo.com)
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301  USA
 *
 */

// be sure that this file not accessed directly
if (!defined('INDEX_AUTH')) {
    die("can not access this file directly");
} elseif (INDEX_AUTH != 1) {
    die("can not access this file directly");
}

class simbio_security
{
    /**
     * Static Method to redirect page to https equivalent
     *
     * @param   integer $int_https_port
     * @return  void
     */
    public static function doCheckHttps($int_https_port)
    {
        $server_https_port = $_SERVER['SERVER_PORT'];
        if ($server_https_port != $int_https_port) {
            $host =  $_SERVER['SERVER_NAME'];
            $https_url = 'https://'.$host.$_SERVER['PHP_SELF'];
            // send HTTP header
            header("location: $https_url");
        }
    }


    /**
     * Static Method to completely destroy session and its cookies
     *
     * @param   string  $str_msg
     * @param   boolean $bool_die
     * @return  void
     */
    public static function destroySessionCookie($str_msg, $str_session_name = '', $str_cookie_path = '/', $bool_die = false)
    {
        if (!$str_session_name) { $str_session_name = session_name(); }
        // deleting session browser cookie
        #@setcookie($str_session_name, '', time()-86400, $str_cookie_path);
        #@setcookie($str_session_name, '', time()-86400, $str_cookie_path, "", FALSE, TRUE);

        @setcookie($str_session_name, '', [
            'expires' => time()-86400,
            'path' => $str_cookie_path,
            'domain' => '',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    

        // destroy all session
        $_SESSION = null;
        session_destroy();

        /**
         * Check request content-type
         */
        // From getallhreaders()
        $contentType = isset(getallheaders()['Content-Type']) && getallheaders()['Content-Type'] == 'application/json';
        $accept = isset(getallheaders()['Accept']) && getallheaders()['Accept'] == 'application/json';

        // from $_SERVER
        $serverContentType = isset($_SERVER['CONTENT_TYPE']) && $_SERVER['CONTENT_TYPE'] == 'application/json';

        // from $_GET
        $queryFormat = isset($_GET['format']) && $_GET['format'] == 'json';

        // From $_POST
        if (count($_POST) === 0) $_POST = json_decode(file_get_contents('php://input'), TRUE);
        $postJson = isset($_POST['format']) && $_POST['format'] == 'json';

        $isJson = $contentType || $accept || $serverContentType || $queryFormat || $postJson;

        // bring back response
        if ($isJson) die(\SLiMS\Json::stringify(['status' => false, 'message' => __('Your Login session has timed out.'), 'code' => 401])->withHeader());

        if ($bool_die === true) {
            // shutdown current script
            die($str_msg);
        } else {
            if ($str_msg) { echo $str_msg; }
        }
    }


    /**
     * Static method to clean all string character
     *
     * @param string|array $str_char
     * @return string
     */
    public static function xssFree(string|array $char)
    {
        $formatter = fn($chr) => str_replace(['\'', '"'], '', strip_tags($chr));

        if (is_string($char)) return $formatter($char);

        foreach ($char as $key => $value) {
            if (is_string($value)) $char[$key] = $formatter($value);
            else if (is_array($value)) $char[$key] = self::xssFree($value);
        }

        return $char;
    }

    /**
     * Static method to print a value as text inside HTML content or
     * a quoted HTML attribute. Entities which are already in the value
     * are kept, so the value is not escaped twice. Do not use it for
     * JavaScript inside an attribute.
     *
     * @param   mixed   $value
     * @return  string
     */
    public static function escape($value)
    {
        if (!is_scalar($value)) return '';
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
    }

    /**
     * Static method to validate password string
     * from html element and attributes
     *
     * @param   string    $password
     * @param   int       $min_length
     * @return  boolean
     */
    public static function validatePassword($password, $min_length = 8) {
        // Check if the password is at least 8 characters long
        if (strlen($password) < $min_length) {
            return false;
        }

        // Check for at least one uppercase letter
        if (!preg_match('/[A-Z]/', $password)) {
            return false;
        }

        // Check for at least one number
        if (!preg_match('/[0-9]/', $password)) {
            return false;
        }

        // Check for at least one non-alphanumeric character
        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            return false;
        }

        // If all checks pass, return true
        return true;
    }

    /**
     * Static method to validate password string
     * from html element and attributes
     *
     * @param   string    $password
     * @param   int       $min_length
     * @return  boolean
     */
    public static function validatePasswordFunctionJS($min_length = 8, $include_script_tag = true) {
        ob_start();
        ?>
        <?php if ($include_script_tag) : ?><script type="text/javascript"><?php endif; ?>
        function validatePassword(password, min_length = <?= $min_length ?>) {
            // Check if the password length
            if (password.length < min_length) {
                return false;
            }
            // Check for at least one uppercase letter
            if (!/[A-Z]/.test(password)) {
                return false;
            }
            // Check for at least one number
            if (!/[0-9]/.test(password)) {
                return false;
            }
            // Check for at least one non-alphanumeric character
            if (!/[^a-zA-Z0-9]/.test(password)) {
                return false;
            }
            return true;
        }

        function comparePassword(form_name = '#mainForm', password1 = '#passwd1', password2 = '#passwd2', min_password_length = 8) {
            jQuery(form_name).on('submit', function(event) {
                let p1 = jQuery(password1).val();
                let p2 = jQuery(password2).val();
                if (p1.length > 0 && p2.length > 0) {
                    if ( !validatePassword(p2, min_password_length) ) {
                        event.preventDefault();
                        alert('Password must be at least ' + min_password_length + ' characters long and must contain one uppercase letter, one number, and one special character.');
                    }
                }
            });
        }
        <?php if ($include_script_tag) : ?></script><?php endif; ?>
        <?php
        return ob_get_clean();
    }

    /**
     * Static method to print a value as a JavaScript string literal,
     * the quotes included. Entities in the value are decoded first,
     * because a script does not decode them. Inside an HTML attribute the result must
     * be escaped too: escape(jsString($value))
     *
     * @param   mixed   $value
     * @return  string
     */
    public static function jsString($value)
    {
        return json_encode(is_scalar($value) ? html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
