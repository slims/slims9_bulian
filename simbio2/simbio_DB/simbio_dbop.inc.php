<?php
/**
 * simbio_dbop class
 * SQL insert, update and delete operation wrapper class
 *
 * Copyright (C) 2007  Arie Nugraha (dicarve@yahoo.com)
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

class simbio_dbop extends simbio
{
    private $obj_db = false;
    private $sql_string = '';
    public $insert_id = 0;
    public $affected_rows = 0;
    public $error = '';
    private static $in_hook = false;

    /**
     * A Class Constructor
     * Provide an argument with mysqli or simbio_mysql RDBMS connection object
     *
     * @param   object  $obj_db
     */
    public function __construct($obj_db)
    {
        $this->obj_db = $obj_db;
    }

    /**
     * Fire a plugin data hook, both generic (e.g. 'db_after_insert')
     * and scoped to the table (e.g. 'db_after_insert.mst_publisher').
     * Costs a single lookup per hook when no plugin is listening.
     * Writes made by a plugin inside a data hook do not fire data hooks
     * again, so e.g. an audit log plugin can not recurse forever.
     *
     * @param   string  $hook
     * @param   string  $str_table
     * @param   array   $args       first element is the table name, may hold references
     * @return  void
     */
    private function fireHook($hook, $str_table, $args)
    {
        if (self::$in_hook || !class_exists(\SLiMS\Plugins::class, false)) return;
        self::$in_hook = true;
        try {
            $plugins = \SLiMS\Plugins::getInstance();
            $plugins->execute($hook, $args);
            $plugins->execute($hook . '.' . $str_table, $args);
        } finally {
            self::$in_hook = false;
        }
    }

    /**
     * Helper function needed for dynamic call_user_func_array with bind_param
     */
    private function refValues($arr) {
        if (version_compare(PHP_VERSION, '5.3.0', '>=') ) {
            $refs = array();
            foreach($arr as $key => $value) {
                $refs[$key] = &$arr[$key];
            }
            return $refs;
        }
        return $arr;
    }

    /**
     * Helper function to determine the bind type for mysqli::bind_param
     *
     * @param   mixed   $value
     * @return  string  Type string ('s', 'i', 'd')
     */
    private function getBindType($value) {
        if (is_int($value)) {
            return 'i';
        } else if (is_float($value)) {
            return 'd';
        } else {
            return 's';
        }
    }

    /**
     * Helper function to resolve a "literal{...}" marker into a raw SQL token.
     *
     * Only a whole-value marker holding a constant from a fixed allowlist is
     * accepted: NULL, a number, or one of a few argument-less date functions.
     * Anything else returns false and must be bound as a normal parameter, so
     * request data that merely starts with "literal{" can never reach the SQL
     * string unescaped.
     *
     * @param   mixed   $value
     * @return  string|false
     */
    private function parseLiteral($value) {
        if (!is_string($value) || !preg_match('/^literal\{(.+)\}$/is', $value, $_match)) {
            return false;
        }
        $_literal = trim($_match[1]);
        if (preg_match('/^(NULL|TRUE|FALSE|-?\d+(\.\d+)?)$/i', $_literal)) {
            return strtoupper($_literal);
        }
        $_functions = array('NOW()', 'CURDATE()', 'CURTIME()', 'CURRENT_DATE', 'CURRENT_TIME', 'CURRENT_TIMESTAMP', 'UNIX_TIMESTAMP()');
        if (in_array(strtoupper($_literal), $_functions, true)) {
            return strtoupper($_literal);
        }
        return false;
    }

    /**
     * Method to insert a record using Prepared Statements
     *
     * @param   string  $str_table
     * @param   array   $array_data
     * @return  boolean
     */
    public function insert($str_table, $array_data)
    {
        if (!is_array($array_data) OR count($array_data) == 0) {
            return false;
        }

        $this->fireHook('db_before_insert', $str_table, [$str_table, &$array_data]);

        $_columns = array();
        $_placeholders = array();
        $_values = array();
        $_types = '';

        foreach ($array_data as $column => $value) {
            $_columns[] = "`$column`";

            if ($value === null || $value === 'NULL') {
                $_placeholders[] = 'NULL';
            } else if (($literal_value = $this->parseLiteral($value)) !== false) {
                $_placeholders[] = $literal_value;
            } else {
                $_placeholders[] = '?';
                $_values[] = $value;
                $_types .= $this->getBindType($value);
            }
        }

        $_str_columns = implode(', ', $_columns);
        $_str_placeholders = implode(', ', $_placeholders);

        try {
            $this->sql_string = "INSERT INTO `$str_table` ($_str_columns) VALUES ($_str_placeholders)";
            $stmt = $this->obj_db->prepare($this->sql_string);
            if (!$stmt) {
                throw new Exception("Prepare failed: (" . $this->obj_db->errno . ") " . $this->obj_db->error);
            }

            if (count($_values) > 0) {
                $bind_params = array_merge(array($_types), $_values);
                call_user_func_array(array($stmt, 'bind_param'), $this->refValues($bind_params));
            }

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: (" . $stmt->errno . ") " . $stmt->error);
            }

            $this->insert_id = $this->obj_db->insert_id;
            $this->affected_rows = $stmt->affected_rows;
            $stmt->close();

        } catch (Exception $e) {
            // if an error occur
            if (function_exists('isDev') && isDev()) {
                $this->error = $e->getMessage() . ' : ' . $this->sql_string;
            } else {
                $this->error = 'Database insert error.';
            }
            return false; 
        }

        $this->fireHook('db_after_insert', $str_table, [$str_table, $array_data, $this->insert_id]);

        return true;
    }


    /**
     * Method to update table records based on $str_criteria using Prepared Statements
     *
     * @param   string  $str_table
     * @param   array   $array_update
     * @param   string  $str_criteria
     * @param   array   $array_criteria_values
     * @return  boolean
     */
    public function update($str_table, $array_update, $str_criteria, $array_criteria_values = [])
    {
        if (!is_array($array_update) OR count($array_update) == 0) {
            return false;
        }

        $this->fireHook('db_before_update', $str_table, [$str_table, &$array_update, $str_criteria, $array_criteria_values]);

        $_set_clauses = array();
        $_values = array();
        $_types = '';

        foreach ($array_update as $column => $new_value) {
            if ($new_value === 'NULL' OR $new_value === null) {
                $_set_clauses[] = "`$column` = NULL";
            } else if (($literal_value = $this->parseLiteral($new_value)) !== false) {
                $_set_clauses[] = "`$column` = $literal_value";
            } else {
                $_set_clauses[] = "`$column` = ?";
                $_values[] = $new_value;
                $_types .= $this->getBindType($new_value);
            }
        }

        foreach ($array_criteria_values as $c_value) {
            $_values[] = $c_value;
            $_types .= $this->getBindType($c_value);
        }

        if (count($_set_clauses) === 0) {
             $this->error = 'No valid columns to update.';
             return false;
        }

        $_set = implode(', ', $_set_clauses);

        try {
            // update query
            $this->sql_string = "UPDATE `$str_table` SET $_set WHERE $str_criteria";
            $stmt = $this->obj_db->prepare($this->sql_string);
            if (!$stmt) {
                throw new Exception("Prepare failed: (" . $this->obj_db->errno . ") " . $this->obj_db->error);
            }

            if (count($_values) > 0) {
                $bind_params = array_merge(array($_types), $_values);
                call_user_func_array(array($stmt, 'bind_param'), $this->refValues($bind_params));
            }

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: (" . $stmt->errno . ") " . $stmt->error);
            }
            // number of affected rows
            $this->affected_rows = $stmt->affected_rows;
            $stmt->close();

        } catch (Exception $e) {
             // if an error occur
             if (function_exists('isDev') && isDev()) {
                $this->error = $e->getMessage() . ' : ' . $this->sql_string;
             } else {
                $this->error = 'Database update error.';
             }
             return false; 
        }

        $this->fireHook('db_after_update', $str_table, [$str_table, $array_update, $str_criteria, $this->affected_rows]);

        return true;
    }


    /**
     * Method to delete records based on $str_criteria using Prepared Statements
     *
     * @param   string  $str_table
     * @param   string  $str_criteria
     * @param   array   $array_criteria_values
     * @return  boolean
     */
    public function delete($str_table, $str_criteria, $array_criteria_values = [])
    {
        $this->fireHook('db_before_delete', $str_table, [$str_table, $str_criteria, $array_criteria_values]);

        $_values = array();
        $_types = '';

        foreach ($array_criteria_values as $c_value) {
            $_values[] = $c_value;
            $_types .= $this->getBindType($c_value);
        }

        try {
            // the delete query
            $this->sql_string = "DELETE FROM `$str_table` WHERE $str_criteria";

            $stmt = $this->obj_db->prepare($this->sql_string);
            if (!$stmt) {
                throw new Exception("Prepare failed: (" . $this->obj_db->errno . ") " . $this->obj_db->error);
            }

            if (count($_values) > 0) {
                $bind_params = array_merge(array($_types), $_values);
                call_user_func_array(array($stmt, 'bind_param'), $this->refValues($bind_params));
            }

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: (" . $stmt->errno . ") " . $stmt->error);
            }
            // affected rows
            $this->affected_rows = $stmt->affected_rows;
            $stmt->close();

        } catch (Exception $e) {
            // if an error occur
            if (function_exists('isDev') && isDev()) {
                $this->error = $e->getMessage() . ' : ' . $this->sql_string;
            } else {
                $this->error = 'Database delete error.';
            }
            return false;
        }

        $this->fireHook('db_after_delete', $str_table, [$str_table, $str_criteria, $this->affected_rows]);

        return true;
    }

    /**
     * Method to get last sql string
     *
     * @return string
     */
    public function getSQL() {
        return $this->sql_string;
    }

}