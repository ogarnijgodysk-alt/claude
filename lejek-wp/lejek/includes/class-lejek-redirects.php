<?php
/**
 * Redirects: old address (e.g. an OptimizePress funnel page) → new page on the same site.
 * The check runs as soon as Lejek is loaded (lejek.php), before OptimizePress, WooCommerce and the
 * theme load, so a visitor on an old address waits as little as possible and addresses that are not
 * ordinary WordPress pages (OptimizePress funnels) are covered too.
 */

defined( 'ABSPATH' ) || exit;

class Lejek_Redirects {

	const OPTION = 'lejek_redirects';
	const MAX    = 200;

	public static function init() {
		add_action( 'admin_post_lejek_redirect_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_lejek_redirect_remove', array( __CLASS__, 'handle_remove' ) );
	}

	/** @return array<string, array{to:string, created:int, by:string}> Old path => target. */
	public static function all() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	/** List for the API and the admin panel. */
	public static function rows() {
		$out = array();
		foreach ( self::all() as $from => $r ) {
			$out[] = array(
				'from'    => $from,
				'to'      => $r['to'],
				'created' => isset( $r['created'] ) ? gmdate( 'c', (int) $r['created'] ) : null,
				'by'      => isset( $r['by'] ) ? $r['by'] : '',
			);
		}
		return $out;
	}

	private static function host( $host ) {
		return preg_replace( '/^www\./', '', strtolower( (string) $host ) );
	}

