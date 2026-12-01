<?php
/**
 * Plugin Name:       Nagan – AI Sales Assistant & AI Chatbot for WooCommerce
 * Plugin URI:        https://www.sound-check.co.il/ai-chatbot/en/
 * Description:       An AI chatbot that learns your WooCommerce products and your site's pages and answers shoppers 24/7, in their own language: product recommendations, shipping and returns answers, lead capture. Connects your site to the Nagan service (free plan, 14-day free trial, no credit card, no API key).
 * Version:           1.2.0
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

define( 'NAGAN_ASC_VERSION', '1.2.0' );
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
 * Forget what the Nagan service last reported, so the next look asks again.
 */
function nagan_asc_forget_status() {
	delete_transient( 'nagan_asc_status' );
	delete_transient( 'nagan_asc_status_fail' );
}

/**
 * The plan and the usage of the connected bot, as last reported by the Nagan service, without asking again.
 *
 * @return array|null
 */
function nagan_asc_cached_status() {
	$id     = nagan_asc_bot_id();
	$cached = get_transient( 'nagan_asc_status' );
	return ( '' !== $id && is_array( $cached ) && isset( $cached['id'], $cached['at'] ) && $id === $cached['id'] ) ? $cached : null;
}

/**
 * The plan and the usage of the connected bot. Asks the Nagan service when the stored answer is older than $max_age seconds.
 * Only the bot ID is sent. When the service cannot be reached the last stored answer is used, and no new attempt is made for two minutes.
 *
 * @param int $max_age Seconds a stored answer stays good enough.
 * @return array|null
 */
function nagan_asc_status( $max_age = 600 ) {
	$id = nagan_asc_bot_id();
	if ( '' === $id ) {
		return null;
	}
	$cached = nagan_asc_cached_status();
	if ( is_array( $cached ) && ( time() - (int) $cached['at'] ) <= $max_age ) {
		return $cached;
	}
	if ( get_transient( 'nagan_asc_status_fail' ) ) {
		return $cached;
	}
	$response = wp_remote_get(
		NAGAN_ASC_HUB . '/api/plan-sync?id=' . rawurlencode( $id ),
		array( 'timeout' => 8 )
	);
	$data     = ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || ! isset( $data['ok'] ) ) {
		set_transient( 'nagan_asc_status_fail', 1, 2 * MINUTE_IN_SECONDS );
		return $cached;
	}
	$status = array(
		'id'    => $id,
		'found' => ! empty( $data['ok'] ),
		'plan'  => isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : '',
		'state' => isset( $data['state'] ) ? sanitize_key( (string) $data['state'] ) : '',
		'pro'   => ! empty( $data['pro'] ),
		'used'  => isset( $data['used'] ) ? max( 0, (int) $data['used'] ) : 0,
		'cap'   => isset( $data['cap'] ) ? max( 0, (int) $data['cap'] ) : 0,
		'days'  => isset( $data['days'] ) ? max( 0, (int) $data['days'] ) : 0,
		'until' => isset( $data['until'] ) ? max( 0, (int) floor( (float) $data['until'] / 1000 ) ) : 0,
		'at'    => time(),
	);
	set_transient( 'nagan_asc_status', $status, 13 * HOUR_IN_SECONDS );
	return $status;
}

/**
 * Twice a day, in the background: refresh what the Nagan service reports, so the "quota used up" notice needs no request while an admin page loads.
 */
function nagan_asc_cron_refresh() {
	nagan_asc_status( -1 );
}
add_action( 'nagan_asc_refresh', 'nagan_asc_cron_refresh' );

/**
 * Keep the background refresh scheduled while a bot is connected, and unscheduled while none is.
 */
function nagan_asc_schedule() {
	$next = wp_next_scheduled( 'nagan_asc_refresh' );
	if ( '' !== nagan_asc_bot_id() ) {
		if ( ! $next ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'twicedaily', 'nagan_asc_refresh' );
		}
	} elseif ( $next ) {
		wp_clear_scheduled_hook( 'nagan_asc_refresh' );
	}
}
add_action( 'admin_init', 'nagan_asc_schedule' );

/**
 * Stop the background refresh when the plugin is deactivated.
 */
function nagan_asc_deactivate() {
	wp_clear_scheduled_hook( 'nagan_asc_refresh' );
	nagan_asc_forget_status();
}
register_deactivation_hook( __FILE__, 'nagan_asc_deactivate' );

/**
 * Where the upgrade button leads: the checkout page of the Nagan service for this bot.
 *
 * @param string $id Bot ID.
 * @return string
 */
