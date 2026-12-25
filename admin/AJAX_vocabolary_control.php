<?php

/**
 * Copyright (C) 2007,2008  Arie Nugraha (dicarve@yahoo.com)
 * Modified by Waris Agung Widodo (ido.alit@gmail.com)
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

/*
A Handler script for AJAX Lookup
Database
Arie Nugraha 2007
*/

// key to authenticate
define('INDEX_AUTH', '1');

require_once '../sysconfig.inc.php';
// session checking
require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';

// list limit
$limit = 20;

// privilege gate: used by the subject pop up of bibliography and master file
if (($_SESSION['uid'] ?? 0) != 1
	&& !utility::havePrivilege('bibliography', 'r')
	&& !utility::havePrivilege('master_file', 'r')) {
	exit('<option value="0">' . __('You don\'t have enough privileges to access this area!') . '</option>');
}

/**
 * This handler only ever looks up subjects, so the table is fixed and the
 * columns are limited to an allowlist. Table and column names are SQL
 * identifiers and can not be protected by escaping. The first field must be
 * topic_id because it is used below to fetch the vocabulary relations.
 */
$voc_allowed_fields = ['topic_id', 'topic', 'topic_type', 'classification'];
$table_name = trim((string)($_POST['tableName'] ?? ''));
$voc_fields = array_map('trim', explode(':', (string)($_POST['tableFields'] ?? '')));

if ($table_name !== 'mst_topic') {
	exit('<option value="0">' . __('Table is not allowed') . '</option>');
}
if (($voc_fields[0] ?? '') !== 'topic_id' || array_diff($voc_fields, $voc_allowed_fields)) {
	exit('<option value="0">' . __('Field is not allowed') . '</option>');
}
$table_fields = implode(':', $voc_fields);

if (isset($_POST['keywords']) and !empty($_POST['keywords'])) {
	$keywords = $dbs->escape_string(urldecode(ltrim($_POST['keywords'])));
} else {
	exit('<option value="0">' . __('Keyword can\'t be empty') . '</option>');
}

// explode table fields data
$fields = str_replace(':', ', ', $table_fields);
// set where criteria
$criteria = '';
foreach (explode(':', $table_fields) as $field) {
	$criteria .= " $field LIKE '%$keywords%' OR";
}
// remove the last OR
$criteria = substr_replace($criteria, '', -2);

$sql_string = "SELECT $fields ";

// append table name
$sql_string .= " FROM $table_name ";
if ($criteria) {
	$sql_string .= " WHERE $criteria LIMIT $limit";
}

// send query to database
$query = $dbs->query($sql_string);
$error = $dbs->error;
$data = array();

if (isset($_GET['format'])) {
	if ($_GET['format'] == 'json') {
		if ($error) {
			echo json_encode(array('id' => 0, 'text' => $error));
		}
		if ($query->num_rows > 0) {
			$items = [];
			while ($row = $query->fetch_row()) {
				$data[] = array('id' => $row[0], 'text' => $row[1] . (isset($row[2]) ? ' - ' . $row[2] : '') . (isset($row[3]) ? ' - ' . $row[3] : ''));
				array_walk($row, function ($i) use (&$items) {
					$items[] = strtolower(trim($i));
				});
			}
			if (isset($_GET['allowNew']) && !in_array(strtolower(trim($keywords)), $items)) {
				$data = [['id' => 'NEW:' . $keywords, 'text' => $keywords . ' &lt;' . __('Add New') . '&gt;'], ...$data];
			}
		} else {
			if (isset($_GET['allowNew'])) {
				$data[] = array('id' => 'NEW:' . $keywords, 'text' => $keywords . ' &lt;' . __('Add New') . '&gt;');
			} else {
				$data[] = array('id' => 'NONE', 'text' => 'NO DATA FOUND');
			}
		}
		echo json_encode($data);
	}
	exit();
} else {
	if ($error) {
		echo '<option value="0">' . $error . '</option>';
	}
	if ($query->num_rows < 1) {
		// output the SQL string
		// echo '<option value="0">'.$sql_string.'</option>';
		echo '<li>NO DATA FOUND</li>' . "\n";
	} else {
		while ($row = $query->fetch_row()) {
			$row = array_map(['simbio_security', 'escape'], $row);

			$output  = '<li>';
			$output .= '<span class="voc" style="font-style:italic;padding: 0 5px; border-radius:2px;">' . $row[1] . (isset($row[2]) ? '</span> - ' . $row[2] : '') . (isset($row[3]) ? ' - ' . $row[3] : '');
			$output .= '<ul style="padding-left:20px; list-style:none;">';
			$li = '';
			$scope = '';

			$voc_q = $dbs->query('SELECT rt_id, related_topic_id, scope FROM mst_voc_ctrl WHERE topic_id=' . (int)$row[0]);
			while ($voc_d = $voc_q->fetch_row()) {
				if (is_null($voc_d[2])) {
					$topic_q = $dbs->query('SELECT topic, topic_type FROM mst_topic WHERE topic_id=' . (int)$voc_d[1]);
					$topic_d = $topic_q->fetch_row() ?: ['', ''];
					$li .= '<li><strong style="margin-right:10px;">' . simbio_security::escape(__($voc_d[0])) . '</strong><span style="padding: 0 5px; border-radius:2px;" class="voc">' . simbio_security::escape($topic_d[0]) . ' - ' . simbio_security::escape($topic_d[1]) . '</span></li>';
				} else {
					$scope = simbio_security::escape($voc_d[2]);
				}
			}

			$output .= $scope . $li;

			$output .= '</ul>';
			$output .= '</li>';

			echo $output;
		}
	}
	exit();
}