	/**
	 * Path of an address on this site: /a/b/ (no domain, no parameters, lowercase, trailing slash).
	 * Returns '' for other domains, the home page and WordPress's own addresses (panel, login, API, files).
	 */
	public static function normalize_from( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || 0 === strpos( $value, '//' ) ) {
			return '';
		}
		$p = wp_parse_url( $value );
		if ( false === $p ) {
			return '';
		}
		if ( ! empty( $p['host'] ) && self::host( $p['host'] ) !== self::host( wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return '';
		}
		$path = isset( $p['path'] ) ? rawurldecode( $p['path'] ) : '';
		if ( preg_match( '/[\x00-\x1f\x7f]/', $path ) ) {
			return '';
		}
		$path = trim( preg_replace( '#/+#', '/', $path ), '/' );
		if ( '' === $path || false !== strpos( $path, '..' ) ) {
			return ''; // strona główna albo próba wyjścia poza katalog
		}
		$path = strtolower( '/' . $path . '/' );
		if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|wp-cron\.php|xmlrpc\.php)(/|$)#', $path ) ) {
			return '';
		}
		return $path;
	}

	/** Target: a path on this site (/new-page/) or a full address on the same domain. Returns '' when not allowed. */
	public static function normalize_to( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || 0 === strpos( $value, '//' ) || preg_match( '/[\x00-\x1f\x7f\s]/', $value ) ) {
			return '';
		}
		$p = wp_parse_url( $value );
		if ( false === $p ) {
			return '';
		}
		if ( isset( $p['scheme'] ) || isset( $p['host'] ) ) {
			$scheme = isset( $p['scheme'] ) ? strtolower( $p['scheme'] ) : '';
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $p['host'] ) ) {
				return '';
			}
			if ( self::host( $p['host'] ) !== self::host( wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return '';
			}
			return esc_url_raw( $value );
		}
		if ( 0 !== strpos( $value, '/' ) ) {
			return '';
		}
		return esc_url_raw( home_url( $value ) );
	}

	/**
	 * Add or change a redirect.
	 *
	 * @return array|WP_Error The saved redirect.
	 */
	public static function set( $from, $to, $who = 'admin' ) {
		$f = self::normalize_from( $from );
		if ( '' === $f ) {
			return new WP_Error( 'lejek_redirect', 'Stary adres musi być adresem na tej stronie, np. /stara-strona/ (nie strona główna ani adresy panelu WordPressa).' );
		}
		$t = self::normalize_to( $to );
		if ( '' === $t ) {
			return new WP_Error( 'lejek_redirect', 'Nowy adres musi być na tej samej stronie, np. /nowa-strona/ albo pełny adres w tej domenie.' );
		}
		$t_path = self::normalize_from( $t );
		if ( $t_path === $f ) {
			return new WP_Error( 'lejek_redirect', 'Ten adres przekierowywałby sam na siebie.' );
		}
		$list = self::all();
		if ( '' !== $t_path && isset( $list[ $t_path ] ) ) {
			return new WP_Error( 'lejek_redirect', 'Nowy adres sam jest przekierowany (' . $t_path . '). Wskaż stronę docelową bezpośrednio.' );
		}
		foreach ( $list as $old => $r ) {
			if ( $old !== $f && self::normalize_from( $r['to'] ) === $f ) {
				return new WP_Error( 'lejek_redirect', 'Na ten adres przekierowuje już ' . $old . '. Najpierw zmień tamto przekierowanie.' );
			}
		}
		if ( ! isset( $list[ $f ] ) && count( $list ) >= self::MAX ) {
			return new WP_Error( 'lejek_redirect', 'Za dużo przekierowań (najwyżej ' . self::MAX . ').' );
		}
		$list[ $f ] = array(
			'to'      => $t,
			'created' => time(),
			'by'      => sanitize_text_field( (string) $who ),
		);
		update_option( self::OPTION, $list, true );
		Lejek_DB::flush_pages();
		return array(
			'from' => $f,
			'to'   => $t,
		);
	}

	/** @return bool Whether such a redirect existed. */
	public static function remove( $from ) {
		$f    = self::normalize_from( $from );
		$list = self::all();
		if ( '' === $f || ! isset( $list[ $f ] ) ) {
			return false;
		}
		unset( $list[ $f ] );
		update_option( self::OPTION, $list, true );
		Lejek_DB::flush_pages();
		return true;
	}

	/**
	 * Visitor on an old address → temporary redirect (302) to the new one, with parameters (UTM, fbclid) kept.
	 * Called from lejek.php while plugins load: only functions loaded before plugins are used here.
	 */
	public static function maybe_redirect() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$list = self::all();
		if ( ! $list ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = self::normalize_from( strtok( (string) $uri, '?' ) );
		if ( '' === $path || ! isset( $list[ $path ] ) ) {
			return;
		}
		$target = $list[ $path ]['to'];
		$query  = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $query && ! preg_match( '/[\x00-\x1f\x7f\s]/', $query ) ) {
			$target .= ( false === strpos( $target, '?' ) ? '?' : '&' ) . $query;
		}
		// wp_safe_redirect() (pluggable.php) is not loaded yet at this point. The target was checked on save
		// (same domain, esc_url_raw) and the parameters have no control characters, so the header is safe.
		if ( headers_sent() || preg_match( '/[\x00-\x1f\x7f]/', $target ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Redirect-By: Lejek' );
		header( 'Location: ' . $target, true, 302 );
		exit;
	}

	/* ---------- Panel ---------- */

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-redirects' ) );
		exit;
	}

	public static function handle_add() {
		self::guard( 'lejek_redirect_add' );
		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$r    = self::set( $from, $to, wp_get_current_user()->user_login );
		if ( is_wp_error( $r ) ) {
			Lejek_Admin::flash( $r->get_error_message(), 'error' );
		} else {
			Lejek_Agent::log( 'Dodano przekierowanie', $r['from'] . ' → ' . $r['to'], wp_get_current_user()->user_login );
			Lejek_Admin::flash( 'Zapisano przekierowanie ' . $r['from'] . ' → ' . $r['to'] . '.', 'success' );
		}
		self::back();
	}

	public static function handle_remove() {
		self::guard( 'lejek_redirect_remove' );
		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		if ( self::remove( $from ) ) {
			Lejek_Agent::log( 'Usunięto przekierowanie', $from, wp_get_current_user()->user_login );
			Lejek_Admin::flash( 'Usunięto przekierowanie ' . $from . '.', 'success' );
		}
		self::back();
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rows = self::rows();
		?>
		<div class="wrap lejek-wrap">
			<h1>Przekierowania</h1>
			<p>Gość wchodzący na stary adres trafia od razu na nowy. Parametry z reklam (UTM, fbclid) przechodzą dalej.
				Działa także dla starych stron OptimizePress. Przekierowanie jest tymczasowe (302), więc po usunięciu przeglądarki od razu wracają do starego adresu.</p>
			<?php if ( $rows ) : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>Stary adres</th><th>Nowy adres</th><th>Dodane</th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><code><?php echo esc_html( $r['from'] ); ?></code></td>
							<td><a href="<?php echo esc_url( $r['to'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $r['to'] ); ?></a></td>
							<td><?php echo esc_html( $r['created'] ? wp_date( 'j M Y, H:i', strtotime( $r['created'] ) ) : '—' ); ?><?php echo $r['by'] ? ' · ' . esc_html( $r['by'] ) : ''; ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Usunąć to przekierowanie?');">
									<?php wp_nonce_field( 'lejek_redirect_remove' ); ?>
									<input type="hidden" name="action" value="lejek_redirect_remove">
									<input type="hidden" name="from" value="<?php echo esc_attr( $r['from'] ); ?>">
									<button class="button-link-delete" type="submit">Usuń</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><em>Nie ma jeszcze przekierowań.</em></p>
			<?php endif; ?>
			<h2>Dodaj przekierowanie</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'lejek_redirect_add' ); ?>
				<input type="hidden" name="action" value="lejek_redirect_add">
				<p><label>Stary adres<br><input type="text" name="from" class="regular-text" placeholder="/stara-strona/" required></label></p>
				<p><label>Nowy adres<br><input type="text" name="to" class="regular-text" placeholder="/nowa-strona/" required></label></p>
				<p><button class="button button-primary" type="submit">Zapisz przekierowanie</button></p>
			</form>
		</div>
		<?php
	}
}
