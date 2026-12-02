<?php
/**
 * Network CORS Origins.
 *
 * Lets any domain registered as a site, or mapped as a domain/alias, in this multisite network make
 * cross-origin requests to any other site in it (e.g. tracking.js on westwooddiscounttoo.com ->
 * westwooddiscount.com/wp-admin/admin-ajax.php).
 *
 * Why: wp-config.php used to send a hardcoded "Access-Control-Allow-Origin: https://hallofthegods.com"
 * on every request, so every sub-site's cross-origin calls were blocked by the browser. Core already
 * sends the right header for admin-ajax.php via send_origin_headers(), but only allows the current
 * site's own origin. This module widens that allowlist to the network's own domains. Unknown origins
 * stay blocked, and the header echoes the specific origin (never "*"), so credentials work.
 *
 * Loaded from BlackBOX.php, which calls CorsOrigins::boot().
 */

namespace BlackBOX\Network;

if ( ! defined( 'ABSPATH' ) ) exit;

final class CorsOrigins {

	public static function boot() {
		add_filter( 'allowed_http_origins', array( __CLASS__, 'allow_network_origins' ) );
	}

	public static function allow_network_origins( $origins ) {
		if ( ! is_multisite() ) {
			return $origins;
		}
		$origin = get_http_origin();
		$host   = $origin ? wp_parse_url( $origin, PHP_URL_HOST ) : '';
		if ( ! $host ) {
			return $origins;
		}
		$bare    = preg_replace( '/^www\./i', '', strtolower( $host ) );
		$domains = array( $bare, 'www.' . $bare );

		if ( self::is_registered_site( $domains ) || self::is_mapped_domain( $domains ) ) {
			$origins[] = $origin;
		}
		return $origins;
	}

	/** A site's own network domain (wp_blogs), on any network. */
	private static function is_registered_site( array $domains ) {
		return (bool) get_sites( array(
			'domain__in' => $domains,
			'network_id' => 0,
			'number'     => 1,
			'fields'     => 'ids',
		) );
	}

	/** A mapped domain or alias (domain-mapping plugin table), primary or not. */
	private static function is_mapped_domain( array $domains ) {
		global $wpdb;
		$table = $wpdb->base_prefix . 'domain_mapping';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return false;
		}
		$in = implode( ',', array_fill( 0, count( $domains ), '%s' ) );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE domain IN ({$in}) LIMIT 1", $domains ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}
