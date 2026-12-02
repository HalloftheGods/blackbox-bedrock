<?php
namespace BlackBOX\PublicFace;

if ( ! defined( 'ABSPATH' ) ) exit;

class Frontend_Compass_Bar {

	const OPTION_KEY = 'blackbox_bedrock_frontend_compass_bar';
	const AJAX_ACTION = 'blackbox_toggle_frontend_bar';
	const NONCE_ACTION = 'blackbox_frontend_bar_nonce';

	/**
	 * Harvested admin bar nodes ready for frontend JSON serialization.
	 *
	 * @var array
	 */
	private $harvested_nodes = [];

	/**
	 * Contextual quick links extracted from the live WP Admin Bar.
	 *
	 * @var array
	 */
	private $quick_links = [];

	public function __construct() {
		add_action( 'wp_ajax_' . self::AJAX_ACTION, [ $this, 'ajax_toggle_bar' ] );

		if ( is_admin() ) {
			return;
		}

		add_action( 'wp', [ $this, 'bootstrap_frontend' ], 20 );
	}

	/**
	 * Check whether the Compass Frontend Bar should replace the native WP admin bar.
	 *
	 * @return bool
	 */
	public function should_activate() {
		if ( ! is_user_logged_in() || ! is_admin_bar_showing() ) {
			return false;
		}

		if ( isset( $_GET['native_bar'] ) && $_GET['native_bar'] === '1' ) {
			return false;
		}

		$enabled = get_option( self::OPTION_KEY, '1' );
		return ( $enabled === '1' || $enabled === 1 || $enabled === true );
	}

