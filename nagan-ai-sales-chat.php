<?php
/**
 * Plugin Name:       Nagan – AI Sales Assistant & AI Chatbot for WooCommerce
 * Plugin URI:        https://www.sound-check.co.il/ai-chatbot/en/
 * Description:       An AI chatbot that learns your WooCommerce products and your site's pages and answers shoppers 24/7, in their own language: product recommendations, shipping and returns answers, lead capture. Connects your site to the Nagan service (free plan, 14-day free trial, no credit card, no API key).
 * Version:           1.3.0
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

define( 'NAGAN_ASC_VERSION', '1.3.0' );
define( 'NAGAN_ASC_HUB', 'https://nagan-hub.mooshshay.workers.dev' );
define( 'NAGAN_ASC_OPTION', 'nagan_asc_bot_id' );
define( 'NAGAN_ASC_PUSH', 'nagan_asc_push' );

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
 * For a bot that is read from inside WordPress, the public products and policy pages are sent again as well.
 */
function nagan_asc_cron_refresh() {
	nagan_asc_status( -1 );
	nagan_asc_push_pack();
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
	wp_clear_scheduled_hook( 'nagan_asc_push_pack' );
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
 * True when this site has an address the Nagan service cannot open a chat for: a local, private or test address.
 *
 * @return bool
 */
function nagan_asc_is_local() {
	$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	if ( '' === $host || false === strpos( $host, '.' ) ) {
		return true;
	}
	return (bool) preg_match( '/(^|\.)localhost$|\.local$|\.internal$|\.test$|\.invalid$|\.example$|^\d{1,3}(\.\d{1,3}){3}$|^\[/', $host );
}

/**
 * Plain text: no tags, no shortcode tags (the text a page builder wraps in them is kept), entities decoded, at most $max characters.
 *
 * @param string $text Text that may hold HTML.
 * @param int    $max  Most characters to keep.
 * @return string
 */
function nagan_asc_plain( $text, $max ) {
	$text = html_entity_decode( wp_strip_all_tags( (string) $text, true ), ENT_QUOTES, 'UTF-8' );
	$text = (string) preg_replace( '/\[\/?[a-zA-Z][^\]]{0,2000}\]/', ' ', $text );
	$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
}

/**
 * One product in the shape the Nagan service stores: only what any visitor can see on the product page.
 *
 * @param WC_Product $product The product.
 * @return array|null
 */
function nagan_asc_pack_row( $product ) {
	$id   = (int) $product->get_id();
	$name = nagan_asc_plain( $product->get_name(), 200 );
	$url  = (string) get_permalink( $id );
	if ( $id <= 0 || '' === $name || '' === $url ) {
		return null;
	}
	if ( $product->is_type( 'variable' ) ) {
		$price = (float) $product->get_variation_price( 'min', true );
		$reg   = (float) $product->get_variation_regular_price( 'min', true );
	} else {
		$price = (float) wc_get_price_to_display( $product );
		$raw   = (string) $product->get_regular_price();
		$reg   = ( '' !== $raw ) ? (float) wc_get_price_to_display( $product, array( 'price' => $raw ) ) : $price;
	}
	$buy   = (bool) $product->is_purchasable();
	$stock = (bool) $product->is_in_stock();
	$image = $product->get_image_id() ? wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
	$terms = wp_get_post_terms( $id, 'product_cat' );
	$cats  = array();
	$plain = (int) get_option( 'default_product_cat', 0 );
	foreach ( ( is_array( $terms ) ? $terms : array() ) as $term ) {
		if ( (int) $term->term_id !== $plain ) {
			$cats[] = nagan_asc_plain( $term->name, 60 );
		}
	}
	$short = nagan_asc_plain( $product->get_short_description(), 420 );
	if ( '' === $short ) {
		$short = nagan_asc_plain( $product->get_description(), 420 );
	}
	return array(
		'id'    => $id,
		'name'  => $name,
		'url'   => $url,
		'price' => round( $price, 4 ),
		'reg'   => round( $reg, 4 ),
		'sale'  => (bool) $product->is_on_sale() && $reg > $price,
		'stock' => $stock,
		'buy'   => $buy,
		'img'   => $image ? (string) $image : '',
		'cats'  => array_slice( $cats, 0, 8 ),
		'short' => $short,
		'sku'   => (string) $product->get_sku(),
		'add'   => ( $product->is_type( 'simple' ) && $buy && $stock ) ? add_query_arg( 'add-to-cart', $id, home_url( '/' ) ) : '',
	);
}

/**
 * The IDs of one page of public products: published, visible in the catalog, not password protected.
 *
 * @param int  $paged   Page number, from 1.
 * @param bool $by_sale True to list best sellers first, false to list the newest first.
 * @return array
 */
function nagan_asc_pack_ids( $paged, $by_sale ) {
	$args = array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => 100,
		'paged'          => $paged,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'orderby'        => array( 'ID' => 'DESC' ),
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Hidden products must stay out; runs in the background or on one button press, at most ten pages.
		'tax_query'      => array(
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-catalog' ),
				'operator' => 'NOT IN',
			),
		),
	);
	if ( $by_sale ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Best sellers first, as the chat expects; runs in the background or on one button press, at most ten pages.
		$args['meta_key'] = 'total_sales';
		$args['orderby']  = array(
			'meta_value_num' => 'DESC',
			'ID'             => 'DESC',
		);
	}
	$ids = get_posts( $args );
	return is_array( $ids ) ? $ids : array();
}

