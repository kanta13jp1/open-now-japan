<?php
/**
 * Uninstall handler for Open Now Japan.
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'onj_settings' );
