<?php
/**
 * Admin Host Redirect.
 *
 * Sends wp-admin page loads on hallofthegods.com to www.hallofthegods.com.
 *
 * Why: wp-admin loads on both hosts, but rest_url() always returns the www host. From the bare domain
 * that makes every REST call cross-origin, so scripts that do not opt in to sending cookies (the WPMU
 * DEV login, for one) fail with "Cookie check failed".
 *
 * Only GET page loads move. Form submissions, admin-ajax.php and admin-post.php stay where they were
 * sent, and no other domain in the network is affected.
 *
 * Loaded from BlackBOX.php, which calls AdminHostRedirect::boot().
 */

namespace BlackBOX\Network;

if ( ! defined( 'ABSPATH' ) ) exit;

final class AdminHostRedirect {

	const FROM_HOST = 'hallofthegods.com';
	const TO_ORIGIN = 'https://www.hallofthegods.com';

	public static function boot() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ), 0 );
	}

	public static function maybe_redirect() {
		$target = self::target(
			isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '',
			isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : '',
			isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''
		);
		if ( '' === $target ) {
			return;
		}

		nocache_headers();
		// Not wp_safe_redirect(): the host is a constant, and its fallback URL could loop back here.
		wp_redirect( $target, 302, 'BlackBOX' );
		exit;
	}

	/** The www URL to send this request to, or '' to leave it alone. */
	public static function target( string $host, string $method, string $uri ): string {
		$host = preg_replace( '/:\d+$/', '', strtolower( $host ) );
		if ( self::FROM_HOST !== $host || 'GET' !== strtoupper( $method ) ) {
			return '';
		}

		$path = (string) strtok( $uri, '?' );
		if ( 0 !== strpos( $path, '/wp-admin/' ) || preg_match( '#/admin-(ajax|post)\.php$#', $path ) ) {
			return '';
		}

		return self::TO_ORIGIN . $uri;
	}
}