/**
 * Public products of this shop, best sellers first.
 *
 * @param int $limit Most products to return.
 * @return array
 */
function nagan_asc_pack_products( $limit ) {
	$out = array();
	if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'wc_get_price_to_display' ) || ! post_type_exists( 'product' ) ) {
		return $out;
	}
	$seen  = array();
	$found = 0;
	// First the products that carry a sales count, best sellers first. Then, newest first, the ones that carry none
	// (products that were written straight into the database).
	foreach ( array( true, false ) as $by_sale ) {
		$paged = 1;
		while ( $found < $limit && $paged <= 10 ) {
			$ids = nagan_asc_pack_ids( $paged, $by_sale );
			if ( empty( $ids ) ) {
				break;
			}
			foreach ( $ids as $product_id ) {
				$product_id = (int) $product_id;
				if ( $found >= $limit || isset( $seen[ $product_id ] ) ) {
					continue;
				}
				$seen[ $product_id ] = true;
				$product             = wc_get_product( $product_id );
				$row                 = ( $product && is_a( $product, 'WC_Product' ) ) ? nagan_asc_pack_row( $product ) : null;
				if ( $row ) {
					$out[] = $row;
					++$found;
				}
			}
			++$paged;
		}
	}
	return $out;
}

/**
 * The readable text of a page, with a line break where a paragraph ends. Shortcode tags are removed, but not the text
 * that a page builder (Divi, WPBakery) wraps in them, because that text is what visitors read.
 *
 * @param WP_Post $post The page.
 * @return string
 */
