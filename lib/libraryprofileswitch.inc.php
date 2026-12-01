<?php
/**
 * 
 * SLiMS library profile switching
 * Profile is based on "nodes" configuration in database.php
 * 
 */
use \SLiMS\Connection;

function getDBConfig() { 
    $database_conf = require SB . 'config/database.php';
    return $database_conf;
}

function unsetProfileSession() {
  global $dbs, $profile, $default_profile;
  unset($_COOKIE['slims_library_profile']);
  setcookie('slims_library_profile', '', 1, SWB, $_SERVER['SERVER_NAME'], false, true);
  $profile = $default_profile;
  
  // clear cache
  $cache = new \SLiMS\Cache\Providers\Files(SB . 'files/cache/');
  $cache->purge();  
}

// get database config
$config = getDBConfig();

// set default profile
$default_profile = $config['default_profile'];
$profile = '';

// remove the profile cookie
if ( isset($_GET['clearprofile']) ) {
    unsetProfileSession();
}

// is profile session data already exists
if ( $session = $_COOKIE['slims_library_profile']??null ) {
    $profile = $session;
}

// override the database profile
if ( isset($_GET['profile']) && !empty($_GET['profile']) ) {
    unset($_COOKIE['slims_library_profile']);
    $profile = $_GET['profile'];
    // set the profile name to cookie
    setcookie('slims_library_profile', $profile, time()+86400, SWB, $_SERVER['SERVER_NAME'], false, true);
}

if ( isset($config['nodes'][$profile]) ) {
    // load the database profile and override current database connection
    $dbconn = new Connection($profile, $config['nodes'][$profile], 'mysqli');
    $dbs = $dbconn->getConn();
    if ($dbs) {
        // clear cache
        $cache = new \SLiMS\Cache\Providers\Files(SB . 'files/cache/');
        $cache->purge();
    }

    // reload global setting
    utility::loadSettings($dbs);
} else {
  $profile = $default_profile;
}