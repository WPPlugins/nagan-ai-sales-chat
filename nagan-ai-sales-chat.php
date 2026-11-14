<?php
/**
 * Plugin Name:       Nagan AI Sales Chat
 * Plugin URI:        https://www.sound-check.co.il/ai-chatbot/
 * Description:       An AI sales chat that learns your store's products and answers shoppers in Hebrew, 24/7. Connects your site to the Nagan service (14-day free trial, no credit card).
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Sound Check
 * Author URI:        https://www.sound-check.co.il/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nagan-ai-sales-chat
 *
 * @package NaganAiSalesChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NAGAN_ASC_VERSION', '1.0.0' );
define( 'NAGAN_ASC_HUB', 'https://nagan-hub.mooshshay.workers.dev' );
define( 'NAGAN_ASC_OPTION', 'nagan_asc_bot_id' );

/**
 * The connected bot ID, or an empty string.
 *
 * @return string
 */
function nagan_asc_bot_id() {
	$id = get_option( NAGAN_ASC_OPTION, '' );
	return ( is_string( $id ) && preg_match( '/^[a-z0-9]{6,24}$/', $id ) ) ? $id : '';
}

/**
 * Load the chat widget on the front end once a bot is connected.
 */
function nagan_asc_enqueue() {
	$id = nagan_asc_bot_id();
	if ( '' === $id ) {
		return;
	}
	wp_enqueue_script(
		'nagan-asc-widget',
		NAGAN_ASC_HUB . '/w.js?t=' . rawurlencode( $id ),
		array(),
		NAGAN_ASC_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'nagan_asc_enqueue', 99 );

/**
 * Settings page under Settings.
 */
function nagan_asc_menu() {
	add_options_page(
		__( 'Nagan AI Sales Chat', 'nagan-ai-sales-chat' ),
		__( 'Nagan AI Chat', 'nagan-ai-sales-chat' ),
		'manage_options',
		'nagan-ai-sales-chat',
		'nagan_asc_page'
	);
}
add_action( 'admin_menu', 'nagan_asc_menu' );

/**
 * Add a Settings link on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function nagan_asc_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=nagan-ai-sales-chat' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'nagan-ai-sales-chat' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'nagan_asc_action_links' );

/**
 * Store a one-time notice for the current admin and go back to the settings page.
 *
 * @param string $type    success or error.
 * @param string $message Text to show.
 */
function nagan_asc_back( $type, $message ) {
	set_transient(
		'nagan_asc_notice_' . get_current_user_id(),
		array(
			'type'    => ( 'success' === $type ) ? 'success' : 'error',
			'message' => $message,
		),
		60
	);
	wp_safe_redirect( admin_url( 'options-general.php?page=nagan-ai-sales-chat' ) );
	exit;
}

/**
 * Stop unless the current user is an administrator.
 */
function nagan_asc_require_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'nagan-ai-sales-chat' ) );
	}
}

/**
 * Open a free trial: send the site address, e-mail and phone to the Nagan service.
 */