function nagan_asc_page_text( $post ) {
	$html = (string) preg_replace( '/<(br|\/p|\/div|\/li|\/h[1-6]|\/tr)\b[^>]*>/i', "\n", (string) $post->post_content );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	$text = (string) preg_replace( '/\[\/?[a-zA-Z][^\]\n]{0,2000}\]/', ' ', $text );
	$text = (string) preg_replace( '/[ \t]+/', ' ', $text );
	$text = trim( (string) preg_replace( '/\s*\n\s*/', "\n", $text ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 8000 ) : substr( $text, 0, 8000 );
}

/**
 * The public policy, about and contact pages of this site: published pages without a password, at most seven.
 *
 * @return array
 */
function nagan_asc_pack_pages() {
	$policy = '/shipping|delivery|return|refund|terms|polic|warranty|guarantee|cancel|versand|lieferung|r(ü|u)ckgabe|widerruf|\bagb\b|livraison|retour|rembours|\bcgv\b|env(í|i)o|devoluci|reembolso|spedizion|\breso\b|rimbors|verzend|garant|משלוח|החזר|ביטול|תקנון|מדיניות|אחריות/iu';
	$about  = '/about|contact|faq|services|pricing|prices|kontakt|über uns|ueber-uns|uber-uns|à propos|a-propos|contacto|sobre|chi siamo|contatti|preise|tarifs|precios|אודות|עלינו|מי אנחנו|צור קשר|צרו קשר|יצירת קשר|שאלות|שירותים|מחירון/iu';
	$never  = '/privacy|cookie|cart|checkout|account|login|wishlist|compare|datenschutz|confidentialit|privacidad|warenkorb|kasse|panier|carrito|פרטיות|עוגיות|נגישות|סל קניות|תשלום/iu';
	$forced = array();
	foreach ( array( 'woocommerce_terms_page_id', 'woocommerce_refund_returns_page_id' ) as $option ) {
		$forced[] = (int) get_option( $option, 0 );
	}
	$skipped = array();
	foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_shop_page_id', 'wp_page_for_privacy_policy' ) as $option ) {
		$skipped[] = (int) get_option( $option, 0 );
	}
	$front = ( 'page' === get_option( 'show_on_front' ) ) ? (int) get_option( 'page_on_front', 0 ) : 0;
	$pages = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => 100,
			'orderby'                => 'menu_order title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$high  = array();
	$low   = array();
	$home  = null;
	foreach ( ( is_array( $pages ) ? $pages : array() ) as $page ) {
		$pid = (int) $page->ID;
		if ( $pid === $front ) {
			$home = $page;
			continue;
		}
		if ( in_array( $pid, $skipped, true ) ) {
			continue;
		}
		$label = (string) $page->post_title . ' ' . rawurldecode( (string) $page->post_name );
		if ( in_array( $pid, $forced, true ) ) {
			$high[] = $page;
		} elseif ( preg_match( $never, $label ) ) {
			continue;
		} elseif ( preg_match( $policy, $label ) ) {
			$high[] = $page;
		} elseif ( preg_match( $about, $label ) ) {
			$low[] = $page;
		}
	}
	$picked = array();
	foreach ( array_slice( $high, 0, 4 ) as $page ) {
		$picked[] = array( $page, true );
	}
	foreach ( array_slice( $low, 0, 3 ) as $page ) {
		$picked[] = array( $page, false );
	}
	if ( $home && count( $picked ) < 3 ) {
		$picked[] = array( $home, false );
	}
	$out = array();
	foreach ( $picked as $pair ) {
		$text = nagan_asc_page_text( $pair[0] );
		if ( strlen( $text ) < 120 ) {
			continue;
		}
		$out[] = array(
			'title' => nagan_asc_plain( $pair[0]->post_title, 120 ),
			'url'   => (string) get_permalink( $pair[0] ),
			'text'  => $text,
			'hi'    => $pair[1],
		);
	}
	return $out;
}

/**
 * The site pack: a copy of what any visitor can see on this site, which the Nagan service uses when it cannot read the site from outside.
 *
 * @param int $limit Most products to include.
 * @return array
 */
function nagan_asc_build_pack( $limit ) {
	$pack = array(
		'v'        => 1,
		'name'     => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
		'desc'     => wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES ),
		'locale'   => (string) get_locale(),
		'cur'      => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '',
		'products' => nagan_asc_pack_products( max( 1, (int) $limit ) ),
		'pages'    => nagan_asc_pack_pages(),
	);
	/**
	 * Filters the copy of the public products and pages before it is sent to the Nagan service.
	 *
	 * @param array $pack The site pack.
	 */
	$filtered = apply_filters( 'nagan_asc_pack', $pack );
	return is_array( $filtered ) ? $filtered : $pack;
}