function nagan_asc_upgrade_url( $id ) {
	return NAGAN_ASC_HUB . '/pay?id=' . rawurlencode( $id );
}

/**
 * Terms and privacy pages of the Nagan service: Hebrew pages on a Hebrew site, English pages everywhere else.
 *
 * @return array Two addresses: terms, privacy.
 */
function nagan_asc_legal_urls() {
	if ( 0 === strpos( (string) get_locale(), 'he' ) ) {
		return array( 'https://www.sound-check.co.il/terms/', 'https://www.sound-check.co.il/privacy-policy/' );
	}
	return array( 'https://www.sound-check.co.il/ai-chatbot/en/terms/', 'https://www.sound-check.co.il/ai-chatbot/en/privacy/' );
}

/**
 * Open a free trial: send the site address, the e-mail and, if one was entered, the phone to the Nagan service.
 */
function nagan_asc_handle_start() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_start' );
	if ( empty( $_POST['consent'] ) ) {
		nagan_asc_back( 'error', __( 'Please confirm that these details may be sent to the Nagan service.', 'nagan-ai-sales-chat' ) );
	}
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$phone = isset( $_POST['phone'] ) ? preg_replace( '/[^0-9+\-]/', '', sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
	if ( ! is_email( $email ) ) {
		nagan_asc_back( 'error', __( 'Please enter a valid e-mail address.', 'nagan-ai-sales-chat' ) );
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
		nagan_asc_forget_status();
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
	nagan_asc_forget_status();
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
	nagan_asc_forget_status();
	wp_clear_scheduled_hook( 'nagan_asc_refresh' );
	nagan_asc_back( 'success', __( 'The chat was removed from the site.', 'nagan-ai-sales-chat' ) );
}
add_action( 'admin_post_nagan_asc_disconnect', 'nagan_asc_handle_disconnect' );

/**
 * The plan box on the settings page of a connected bot: plan, conversations used, and the upgrade button.
 *
 * @param string     $id     Bot ID.
 * @param array|null $status What the Nagan service reported, or null when it could not be reached.
 */
function nagan_asc_plan_box( $id, $status ) {
	if ( ! is_array( $status ) ) {
		return;
	}
	if ( empty( $status['found'] ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The Nagan service does not know this bot ID, so no chat is shown to your visitors. Remove the chat below and start again, or paste the right bot ID.', 'nagan-ai-sales-chat' ) . '</p></div>';
		return;
	}
	$plan  = $status['plan'];
	$state = $status['state'];
	$used  = (int) $status['used'];
	$cap   = (int) $status['cap'];
	$days  = (int) $status['days'];
	echo '<div class="card" style="max-width:640px"><h2 class="title">' . esc_html__( 'Your plan', 'nagan-ai-sales-chat' ) . '</h2>';
	if ( 'paid' === $plan ) {
		echo '<p><strong>' . esc_html__( 'Pro plan', 'nagan-ai-sales-chat' ) . '</strong>: ' . esc_html__( 'up to 2,000 conversations a month.', 'nagan-ai-sales-chat' );
		if ( ! empty( $status['until'] ) ) {
			/* translators: %s: a date. */
			echo ' ' . esc_html( sprintf( __( 'Paid through %s.', 'nagan-ai-sales-chat' ), wp_date( get_option( 'date_format' ), (int) $status['until'] ) ) );
		}
		echo '</p>';
		if ( 'cap' === $state ) {
			echo '<p><strong>' . esc_html__( 'This month\'s conversations are used up, so the chat is hidden from your visitors until the month renews.', 'nagan-ai-sales-chat' ) . '</strong></p>';
		}
		echo '</div>';
		return;
	}
	if ( 'trial' === $plan ) {
		echo '<p><strong>' . esc_html__( 'Free trial', 'nagan-ai-sales-chat' ) . '</strong>: ';
		if ( $cap > 0 ) {
			/* translators: 1: conversations used, 2: conversations included. */
			echo esc_html( sprintf( __( '%1$s of %2$s conversations used.', 'nagan-ai-sales-chat' ), number_format_i18n( $used ), number_format_i18n( $cap ) ) ) . ' ';
			/* translators: %s: number of days. */
			echo esc_html( sprintf( _n( '%s day left.', '%s days left.', $days, 'nagan-ai-sales-chat' ), number_format_i18n( $days ) ) ) . ' ';
		}
		echo esc_html__( 'After the trial the chat keeps working on the free plan, up to 30 conversations a month.', 'nagan-ai-sales-chat' ) . '</p>';
	} elseif ( 'free' === $plan ) {
		echo '<p><strong>' . esc_html__( 'Free plan', 'nagan-ai-sales-chat' ) . '</strong>: ';
		if ( $cap > 0 ) {
			/* translators: 1: conversations used, 2: conversations included. */
			echo esc_html( sprintf( __( '%1$s of %2$s conversations used this month.', 'nagan-ai-sales-chat' ), number_format_i18n( $used ), number_format_i18n( $cap ) ) ) . ' ';
			/* translators: %s: number of days. */
			echo esc_html( sprintf( _n( 'The count starts again in %s day.', 'The count starts again in %s days.', $days, 'nagan-ai-sales-chat' ), number_format_i18n( $days ) ) );
		} else {
			echo esc_html__( 'up to 30 conversations a month.', 'nagan-ai-sales-chat' );
		}
		echo '</p>';
	} else {
		echo '<p>' . esc_html__( 'The chat is switched off on the Nagan service.', 'nagan-ai-sales-chat' ) . '</p>';
	}
	if ( $cap > 0 ) {
		$pct = (int) min( 100, round( 100 * $used / $cap ) );
		echo '<div style="max-width:420px;height:10px;margin:0 0 14px;background:#dcdcde;border-radius:5px;overflow:hidden" role="img" aria-label="' . esc_attr( $pct . '%' ) . '"><div style="height:10px;background:' . esc_attr( ( $pct >= 100 ) ? '#d63638' : '#2271b1' ) . ';width:' . esc_attr( $pct ) . '%"></div></div>';
	}
	if ( 'cap' === $state ) {
		echo '<p><strong>' . esc_html__( 'The free conversations are used up, so the chat is hidden from your visitors until the count starts again. On the Pro plan it comes back right away.', 'nagan-ai-sales-chat' ) . '</strong></p>';
	}
	if ( 'off' !== $state ) {
		echo '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( nagan_asc_upgrade_url( $id ) ) . '">' . esc_html__( 'Upgrade to Pro', 'nagan-ai-sales-chat' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Up to 2,000 conversations a month. The price is shown on the next page, before you pay.', 'nagan-ai-sales-chat' ) . '</p>';
	}
	echo '</div>';
}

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
		$status = nagan_asc_status( 600 );
		echo '<p>' . esc_html__( 'The chat is connected and shown to your visitors.', 'nagan-ai-sales-chat' ) . ' <code>' . esc_html( $id ) . '</code></p>';
		nagan_asc_plan_box( $id, $status );
		echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( NAGAN_ASC_HUB . '/d/' . $id ) . '">' . esc_html__( 'Open your chat page', 'nagan-ai-sales-chat' ) . '</a></p>';
		echo '<p>' . esc_html__( 'Is the chat useful for your shop? A short review helps other store owners find it.', 'nagan-ai-sales-chat' ) . ' <a target="_blank" rel="noopener" href="https://wordpress.org/support/plugin/nagan-ai-sales-chat/reviews/#new-post">' . esc_html__( 'Leave a review on WordPress.org', 'nagan-ai-sales-chat' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="nagan_asc_disconnect">';
		wp_nonce_field( 'nagan_asc_disconnect' );
		submit_button( __( 'Remove the chat from this site', 'nagan-ai-sales-chat' ), 'secondary' );
		echo '</form></div>';
		return;
	}
	$legal = nagan_asc_legal_urls();
	echo '<h2>' . esc_html__( 'Start a 14-day free trial', 'nagan-ai-sales-chat' ) . '</h2>';
	echo '<p>' . esc_html__( 'Nagan reads the public products and policy pages of this site and opens an AI sales chat for it within about a minute. No credit card and no API key. The trial covers 14 days and up to 100 conversations. After the trial the chat keeps working free of charge, up to 30 conversations a month.', 'nagan-ai-sales-chat' ) . '</p>';
	echo '<form method="post" action="' . esc_url( $post ) . '"><input type="hidden" name="action" value="nagan_asc_start">';
	wp_nonce_field( 'nagan_asc_start' );
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="nagan-asc-email">' . esc_html__( 'E-mail', 'nagan-ai-sales-chat' ) . '</label></th><td><input type="email" class="regular-text" id="nagan-asc-email" name="email" required value="' . esc_attr( get_option( 'admin_email' ) ) . '"></td></tr>';
	echo '<tr><th scope="row"><label for="nagan-asc-phone">' . esc_html__( 'Phone (optional)', 'nagan-ai-sales-chat' ) . '</label></th><td><input type="tel" class="regular-text" id="nagan-asc-phone" name="phone"></td></tr></table>';
	echo '<p><label><input type="checkbox" name="consent" value="1" required> ' . esc_html__( 'I agree that this site address, the e-mail and, if entered, the phone number above are sent to the Nagan service (operated by Sound Check) to open the trial, and that the chat on my site is served by that service.', 'nagan-ai-sales-chat' ) . '</label></p>';
	echo '<p><a target="_blank" rel="noopener" href="' . esc_url( $legal[0] ) . '">' . esc_html__( 'Terms of use', 'nagan-ai-sales-chat' ) . '</a> | <a target="_blank" rel="noopener" href="' . esc_url( $legal[1] ) . '">' . esc_html__( 'Privacy policy', 'nagan-ai-sales-chat' ) . '</a></p>';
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

/**
 * Add Support and review links under the plugin on the Plugins screen.
 *
 * @param array  $links Existing links.
 * @param string $file  Plugin file of the row.
 * @return array
 */
function nagan_asc_row_meta( $links, $file ) {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $links;
	}
	$links[] = '<a target="_blank" rel="noopener" href="https://wordpress.org/support/plugin/nagan-ai-sales-chat/">' . esc_html__( 'Support', 'nagan-ai-sales-chat' ) . '</a>';
	$links[] = '<a target="_blank" rel="noopener" href="https://wordpress.org/support/plugin/nagan-ai-sales-chat/reviews/#new-post">' . esc_html__( 'Leave a review', 'nagan-ai-sales-chat' ) . '</a>';
	return $links;
}
add_filter( 'plugin_row_meta', 'nagan_asc_row_meta', 10, 2 );

/**
 * On the Plugins screen, remind an administrator that the chat is not connected yet.
 * Shown only there, only until a bot is connected, and it can be dismissed for good.
 */
function nagan_asc_setup_notice() {
	if ( ! current_user_can( 'manage_options' ) || '' !== nagan_asc_bot_id() || get_option( 'nagan_asc_hide_notice' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	$start   = admin_url( 'options-general.php?page=nagan-ai-sales-chat' );
	$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=nagan_asc_dismiss' ), 'nagan_asc_dismiss' );
	echo '<div class="notice notice-info"><p>' . esc_html__( 'The Nagan AI chat is active but not connected yet. Starting the free trial takes about a minute: no credit card and no API key.', 'nagan-ai-sales-chat' ) . ' <a class="button button-primary" href="' . esc_url( $start ) . '">' . esc_html__( 'Start the free trial', 'nagan-ai-sales-chat' ) . '</a> <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'nagan-ai-sales-chat' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'nagan_asc_setup_notice' );

/**
 * Hide the reminder for good.
 */
function nagan_asc_handle_dismiss() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_dismiss' );
	update_option( 'nagan_asc_hide_notice', 1, false );
	wp_safe_redirect( admin_url( 'plugins.php' ) );
	exit;
}
add_action( 'admin_post_nagan_asc_dismiss', 'nagan_asc_handle_dismiss' );

/**
 * On the Dashboard and the Plugins screen, tell an administrator that the free conversations are used up and the chat is hidden.
 * It reads the stored answer only (no request while the page loads) and can be dismissed for 30 days.
 */
function nagan_asc_cap_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
		return;
	}
	$status = nagan_asc_cached_status();
	if ( ! is_array( $status ) || empty( $status['found'] ) || 'cap' !== $status['state'] || 'paid' === $status['plan'] ) {
		return;
	}
	if ( ( time() - (int) get_option( 'nagan_asc_cap_hide', 0 ) ) < 30 * DAY_IN_SECONDS ) {
		return;
	}
	$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=nagan_asc_cap_dismiss' ), 'nagan_asc_cap_dismiss' );
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'The Nagan AI chat has used up its free conversations and is hidden from your visitors until the count starts again. On the Pro plan it comes back right away.', 'nagan-ai-sales-chat' ) . ' <a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( nagan_asc_upgrade_url( $status['id'] ) ) . '">' . esc_html__( 'Upgrade to Pro', 'nagan-ai-sales-chat' ) . '</a> <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'nagan-ai-sales-chat' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'nagan_asc_cap_notice' );

/**
 * Hide the "used up" notice for 30 days.
 */
function nagan_asc_handle_cap_dismiss() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_cap_dismiss' );
	update_option( 'nagan_asc_cap_hide', time(), false );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
	exit;
}
add_action( 'admin_post_nagan_asc_cap_dismiss', 'nagan_asc_handle_cap_dismiss' );