function nagan_asc_handle_start() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_start' );
	if ( empty( $_POST['consent'] ) ) {
		nagan_asc_back( 'error', __( 'Please confirm that these details may be sent to the Nagan service.', 'nagan-ai-sales-chat' ) );
	}
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$phone = isset( $_POST['phone'] ) ? preg_replace( '/[^0-9+\-]/', '', sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
	if ( ! is_email( $email ) || '' === $phone ) {
		nagan_asc_back( 'error', __( 'Please enter a valid e-mail address and a mobile phone number.', 'nagan-ai-sales-chat' ) );
	}
	$response = wp_remote_post(
		NAGAN_ASC_HUB . '/api/provision',
		array(
			'timeout' => 45,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'url'   => home_url( '/' ),
					'email' => $email,
					'phone' => $phone,
					'src'   => 'wp-plugin',
				)
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		nagan_asc_back( 'error', __( 'Could not reach the Nagan service. Please try again in a few minutes.', 'nagan-ai-sales-chat' ) );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( is_array( $data ) && ! empty( $data['ok'] ) && ! empty( $data['id'] ) && preg_match( '/^[a-z0-9]{6,24}$/', (string) $data['id'] ) ) {
		update_option( NAGAN_ASC_OPTION, (string) $data['id'] );
		nagan_asc_back( 'success', __( 'Your chat is live on the site. The 14-day free trial has started.', 'nagan-ai-sales-chat' ) );
	}
	$message = ( is_array( $data ) && ! empty( $data['msg'] ) ) ? sanitize_text_field( (string) $data['msg'] ) : __( 'The trial could not be opened. Please try again.', 'nagan-ai-sales-chat' );
	nagan_asc_back( 'error', $message );
}
add_action( 'admin_post_nagan_asc_start', 'nagan_asc_handle_start' );

/**
 * Connect an existing bot by its ID.
 */
function nagan_asc_handle_save() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_save' );
	$id = isset( $_POST['bot_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['bot_id'] ) ) ) : '';
	if ( ! preg_match( '/^[a-z0-9]{6,24}$/', $id ) ) {
		nagan_asc_back( 'error', __( 'This bot ID is not valid.', 'nagan-ai-sales-chat' ) );
	}
	update_option( NAGAN_ASC_OPTION, $id );
	nagan_asc_back( 'success', __( 'The chat is connected.', 'nagan-ai-sales-chat' ) );
}
add_action( 'admin_post_nagan_asc_save', 'nagan_asc_handle_save' );

/**
 * Disconnect the chat from this site.
 */
function nagan_asc_handle_disconnect() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_disconnect' );
	delete_option( NAGAN_ASC_OPTION );
	nagan_asc_back( 'success', __( 'The chat was removed from the site.', 'nagan-ai-sales-chat' ) );
}
add_action( 'admin_post_nagan_asc_disconnect', 'nagan_asc_handle_disconnect' );

/**
 * Render the settings page.
 */
function nagan_asc_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$id     = nagan_asc_bot_id();
	$notice = get_transient( 'nagan_asc_notice_' . get_current_user_id() );
	$post   = admin_url( 'admin-post.php' );
	echo '<div class="wrap"><h1>' . esc_html__( 'Nagan AI Sales Chat', 'nagan-ai-sales-chat' ) . '</h1>';
	if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
		delete_transient( 'nagan_asc_notice_' . get_current_user_id() );
		$class = ( 'success' === $notice['type'] ) ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}
	if ( '' !== $id ) {
		echo '<p>' . esc_html__( 'The chat is connected and shown to your visitors.', 'nagan-ai-sales-chat' ) . ' <code>' . esc_html( $id ) . '</code></p>';
		echo '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( NAGAN_ASC_HUB . '/d/' . $id ) . '">' . esc_html__( 'Open your chat page', 'nagan-ai-sales-chat' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="nagan_asc_disconnect">';
		wp_nonce_field( 'nagan_asc_disconnect' );
		submit_button( __( 'Remove the chat from this site', 'nagan-ai-sales-chat' ), 'secondary' );
		echo '</form></div>';
		return;
	}
	echo '<h2>' . esc_html__( 'Start a 14-day free trial', 'nagan-ai-sales-chat' ) . '</h2>';
	echo '<p>' . esc_html__( 'Nagan reads the public products and policy pages of this site and opens an AI sales chat for it within about a minute. No credit card. The trial covers 14 days and up to 100 conversations.', 'nagan-ai-sales-chat' ) . '</p>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="nagan_asc_start">';
	wp_nonce_field( 'nagan_asc_start' );
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="nagan-asc-email">' . esc_html__( 'E-mail', 'nagan-ai-sales-chat' ) . '</label></th><td><input type="email" class="regular-text" id="nagan-asc-email" name="email" required value="' . esc_attr( get_option( 'admin_email' ) ) . '"></td></tr>';
	echo '<tr><th scope="row"><label for="nagan-asc-phone">' . esc_html__( 'Mobile phone', 'nagan-ai-sales-chat' ) . '</label></th><td><input type="tel" class="regular-text" id="nagan-asc-phone" name="phone" required></td></tr></table>';
	echo '<p><label><input type="checkbox" name="consent" value="1" required> ' . esc_html__( 'I agree that this site address, the e-mail and the phone number above are sent to the Nagan service (operated by Sound Check) to open the trial, and that the chat on my site is served by that service.', 'nagan-ai-sales-chat' ) . '</label></p>';
	echo '<p><a target="_blank" rel="noopener" href="https://www.sound-check.co.il/terms/">' . esc_html__( 'Terms of use', 'nagan-ai-sales-chat' ) . '</a> | <a target="_blank" rel="noopener" href="https://www.sound-check.co.il/privacy-policy/">' . esc_html__( 'Privacy policy', 'nagan-ai-sales-chat' ) . '</a></p>';
	submit_button( __( 'Start the free trial', 'nagan-ai-sales-chat' ) );
	echo '</form>';
	echo '<h2>' . esc_html__( 'Already have a bot ID?', 'nagan-ai-sales-chat' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="nagan_asc_save">';
	wp_nonce_field( 'nagan_asc_save' );
	echo '<p>' . esc_html__( 'Connecting a bot ID loads the chat widget from the Nagan service on the public pages of this site.', 'nagan-ai-sales-chat' ) . '</p>';
	echo '<p><input type="text" class="regular-text" name="bot_id" required pattern="[A-Za-z0-9]{6,24}"></p>';
	submit_button( __( 'Connect', 'nagan-ai-sales-chat' ), 'secondary' );
	echo '</form></div>';
}