/**
 * The push key of the connected bot, or an empty string. Only a bot that the Nagan service built from the site pack has one.
 *
 * @return string
 */
function nagan_asc_push_key() {
	$id   = nagan_asc_bot_id();
	$push = get_option( NAGAN_ASC_PUSH );
	if ( '' === $id || ! is_array( $push ) || empty( $push['id'] ) || empty( $push['key'] ) || $id !== $push['id'] ) {
		return '';
	}
	return preg_match( '/^[a-z0-9]{16,48}$/', (string) $push['key'] ) ? (string) $push['key'] : '';
}

/**
 * Remember the push key that came with a new bot, or drop a stored key that belongs to another bot.
 *
 * @param string $id  Bot ID that was just connected.
 * @param string $key Push key from the service, or an empty string.
 */
function nagan_asc_store_push( $id, $key ) {
	if ( preg_match( '/^[a-z0-9]{16,48}$/', $key ) ) {
		update_option(
			NAGAN_ASC_PUSH,
			array(
				'id'  => $id,
				'key' => $key,
			),
			false
		);
		delete_option( 'nagan_asc_push_at' );
		if ( ! wp_next_scheduled( 'nagan_asc_push_pack' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'nagan_asc_push_pack' );
		}
		return;
	}
	$stored = get_option( NAGAN_ASC_PUSH );
	if ( is_array( $stored ) && ( empty( $stored['id'] ) || $id !== $stored['id'] ) ) {
		delete_option( NAGAN_ASC_PUSH );
		delete_option( 'nagan_asc_push_at' );
	}
}

/**
 * Send a fresh site pack to the Nagan service, for a bot that is read from inside WordPress.
 *
 * @return bool|null True when the service stored it, false when it did not, null when this bot is read from outside.
 */
function nagan_asc_push_pack() {
	$key = nagan_asc_push_key();
	if ( '' === $key ) {
		return null;
	}
	$body = wp_json_encode(
		array(
			'id'   => nagan_asc_bot_id(),
			'key'  => $key,
			'pack' => nagan_asc_build_pack( 500 ),
		)
	);
	$data = null;
	if ( false !== $body ) {
		$response = wp_remote_post(
			NAGAN_ASC_HUB . '/api/pack',
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => $body,
			)
		);
		$data     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	}
	$ok = is_array( $data ) && ! empty( $data['ok'] );
	update_option(
		'nagan_asc_push_at',
		array(
			'at' => time(),
			'ok' => $ok ? 1 : 0,
			'n'  => ( $ok && isset( $data['n'] ) ) ? max( 0, (int) $data['n'] ) : 0,
		),
		false
	);
	return $ok;
}
add_action( 'nagan_asc_push_pack', 'nagan_asc_push_pack' );

/**
 * The "Send the products now" button of a bot that is read from inside WordPress.
 */
function nagan_asc_handle_push() {
	nagan_asc_require_admin();
	check_admin_referer( 'nagan_asc_push' );
	$sent = nagan_asc_push_pack();
	if ( true === $sent ) {
		nagan_asc_back( 'success', __( 'The products and the policy pages were sent to the Nagan service.', 'nagan-ai-sales-chat' ) );
	}
	nagan_asc_back( 'error', __( 'The Nagan service did not take the update. It is tried again by itself twice a day.', 'nagan-ai-sales-chat' ) );
}
add_action( 'admin_post_nagan_asc_push', 'nagan_asc_handle_push' );

/**
 * On the settings page of a bot that is read from inside WordPress: say so, show when the products were last sent, and offer to send them now.
 */
