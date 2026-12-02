<?php
/**
 * Per-Site Turnstile Keys (Defender).
 *
 * Gives any site, on any network, its own Cloudflare Turnstile key/secret in Defender. Managed from
 * Network Admin -> Settings -> Turnstile Keys on the main network. Sites without their own keys are
 * untouched.
 *
 * Why: Defender keeps its CAPTCHA settings once per network (site option "wd_recaptcha_settings",
 * JSON). A Turnstile widget allows at most 10 hostnames, so some sites need their own widget.
 *
 * Storage: one map, blog_id => { key, secret }, kept as a network option of the MAIN network
 * (get_main_network_id()), so every network reads the same list. Same option and menu slug the old
 * standalone mu-plugin used, so no data moves.
 *
 * Loaded from BlackBOX.php, which calls TurnstileKeys::boot().
 */

namespace BlackBOX\PerSite;


if ( ! defined( 'ABSPATH' ) ) exit;

final class TurnstileKeys {
	const DEFENDER_OPTION = 'wd_recaptcha_settings';
	const MAP_OPTION      = 'xophz_turnstile_site_keys';
	const PAGE            = 'xophz-turnstile-keys';

	private static $network_turnstile = null;
	private static $map               = null;

	public static function boot() {
		add_filter( 'site_option_' . self::DEFENDER_OPTION, array( __CLASS__, 'filter_read' ) );
		add_filter( 'pre_update_site_option_' . self::DEFENDER_OPTION, array( __CLASS__, 'filter_write' ) );
		add_action( 'network_admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'network_admin_edit_' . self::PAGE, array( __CLASS__, 'handle_save' ) );
	}

	/* ---------- storage ---------- */

	private static function main_network_id() {
		return function_exists( 'get_main_network_id' ) ? (int) get_main_network_id() : 1;
	}

	private static function map() {
		if ( null === self::$map ) {
			$m         = get_network_option( self::main_network_id(), self::MAP_OPTION, array() );
			self::$map = is_array( $m ) ? $m : array();
		}
		return self::$map;
	}

	private static function save_map( array $map ) {
		self::$map = $map;
		update_network_option( self::main_network_id(), self::MAP_OPTION, $map );
	}

	private static function site_keys( $blog_id = null ) {
		$blog_id = (int) ( $blog_id ?: get_current_blog_id() );
		$row     = self::map()[ $blog_id ] ?? null;
		if ( ! is_array( $row ) ) {
			return null;
		}
		$key    = trim( (string) ( $row['key'] ?? '' ) );
		$secret = trim( (string) ( $row['secret'] ?? '' ) );
		return ( '' !== $key && '' !== $secret ) ? array( $key, $secret ) : null;
	}

	private static function decode( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		$data = is_string( $value ) ? json_decode( $value, true ) : null;
		return is_array( $data ) ? $data : null;
	}

	/* ---------- Defender filters ---------- */

	public static function filter_read( $value ) {
		if ( is_network_admin() ) {
			return $value;
		}
		$keys = self::site_keys();
		$data = self::decode( $value );
		if ( null === $keys || null === $data || 'turnstile' !== ( $data['provider'] ?? '' ) ) {
			return $value;
		}
		$t = ( isset( $data['data_turnstile'] ) && is_array( $data['data_turnstile'] ) ) ? $data['data_turnstile'] : array();
		self::$network_turnstile = array( 'key' => $t['key'] ?? '', 'secret' => $t['secret'] ?? '' );
		$t['key']               = $keys[0];
		$t['secret']            = $keys[1];
		$data['data_turnstile'] = $t;
		return is_array( $value ) ? $data : wp_json_encode( $data );
	}

	/** Never let a site's own keys be saved into the shared Defender option. */
	public static function filter_write( $value ) {
		$keys = self::site_keys();
		$data = self::decode( $value );
		if ( null === $keys || null === $data || ! isset( $data['data_turnstile'] ) || ! is_array( $data['data_turnstile'] ) ) {
			return $value;
		}
		$t = $data['data_turnstile'];
		if ( ( $t['key'] ?? '' ) !== $keys[0] || ( $t['secret'] ?? '' ) !== $keys[1] ) {
			return $value;
		}
		if ( null === self::$network_turnstile ) {
			remove_filter( 'site_option_' . self::DEFENDER_OPTION, array( __CLASS__, 'filter_read' ) );
			$stored = self::decode( get_site_option( self::DEFENDER_OPTION ) );
			add_filter( 'site_option_' . self::DEFENDER_OPTION, array( __CLASS__, 'filter_read' ) );
			$st = ( $stored && isset( $stored['data_turnstile'] ) && is_array( $stored['data_turnstile'] ) ) ? $stored['data_turnstile'] : array();
			self::$network_turnstile = array( 'key' => $st['key'] ?? '', 'secret' => $st['secret'] ?? '' );
		}
		$data['data_turnstile']['key']    = self::$network_turnstile['key'];
		$data['data_turnstile']['secret'] = self::$network_turnstile['secret'];
		return is_array( $value ) ? $data : wp_json_encode( $data );
	}

	/* ---------- Network Admin page (main network only) ---------- */

	public static function menu() {
		if ( (int) get_current_network_id() !== self::main_network_id() ) {
			return;
		}
		add_submenu_page( 'settings.php', 'Turnstile Keys', 'Turnstile Keys', 'manage_network_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	private static function site_name( $site ) {
		return $site->domain . untrailingslashit( $site->path );
	}

	private static function site_label( $site, $sort ) {
		return 'id' === $sort
			? sprintf( '#%d  %s', $site->blog_id, self::site_name( $site ) )
			: sprintf( '%s  (#%d)', self::site_name( $site ), $site->blog_id );
	}

	/** A-Z ignores a leading "www." so example.com and www.example.com sit together. */
	private static function sort_key( $site ) {
		return strtolower( preg_replace( '/^www\./i', '', self::site_name( $site ) ) );
	}

	private static function sort_sites( array $sites, $sort ) {
		usort(
			$sites,
			static function ( $a, $b ) use ( $sort ) {
				if ( 'id' === $sort ) {
					return (int) $a->blog_id <=> (int) $b->blog_id;
				}
				return strnatcmp( self::sort_key( $a ), self::sort_key( $b ) ) ?: ( (int) $a->blog_id <=> (int) $b->blog_id );
			}
		);
		return $sites;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		$map   = self::map();
		$sort  = ( isset( $_GET['sort'] ) && 'id' === $_GET['sort'] ) ? 'id' : 'name';
		$sites = self::sort_sites( get_sites( array( 'number' => 0 ) ), $sort );
		$base  = network_admin_url( 'settings.php?page=' . self::PAGE );
		$sort_link = static function ( $key, $text ) use ( $sort, $base ) {
			return $sort === $key
				? '<strong>' . esc_html( $text ) . '</strong>'
				: '<a href="' . esc_url( add_query_arg( 'sort', $key, $base ) ) . '">' . esc_html( $text ) . '</a>';
		};
		// Rows for the "own keys" table, sorted the same way as the dropdown.
		$rows = array();
		foreach ( $map as $blog_id => $row ) {
			$rows[] = array( 'id' => (int) $blog_id, 'row' => $row, 'site' => get_site( (int) $blog_id ) );
		}
		usort(
			$rows,
			static function ( $a, $b ) use ( $sort ) {
				if ( 'id' === $sort || ! $a['site'] || ! $b['site'] ) {
					return $a['id'] <=> $b['id'];
				}
				return strnatcmp( self::sort_key( $a['site'] ), self::sort_key( $b['site'] ) );
			}
		);
		$msg   = isset( $_GET['updated'] ) ? sanitize_key( $_GET['updated'] ) : '';
		$action = esc_url( network_admin_url( 'edit.php?action=' . self::PAGE ) );
		?>
		<div class="wrap">
			<h1>Turnstile Keys</h1>
			<p>Give a site its own Cloudflare Turnstile widget instead of the shared one in Defender. Works for sites on every network. Sites not listed here keep Defender's shared keys. Defender must be set to Turnstile on that site's network.</p>
			<?php if ( 'saved' === $msg ) : ?><div class="notice notice-success"><p>Saved. Purge that site's page cache if the login page still shows the old widget.</p></div><?php endif; ?>
			<?php if ( 'removed' === $msg ) : ?><div class="notice notice-success"><p>Removed. That site is back on the shared keys.</p></div><?php endif; ?>
			<?php if ( 'invalid' === $msg ) : ?><div class="notice notice-error"><p>Pick a site and enter both the site key and the secret.</p></div><?php endif; ?>

			<p>Sort: <?php echo $sort_link( 'name', 'A–Z' ); ?> | <?php echo $sort_link( 'id', 'Site ID' ); ?></p>

			<h2>Sites with their own keys</h2>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Site</th><th>Site key</th><th>Secret</th><th></th></tr></thead>
				<tbody>
				<?php if ( empty( $map ) ) : ?>
					<tr><td colspan="4">None yet.</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) :
					$blog_id = $r['id'];
					$row     = $r['row'];
					$site    = $r['site']; ?>
					<tr>
						<td><?php echo esc_html( $site ? self::site_label( $site, $sort ) : '#' . (int) $blog_id . ' (deleted site)' ); ?></td>
						<td><code><?php echo esc_html( (string) ( $row['key'] ?? '' ) ); ?></code></td>
						<td><?php echo ! empty( $row['secret'] ) ? 'set' : '<strong>missing</strong>'; ?></td>
						<td>
							<form method="post" action="<?php echo $action; ?>" style="margin:0">
								<?php wp_nonce_field( self::PAGE ); ?>
								<input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>">
								<input type="hidden" name="blog_id" value="<?php echo (int) $blog_id; ?>">
								<input type="hidden" name="op" value="remove">
								<button class="button button-link-delete" type="submit" onclick="return confirm('Remove this site\'s own keys?');">Remove</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2 style="margin-top:2em">Add or replace keys</h2>
			<form method="post" action="<?php echo $action; ?>">
				<?php wp_nonce_field( self::PAGE ); ?>
								<input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>">
				<input type="hidden" name="op" value="save">
				<table class="form-table" role="presentation">
					<tr><th><label for="tk-site">Site</label></th><td>
						<select id="tk-site" name="blog_id" required>
							<option value="">Choose a site…</option>
							<?php foreach ( $sites as $site ) : ?>
								<option value="<?php echo (int) $site->blog_id; ?>"><?php echo esc_html( self::site_label( $site, $sort ) . '  · network ' . (int) $site->network_id ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
					<tr><th><label for="tk-key">Site key</label></th><td><input id="tk-key" name="site_key" class="regular-text" autocomplete="off" required></td></tr>
					<tr><th><label for="tk-secret">Secret key</label></th><td><input id="tk-secret" name="secret_key" type="password" class="regular-text" autocomplete="new-password" required>
						<p class="description">Stored like Defender stores its own secret. It is never shown again here.</p></td></tr>
				</table>
				<?php submit_button( 'Save keys' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_save() {
		if ( ! current_user_can( 'manage_network_options' ) || (int) get_current_network_id() !== self::main_network_id() ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( self::PAGE );
		$blog_id = isset( $_POST['blog_id'] ) ? absint( $_POST['blog_id'] ) : 0;
		$op      = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : '';
		$map     = self::map();
		$result  = 'invalid';

		if ( 'remove' === $op && $blog_id ) {
			unset( $map[ $blog_id ] );
			self::save_map( $map );
			$result = 'removed';
		} elseif ( 'save' === $op && $blog_id && get_site( $blog_id ) ) {
			$key    = trim( sanitize_text_field( wp_unslash( $_POST['site_key'] ?? '' ) ) );
			$secret = trim( sanitize_text_field( wp_unslash( $_POST['secret_key'] ?? '' ) ) );
			if ( '' !== $key && '' !== $secret ) {
				$map[ $blog_id ] = array( 'key' => $key, 'secret' => $secret );
				self::save_map( $map );
				$result = 'saved';
			}
		}
		$sort = ( isset( $_POST['sort'] ) && 'id' === $_POST['sort'] ) ? 'id' : 'name';
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'updated' => $result, 'sort' => $sort ), network_admin_url( 'settings.php' ) ) );
		exit;
	}
}

