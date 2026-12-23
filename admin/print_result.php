<?php
/**
 * Shows the latest print result of the logged in staff member, see lib/PrintResult.php
 */

// key to authenticate
define('INDEX_AUTH', '1');

// main system configuration
require '../sysconfig.inc.php';
// IP based access limitation
require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
// start the session
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';

$id = $_GET['id'] ?? '';
$html = is_string($id) ? \SLiMS\PrintResult::get($id) : null;

// send the page exactly as it was generated: drop buffers that may alter admin pages
while (ob_get_level() && ob_end_clean());

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
if ($html === null) {
    http_response_code(404);
    exit(__('There is no data to print!'));
}
echo $html;
