<?php
/**
 * Remove the plugin's single option when the plugin is deleted.
 *
 * @package NaganAiSalesChat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'nagan_asc_bot_id' );
delete_option( 'nagan_asc_hide_notice' );