	/**
	 * Register frontend hooks once WordPress query and admin bar state are ready.
	 */
	public function bootstrap_frontend() {
		if ( ! $this->should_activate() ) {
			return;
		}

		add_action( 'wp_head', [ $this, 'output_native_bar_suppression' ], 9999 );
		add_action( 'wp_before_admin_bar_render', [ $this, 'harvest_admin_bar_nodes' ], 9999 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ], 9999 );
		add_action( 'wp_footer', [ $this, 'render_mount_point' ], 9999 );
	}

	/**
	 * Hide native #wpadminbar and remove top margin gap while preserving node hooks.
	 */
	public function output_native_bar_suppression() {
		echo '<style id="blackbox-compass-bar-reset">'
			. '#wpadminbar{display:none!important;}'
			. '#youmeos-pi-trigger{display:none!important;}'
			. 'html{margin-top:0!important;}'
			. '* html body{margin-top:0!important;}'
			. 'body{padding-bottom:calc(64px + env(safe-area-inset-bottom,0px))!important;}'
			. '@media screen and (max-width:782px){html{margin-top:0!important;}}'
			. '</style>' . "\n";
	}

	/**
	 * Enqueue the Shadow DOM frontend dock script.
	 */
	public function enqueue_assets() {
		$assets_url = defined( 'WPMU_PLUGIN_URL' )
			? WPMU_PLUGIN_URL . '/blackbox-bedrock/assets'
			: content_url( 'mu-plugins/blackbox-bedrock/assets' );
		$script_file = dirname( __DIR__ ) . '/assets/js/frontend-compass-bar.js';
		$version     = file_exists( $script_file ) ? (string) filemtime( $script_file ) : '1.0.0';

		wp_enqueue_script(
			'blackbox-frontend-compass-bar',
			$assets_url . '/js/frontend-compass-bar.js',
			[],
			$version,
			true
		);
	}

	/**
	 * Snapshot all registered WP_Admin_Bar nodes into a clean nested tree.
	 */
	public function harvest_admin_bar_nodes() {
		global $wp_admin_bar;

		if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'get_nodes' ) ) {
			return;
		}

		$raw_nodes = $wp_admin_bar->get_nodes();
		if ( empty( $raw_nodes ) || ! is_array( $raw_nodes ) ) {
			return;
		}

		$this->extract_quick_links( $raw_nodes );
		$this->harvested_nodes = $this->build_node_tree( $raw_nodes );
	}

	/**
	 * Extract contextual Edit, Customize, and + New links for bottom nav slots.
	 *
	 * @param array $raw_nodes
	 */
	private function extract_quick_links( $raw_nodes ) {
		if ( isset( $raw_nodes['edit'] ) && ! empty( $raw_nodes['edit']->href ) ) {
			$this->quick_links['editUrl']   = esc_url_raw( $raw_nodes['edit']->href );
			$this->quick_links['editLabel'] = $this->clean_node_title( $raw_nodes['edit']->title ) ?: __( 'Edit', 'blackbox-bedrock' );
		}

		if ( isset( $raw_nodes['customize'] ) && ! empty( $raw_nodes['customize']->href ) ) {
			$this->quick_links['customizeUrl'] = esc_url_raw( $raw_nodes['customize']->href );
		}

		$new_items = [];
		foreach ( $raw_nodes as $node ) {
			if ( ! empty( $node->group ) ) {
				continue;
			}
			if ( $node->parent === 'new-content' && ! empty( $node->href ) ) {
				$title = $this->clean_node_title( $node->title );
				if ( $title !== '' ) {
					$new_items[] = [
						'id'    => (string) $node->id,
						'title' => $title,
						'href'  => esc_url_raw( $node->href ),
					];
				}
			}
		}
		$this->quick_links['newItems'] = $new_items;
	}

	/**
	 * Convert flat WP_Admin_Bar nodes into a clean nested tree, flattening WP group containers.
	 *
	 * @param array $raw_nodes
	 * @return array
	 */
	private function build_node_tree( $raw_nodes ) {
		$skip_ids = [
			'menu-toggle',
			'search',
			'my-account',
			'user-actions',
			'user-info',
			'edit-profile',
			'logout',
		];

		$children_by_parent = [];
		foreach ( $raw_nodes as $id => $node ) {
			if ( in_array( $id, $skip_ids, true ) ) {
				continue;
			}

			$parent_id = $this->resolve_visible_parent( $node->parent, $raw_nodes, $skip_ids );
			if ( $parent_id === false ) {
				continue;
			}

			$children_by_parent[ $parent_id ][] = $node;
		}

		return $this->serialize_branch( '', $children_by_parent, 0 );
	}

	/**
	 * Walk upward past WP group wrappers to find the nearest visible parent ID.
	 *
	 * @param string|false $parent_id
	 * @param array        $raw_nodes
	 * @param array        $skip_ids
	 * @return string|false
	 */
	private function resolve_visible_parent( $parent_id, $raw_nodes, $skip_ids ) {
		$visited = [];
		$current = is_string( $parent_id ) ? $parent_id : '';

		while ( $current !== '' ) {
			if ( isset( $visited[ $current ] ) ) {
				return false;
			}
			$visited[ $current ] = true;

			if ( in_array( $current, $skip_ids, true ) ) {
				return false;
			}

			if ( $current === 'top-secondary' || $current === 'root-default' ) {
				return '';
			}

			if ( ! isset( $raw_nodes[ $current ] ) ) {
				return '';
			}

			$parent_node = $raw_nodes[ $current ];
			if ( ! empty( $parent_node->group ) ) {
				$current = is_string( $parent_node->parent ) ? $parent_node->parent : '';
				continue;
			}

			return $current;
		}

		return '';
	}

	/**
	 * Recursively serialize a branch of admin bar nodes.
	 *
	 * @param string $parent_id
	 * @param array  $children_by_parent
	 * @param int    $depth
	 * @return array
	 */
	private function serialize_branch( $parent_id, $children_by_parent, $depth ) {
		if ( $depth > 4 || empty( $children_by_parent[ $parent_id ] ) ) {
			return [];
		}

		$result = [];
		foreach ( $children_by_parent[ $parent_id ] as $node ) {
			if ( ! empty( $node->group ) ) {
				continue;
			}

			$title    = $this->clean_node_title( $node->title );
			$href     = ! empty( $node->href ) ? esc_url_raw( $node->href ) : '';
			$children = $this->serialize_branch( (string) $node->id, $children_by_parent, $depth + 1 );

			if ( $node->id === 'comments' ) {
				$title = 'Comments' . ( $title !== '' ? " ({$title})" : '' );
			} elseif ( $node->id === 'updates' ) {
				$title = 'Updates' . ( $title !== '' ? " ({$title})" : '' );
			}

			if ( $title === '' && empty( $children ) ) {
				continue;
			}

			if ( $title === '' ) {
				$title = $this->humanize_id( (string) $node->id );
			}

			$target = '';
			if ( is_array( $node->meta ) && ! empty( $node->meta['target'] ) ) {
				$target = sanitize_text_field( (string) $node->meta['target'] );
			}

			$result[] = [
				'id'       => (string) $node->id,
				'title'    => $title,
				'href'     => $href,
				'target'   => $target,
				'children' => $children,
			];
		}

		return $result;
	}

	/**
	 * Build YouMeOS portal URL for admin trigger registration.
	 *
	 * @return string
	 */
	private function get_youmeos_url() {
		$load_mode    = get_option( 'youmeos_load_mode', 'custom_slug' );
		$custom_slug  = get_option( 'youmeos_custom_slug', '' );
		$default_path = ( $load_mode === 'custom_slug' && ! empty( $custom_slug ) ) ? '/' . $custom_slug . '/' : '/youmeos/';
		$base_url     = home_url( $default_path );

		if ( $load_mode === 'homepage' ) {
			$base_url = home_url( '/' );
		} elseif ( $load_mode === 'specific_page' ) {
			$page_id = get_option( 'youmeos_load_page_id', 0 );
			if ( $page_id ) {
				$base_url = trailingslashit( get_permalink( $page_id ) );
			}
		}

		$current_url = home_url( $_SERVER['REQUEST_URI'] ?? '' );
		$base_url    = rtrim( $base_url, '/' );
		$separator   = ( parse_url( $base_url, PHP_URL_QUERY ) === null ) ? '?' : '&';

		return $base_url . $separator . 'sparks=u-logos&skip_restore=true&fullscreen=true&logos_target=' . urlencode( $current_url );
	}

	/**
	 * Categorize harvested top-level nodes into semantic groups for My Menu.
	 *
	 * @param array $nodes
	 * @param array $new_items
	 * @return array
	 */
	private function categorize_nodes( $nodes, $new_items ) {
		$categories = [
			'create' => [
				'id'    => 'create',
				'title' => __( 'Create', 'blackbox-bedrock' ),
				'icon'  => 'plus',
				'nodes' => [],
			],
			'compass' => [
				'id'    => 'compass',
				'title' => __( 'Compass & Apps', 'blackbox-bedrock' ),
				'icon'  => 'compass',
				'nodes' => [],
			],
			'site' => [
				'id'    => 'site',
				'title' => __( 'Site & Customizer', 'blackbox-bedrock' ),
				'icon'  => 'edit',
				'nodes' => [],
			],
			'tools' => [
				'id'    => 'tools',
				'title' => __( 'Tools & Settings', 'blackbox-bedrock' ),
				'icon'  => 'tools',
				'nodes' => [],
			],
			'notifications' => [
				'id'    => 'notifications',
				'title' => __( 'Notifications & Alerts', 'blackbox-bedrock' ),
				'icon'  => 'bell',
				'nodes' => [],
			],
			'wordpress' => [
				'id'    => 'wordpress',
				'title' => __( 'WordPress Core', 'blackbox-bedrock' ),
				'icon'  => 'wp',
				'nodes' => [],
			],
			'other' => [
				'id'    => 'other',
				'title' => __( 'General', 'blackbox-bedrock' ),
				'icon'  => 'chevron',
				'nodes' => [],
			],
		];

		if ( ! empty( $new_items ) ) {
			foreach ( $new_items as $item ) {
				$categories['create']['nodes'][] = [
					'id'       => $item['id'],
					'title'    => $item['title'],
					'href'     => $item['href'],
					'children' => [],
				];
			}
		}

		foreach ( $nodes as $node ) {
			$id = $node['id'];
			if ( $id === 'new-content' ) {
				continue;
			}
			if ( strpos( $id, 'compass' ) !== false || strpos( $id, 'youmeos' ) !== false ) {
				$categories['compass']['nodes'][] = $node;
			} elseif ( in_array( $id, [ 'site-name', 'customize', 'edit', 'edit-site' ], true ) ) {
				$categories['site']['nodes'][] = $node;
			} elseif ( in_array( $id, [ 'comments', 'updates' ], true ) || strpos( $id, 'woocommerce' ) !== false ) {
				$categories['notifications']['nodes'][] = $node;
			} elseif ( strpos( $id, 'snippets' ) !== false || strpos( $id, 'blackbox' ) !== false || strpos( $id, 'kitchen' ) !== false ) {
				$categories['tools']['nodes'][] = $node;
			} elseif ( $id === 'wp-logo' ) {
				$categories['wordpress']['nodes'][] = $node;
			} else {
				$categories['other']['nodes'][] = $node;
			}
		}

		return array_values( array_filter( $categories, function( $cat ) {
			return ! empty( $cat['nodes'] );
		} ) );
	}

	/**
	 * Strip HTML/screen-reader-only markup from a WP admin bar node title.
	 *
	 * @param mixed $raw_title
	 * @return string
	 */
	private function clean_node_title( $raw_title ) {
		if ( ! is_string( $raw_title ) || $raw_title === '' ) {
			return '';
		}

		$cleaned = preg_replace( '#<span[^>]*class=["\'][^"\']*screen-reader-text[^"\']*["\'][^>]*>.*?</span>#is', '', $raw_title );
		$cleaned = wp_strip_all_tags( (string) $cleaned );
		$cleaned = html_entity_decode( $cleaned, ENT_QUOTES, 'UTF-8' );
		$cleaned = preg_replace( '/\s+/u', ' ', $cleaned );

		return trim( (string) $cleaned );
	}

	/**
	 * Fallback label from node ID when a node only rendered an icon.
	 *
	 * @param string $id
	 * @return string
	 */
	private function humanize_id( $id ) {
		$map = [
			'wp-logo'     => 'WordPress',
			'comments'    => 'Comments',
			'updates'     => 'Updates',
			'new-content' => 'New',
		];
		if ( isset( $map[ $id ] ) ) {
			return $map[ $id ];
		}
		return ucwords( str_replace( [ '-', '_' ], ' ', $id ) );
	}

	/**
	 * Resolve a Compass plugin icon URL, delegating to Xophz_Compass when available.
	 *
	 * @param string $plugin_folder
	 * @param string $text_domain
	 * @return string
	 */
	private function resolve_plugin_icon_url( $plugin_folder, $text_domain = '' ) {
		if ( class_exists( '\Xophz_Compass' ) && method_exists( '\Xophz_Compass', 'resolve_plugin_icon' ) ) {
			return \Xophz_Compass::resolve_plugin_icon( $plugin_folder, $text_domain );
		}

		$folder = trim( (string) $plugin_folder, "/\\ \t\n\r\0\x0B" );
		if ( '' === $folder ) {
			return '';
		}

		$plugin_dir = wp_make_link_relative( plugins_url( $folder ) );
		$svg_path   = WP_PLUGIN_DIR . '/' . $folder . '/icon.svg';
		if ( file_exists( $svg_path ) ) {
			return $plugin_dir . '/icon.svg?v=' . filemtime( $svg_path );
		}
		$png_path = WP_PLUGIN_DIR . '/' . $folder . '/icon.png';
		if ( file_exists( $png_path ) ) {
			return $plugin_dir . '/icon.png?v=' . filemtime( $png_path );
		}

		return '';
	}

	/**
	 * Ensure each active app has an icon/description and respect the user's saved launcher order.
	 *
	 * @param array $apps
	 * @param int   $user_id
	 * @return array
	 */
	private function prepare_apps_payload( $apps, $user_id ) {
		if ( empty( $apps ) || ! is_array( $apps ) ) {
			return [];
		}

		foreach ( $apps as $index => $app ) {
			$slug   = isset( $app['slug'] ) ? (string) $app['slug'] : '';
			$domain = ! empty( $app['textDomain'] ) ? (string) $app['textDomain'] : ( '' !== $slug ? 'xophz-compass-' . $slug : '' );
			if ( empty( $app['icon'] ) && '' !== $domain ) {
				$apps[ $index ]['icon'] = $this->resolve_plugin_icon_url( $domain, $domain );
			}
			if ( ! isset( $app['description'] ) ) {
				$apps[ $index ]['description'] = '';
			}
			if ( ! isset( $app['textDomain'] ) ) {
				$apps[ $index ]['textDomain'] = $domain;
			}
		}

		$saved_order = get_user_meta( $user_id, '_compass_plugin_order', true );
		if ( is_array( $saved_order ) && ! empty( $saved_order ) ) {
			$order_index = array_flip( array_values( $saved_order ) );
			usort( $apps, function( $a, $b ) use ( $order_index ) {
				$a_pos = isset( $order_index[ $a['textDomain'] ] ) ? $order_index[ $a['textDomain'] ] : PHP_INT_MAX;
				$b_pos = isset( $order_index[ $b['textDomain'] ] ) ? $order_index[ $b['textDomain'] ] : PHP_INT_MAX;
				if ( $a_pos !== $b_pos ) {
					return $a_pos <=> $b_pos;
				}
				return strcasecmp( $a['title'] ?? '', $b['title'] ?? '' );
			} );
		}

		return array_values( $apps );
	}

	/**
	 * Output the mount container and JSON payload in wp_footer.
	 */
	public function render_mount_point() {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return;
		}

		$roles    = is_array( $user->roles ) ? $user->roles : [];
		$role     = ! empty( $roles ) ? ucfirst( str_replace( '_', ' ', $roles[0] ) ) : $user->user_login;
		$subtitle = is_super_admin( $user->ID ) ? 'Super Admin' : $role;

		$is_admin = current_user_can( 'manage_options' );
		$is_youmeos_enabled = get_option( 'youmeos_enable_pi_trigger', true );
		$youmeos_url = ( $is_admin && $is_youmeos_enabled ) ? $this->get_youmeos_url() : '';

		$active_apps = [];
		if ( class_exists( '\Xophz_Compass' ) && method_exists( '\Xophz_Compass', 'get_active_compass_plugins' ) ) {
			$active_apps = \Xophz_Compass::get_active_compass_plugins();
		}
		$active_apps = $this->prepare_apps_payload( $active_apps, $user->ID );

		$raw_menu_title = class_exists( '\Xophz_Compass_Branding' ) && method_exists( '\Xophz_Compass_Branding', 'get_menu_title' )
			? \Xophz_Compass_Branding::get_menu_title()
			: 'My Compass';
		$branding_title = trim( (string) preg_replace( '/\s+Suite$/i', '', $raw_menu_title ) );
		if ( '' === $branding_title ) {
			$branding_title = 'My Compass';
		}

		$categories = $this->categorize_nodes( $this->harvested_nodes, $this->quick_links['newItems'] ?? [] );

		$payload = [
			'user'             => [
				'displayName' => $user->display_name ?: $user->user_login,
				'subtitle'    => $subtitle,
				'avatarUrl'   => get_avatar_url( $user->ID, [ 'size' => 72 ] ),
				'profileUrl'  => get_edit_profile_url( $user->ID ),
				'logoutUrl'   => wp_logout_url( home_url( add_query_arg( null, null ) ) ),
			],
			'siteName'         => get_bloginfo( 'name' ) ?: 'My Site',
			'branding'         => [
				'title'       => $branding_title,
				'subtitle'    => 'Software Suite',
				'compassIcon' => $this->resolve_plugin_icon_url( 'xophz-compass', 'xophz-compass' ),
			],
			'urls'             => [
				'compass'      => admin_url( 'admin.php?page=xophz-compass#/' ),
				'apps'         => admin_url( 'admin.php?page=xophz-compass#/apps' ),
				'wpAdmin'      => admin_url(),
				'editUrl'      => $this->quick_links['editUrl'] ?? '',
				'editLabel'    => $this->quick_links['editLabel'] ?? __( 'Edit', 'blackbox-bedrock' ),
				'customizeUrl' => $this->quick_links['customizeUrl'] ?? '',
				'nativeBarUrl' => add_query_arg( 'native_bar', '1' ),
				'youmeosUrl'   => $youmeos_url,
			],
			'apps'             => $active_apps,
			'categories'       => $categories,
			'newItems'         => $this->quick_links['newItems'] ?? [],
			'nodes'            => $this->harvested_nodes,
			'canManageOptions' => $is_admin,
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'nonce'            => wp_create_nonce( self::NONCE_ACTION ),
		];

		echo '<div id="blackbox-compass-bar-root"></div>' . "\n";
		echo '<script type="application/json" id="blackbox-compass-bar-data">'
			. wp_json_encode( $payload )
			. '</script>' . "\n";
	}

	/**
	 * AJAX handler to toggle the frontend Compass bar option.
	 */
	public function ajax_toggle_bar() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
		}

		$enable = isset( $_POST['enable'] ) && $_POST['enable'] === '1' ? '1' : '0';
		update_option( self::OPTION_KEY, $enable );

		wp_send_json_success( [ 'enabled' => $enable === '1' ] );
	}
}
