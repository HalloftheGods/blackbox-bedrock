<?php
namespace BlackBOX;

if ( ! defined( 'ABSPATH' ) ) exit;

class Error {
	public function __construct() {
		if ( ! empty( get_option( 'blackbox_bedrock_disabled' ) ) || ( defined( 'BLACKBOX_BEDROCK_DISABLE' ) && BLACKBOX_BEDROCK_DISABLE ) ) {
			return;
		}
		add_filter( 'wp_die_handler', [ $this, 'blackbox_die_handler' ], 999 );
		add_filter( 'wp_php_error_message', [ $this, 'blackbox_error_message' ], 999, 2 );
	}

	public function blackbox_die_handler() {
		return [ $this, 'render_error_template' ];
	}

	public function blackbox_error_message( $message, $error ) {
		return 'Something went wrong on our end. Please try again shortly.';
	}

	public function render_error_template( $message, $title = '', $args = [] ) {
		$code = is_array( $args ) && isset( $args['response'] ) ? (int) $args['response'] : 500;
		$isAjaxOrJson = ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() );

		// If it's a permission denial (403/401) or AJAX request, use standard WP die output
		if ( $code === 403 || $code === 401 || $isAjaxOrJson ) {
			_default_wp_die_handler( $message, $title, $args );
			die();
		}

		if ( is_wp_error( $message ) ) {
			if ( empty( $title ) ) {
				$error_data = $message->get_error_data();
				if ( is_array( $error_data ) && isset( $error_data['title'] ) ) {
					$title = (string) $error_data['title'];
				}
			}
			$errors = $message->get_error_messages();
			$message = ! empty( $errors ) ? implode( '<br>', $errors ) : '';
		} elseif ( ! is_string( $message ) ) {
			$message = '';
		}

		if ( empty( $title ) ) {
			$title = $this->default_title( $code );
		}

		$badge = ( $code === 404 ) ? '404 - Not Found' : ( ( $code >= 400 && $code < 500 ) ? 'Notice' : 'System Notice' );
		$status_text = ( $code === 404 ) ? 'Resource not found' : ( ( $code >= 400 && $code < 500 ) ? 'Action halted' : ( $code === 503 ? 'Maintenance in progress' : 'Unexpected error' ) );

		// Read by error-template.php.
		$http_status = $code;

		include __DIR__ . '/error-template.php';
		die();
	}

	private function default_title( $code ) {
		if ( $code === 503 ) {
			return 'Scheduled Maintenance';
		}
		if ( $code === 404 ) {
			return 'Page Not Found';
		}
		return ( $code >= 400 && $code < 500 ) ? 'Request Not Completed' : 'Something Went Wrong';
	}
}