function nagan_asc_pack_box() {
	if ( '' === nagan_asc_push_key() ) {
		return;
	}
	$last = get_option( 'nagan_asc_push_at' );
	echo '<div class="card" style="max-width:640px"><h2 class="title">' . esc_html__( 'Read from inside WordPress', 'nagan-ai-sales-chat' ) . '</h2>';
	echo '<p>' . esc_html__( 'The Nagan service could not read this site from outside, so the plugin sends it the public products and policy pages of the site: now, and again twice a day. Up to 500 best-selling products are sent.', 'nagan-ai-sales-chat' ) . '</p>';
	if ( is_array( $last ) && ! empty( $last['at'] ) ) {
		$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['at'] );
		if ( ! empty( $last['ok'] ) ) {
			/* translators: 1: date and time, 2: number of products. */
			echo '<p>' . esc_html( sprintf( __( 'Last sent: %1$s. Products in the chat: %2$s.', 'nagan-ai-sales-chat' ), $when, number_format_i18n( isset( $last['n'] ) ? (int) $last['n'] : 0 ) ) ) . '</p>';
		} else {
			/* translators: %s: date and time. */
			echo '<p>' . esc_html( sprintf( __( 'The last attempt, on %s, did not go through. It is tried again by itself.', 'nagan-ai-sales-chat' ), $when ) ) . '</p>';
		}
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nagan_asc_push">';
	wp_nonce_field( 'nagan_asc_push' );
	submit_button( __( 'Send the products now', 'nagan-ai-sales-chat' ), 'secondary', 'submit', false );
	echo '</form></div>';
}

/**
 * Open a free trial: send the site address, the e-mail and, if one was entered, the phone to the Nagan service,
 * together with the site pack (see nagan_asc_build_pack).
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
	if ( nagan_asc_is_local() ) {
		nagan_asc_back( 'error', __( 'This site has a local or private address, so a chat cannot be opened for it. Install the plugin on the live site and start the trial there.', 'nagan-ai-sales-chat' ) );
	}
	$request = array(
		'url'   => home_url( '/' ),
		'email' => $email,
		'phone' => $phone,
		'src'   => 'wp-plugin',
		'pack'  => nagan_asc_build_pack( 200 ),
	);
	$body    = wp_json_encode( $request );
	if ( false === $body ) {
		unset( $request['pack'] );
		$body = wp_json_encode( $request );
	}
	$response = wp_remote_post(
		NAGAN_ASC_HUB . '/api/provision',
		array(
			'timeout' => 45,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => $body,
		)
	);
	if ( is_wp_error( $response ) ) {
		nagan_asc_back( 'error', __( 'Could not reach the Nagan service. Please try again in a few minutes.', 'nagan-ai-sales-chat' ) );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( is_array( $data ) && ! empty( $data['ok'] ) && ! empty( $data['id'] ) && preg_match( '/^[a-z0-9]{6,24}$/', (string) $data['id'] ) ) {
		update_option( NAGAN_ASC_OPTION, (string) $data['id'] );
		nagan_asc_store_push( (string) $data['id'], isset( $data['push'] ) ? (string) $data['push'] : '' );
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
	nagan_asc_store_push( $id, '' );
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
	wp_clear_scheduled_hook( 'nagan_asc_push_pack' );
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
		nagan_asc_pack_box();
		if ( '' !== nagan_asc_push_key() ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'See the chat on your site', 'nagan-ai-sales-chat' ) . '</a></p>';
		} else {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( NAGAN_ASC_HUB . '/d/' . $id ) . '">' . esc_html__( 'Open your chat page', 'nagan-ai-sales-chat' ) . '</a></p>';
		}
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
	echo '<p><label><input type="checkbox" name="consent" value="1" required> ' . esc_html__( 'I agree that this site address, the e-mail and, if entered, the phone number above, and a copy of the public products and policy pages of this site, are sent to the Nagan service (operated by Sound Check) to open the trial, and that the chat on my site is served by that service.', 'nagan-ai-sales-chat' ) . '</label></p>';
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
