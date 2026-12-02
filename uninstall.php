<?php
/**
 * Remove everything the plugin stored when the plugin is deleted.
 *
 * @package NaganAiSalesChat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'nagan_asc_bot_id' );
delete_option( 'nagan_asc_hide_notice' );
delete_option( 'nagan_asc_cap_hide' );
delete_option( 'nagan_asc_push' );
delete_option( 'nagan_asc_push_at' );
delete_transient( 'nagan_asc_status' );
delete_transient( 'nagan_asc_status_fail' );
wp_clear_scheduled_hook( 'nagan_asc_refresh' );
wp_clear_scheduled_hook( 'nagan_asc_push_pack' );
