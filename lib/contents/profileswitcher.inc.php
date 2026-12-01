<?php

/**
 * Copyright (C) 2026 Ari Nugraha (dicarve@gmail.com)
 *
 * This file is related to SLiMS (Senayan Library Management System.
 * It is an integrated part of SLiMS distribution. Do not delete
 * this file.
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

global $config, $profile;

// be sure that this file not accessed directly
if (!defined('INDEX_AUTH')) {
    die("can not access this file directly");
} elseif (INDEX_AUTH != 1) { 
    die("can not access this file directly");
}

// only show profile switching when it is enabled
if (PROFILE_SWITCHING_ENABLE) :

$currentProfileLibrary = $profile;
$availableProfiles = $config['nodes'];
?>
<div id="profile-switcher">
<?php if (count($availableProfiles) > 1) : ?>
    <h3><?php echo __('Switch Library') ?></h3>
    <p><?php echo __( sprintf( 'You are currently viewing <strong>%s</strong> library collection. Choose which 
        library collection you want see from list of selection below', $currentProfileLibrary) ) ?></p>
    <div class="card">
        <div class="card-body shadow">
            <select id="profile-selection" onchange="redirectPage(this)">
                <option><?php echo __('Choose Library') ?></option>
                <?php foreach ($availableProfiles as $id => $singleProfile) : ?>
                    <option value="<?php echo $id ?>"><?php echo $id ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <script>
    function redirectPage(selectElement) {
        // Mengambil nilai (URL) dari option yang dipilih
        const url = selectElement.value;
        // Memastikan nilai URL tidak kosong sebelum melakukan redirect
        if (url !== "") {
            window.location.href = '<?php echo SWB ?>index.php?profile=' + url;
        }
    }
    </script>
<?php
else:
?>
<p><?php echo __( 'No other libraries collection to choose yet' ) ?></p>
<?php
endif;
?>
</div>
<?php endif; ?>