<?php
defined( 'ABSPATH' ) || exit;

/**
 * Połączenie z Claude: osobny klucz z uprawnieniami, które wybiera administrator.
 *
 * Claude używa go z czatu, żeby tworzyć i zmieniać strony i ankiety, ustawiać stronę główną, dodawać produkty
 * z cenami i czytać statystyki. Nie zna hasła administratora. Klucz działa tylko w adresach /lejek/v1/agent/…,
 * nie daje wejścia do panelu ani do innych części WordPressa. Każde użycie trafia do dziennika.
 *
 * Czego Claude nie może: usuwać stron ani produktów, zmieniać ustawień i kluczy Stripe, robić zwrotów,
 * instalować wtyczek, zarządzać użytkownikami.
 */
class Lejek_Agent {

	const OPTION    = 'lejek_agent';
	const LOG       = 'lejek_agent_log';
	const NS        = 'lejek/v1';
	const BASE      = '/agent';
	const MAX_FAILS = 20;  // błędnych prób z jednego IP na 15 minut
	const RATE      = 120; // zapytań na minutę

	/** Ostrzeżenie, gdy baza nie zapisała ustawienia strony. */
	private static $meta_warning = '';

	/** ID administratora, w którego imieniu działa klucz, gdy bieżące zapytanie przeszło weryfikację. */
	private static $owner = 0;

	public static function init() {
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'authenticate' ), 999 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_lejek_agent_token', array( __CLASS__, 'handle_token' ) );
		add_action( 'admin_post_lejek_agent_revoke', array( __CLASS__, 'handle_revoke' ) );
		add_action( 'admin_post_lejek_agent_perms', array( __CLASS__, 'handle_perms' ) );
	}

	/* ---------- Ustawienia ---------- */

	/** Uprawnienie => [opis, domyślnie włączone]. */
	public static function perms_labels() {
		return array(
			'read'     => array( 'Podgląd: strony, produkty, statystyki', true ),
			'pages'    => array( 'Tworzenie i edycja stron (jako szkic)', true ),
			'publish'  => array( 'Publikowanie stron i zmiany na opublikowanych stronach', true ),
			'home'     => array( 'Ustawianie strony głównej', true ),
			'products' => array( 'Produkty i ceny (zakładają się też w Stripe)', true ),
			'forms'    => array( 'Ankiety: tworzenie i zmiany (nowe jako szkic)', true ),
			'orders'   => array( 'Zamówienia i leady z danymi klientów (imię, e-mail, telefon)', false ),
			'scripts'  => array( 'Skrypty i style w stronach (JavaScript, <style>, czcionki)', false ),
			'hooks'    => array( 'Gdzie trafiają leady: adresy webhooków Make (każda zmiana wysyła Ci e-mail)', false ),
		);
	}

	public static function settings() {
		$defaults = array(
			'hash'    => '',
			'hint'    => '',
			'user'    => 0,
			'created' => 0,
			'used'    => 0,
			'ttl'     => 90,
			'perms'   => array(),
		);
		$a        = get_option( self::OPTION, array() );
		$a        = wp_parse_args( is_array( $a ) ? $a : array(), $defaults );
		$a['perms'] = is_array( $a['perms'] ) ? $a['perms'] : array();
		foreach ( self::perms_labels() as $key => $label ) {
			$a['perms'][ $key ] = isset( $a['perms'][ $key ] ) ? (bool) $a['perms'][ $key ] : $label[1];
		}
		return $a;
	}

	/** Po ilu dniach klucz wygasa (0 = nigdy). */
	public static function ttl_options() {
		return array(
			30  => '30 dniach',
			90  => '90 dniach',
			180 => '180 dniach',
			365 => 'roku',
			0   => 'nigdy nie wygasa',
		);
	}

	/** Kiedy wygasa obecny klucz (znacznik czasu) albo 0, gdy nie wygasa / nie ma klucza. */
	public static function expires( $a = null ) {
		$a = $a ? $a : self::settings();
		return ( $a['hash'] && (int) $a['ttl'] > 0 ) ? (int) $a['created'] + (int) $a['ttl'] * DAY_IN_SECONDS : 0;
	}

	public static function can( $perm ) {
		$a = self::settings();
		return ! empty( $a['perms'][ $perm ] );
	}

	/**
	 * Tworzy nowy klucz (poprzedni przestaje działać). W bazie zostaje tylko jego skrót SHA-256.
	 *
	 * @return string Klucz do jednorazowego pokazania administratorowi.
	 */
	public static function create_token( $user_id ) {
		$token        = 'lejek_' . bin2hex( random_bytes( 24 ) );
		$a            = self::settings();
		$a['hash']    = hash( 'sha256', $token );
		$a['hint']    = substr( $token, -4 );
		$a['user']    = (int) $user_id;
		$a['created'] = time();
		$a['used']    = 0;
		update_option( self::OPTION, $a, false );
		return $token;
	}

	public static function revoke() {
		$a         = self::settings();
		$a['hash'] = '';
		$a['hint'] = '';
		$a['user'] = 0;
		update_option( self::OPTION, $a, false );
	}

	/* ---------- Dziennik ---------- */

	public static function log( $action, $detail = '', $who = 'Claude' ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				't'  => time(),
				'w'  => $who,
				'a'  => $action,
				'd'  => mb_substr( (string) $detail, 0, 300 ),
				'ip' => self::ip(),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 300 ), false );
	}

	public static function log_entries( $limit = 50 ) {
		$log = get_option( self::LOG, array() );
		return array_slice( is_array( $log ) ? $log : array(), 0, $limit );
	}

	/* ---------- Weryfikacja klucza ---------- */

	private static function ip() {
		return Lejek_Security::client_ip();
	}

	/** Czy bieżące zapytanie REST idzie do adresów Claude (/lejek/v1/agent/…). */
	private static function is_agent_route() {
		global $wp;
		$route = ( $wp && isset( $wp->query_vars['rest_route'] ) ) ? (string) $wp->query_vars['rest_route'] : '';
		$route = strtolower( '/' . trim( $route, '/' ) . '/' );
		return 0 === strpos( $route, '/' . self::NS . self::BASE . '/' );
	}

	/** Klucz z nagłówka X-Lejek-Token albo Authorization: Bearer lejek_… ('' gdy brak). */
	private static function presented_token() {
		if ( ! empty( $_SERVER['HTTP_X_LEJEK_TOKEN'] ) ) {
			return trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_LEJEK_TOKEN'] ) ) );
		}
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) && preg_match( '/^Bearer\s+(lejek_\S+)$/i', trim( wp_unslash( $_SERVER[ $key ] ) ), $m ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				return $m[1];
			}
		}
		return '';
	}

	/**
	 * Uruchamia się przy każdym zapytaniu REST. Dla adresów Claude sprawdza klucz i działa w imieniu
	 * administratora, który go utworzył. Dla wszystkich innych adresów nic nie zmienia.
	 */
	public static function authenticate( $result ) {
		if ( ! self::is_agent_route() ) {
			return $result;
		}
		$token = self::presented_token();
		if ( '' === $token ) {
			return $result;
		}

		$ip   = self::ip();
		$key  = 'lejek_agent_fail_' . md5( $ip );
		$fail = (int) get_transient( $key );
		if ( $fail >= self::MAX_FAILS ) {
			return new WP_Error( 'lejek_locked', 'Zbyt wiele błędnych prób z tego adresu. Spróbuj za 15 minut.', array( 'status' => 429 ) );
		}

		$a = self::settings();
		if ( '' === $a['hash'] || ! hash_equals( $a['hash'], hash( 'sha256', $token ) ) ) {
			set_transient( $key, $fail + 1, 15 * MINUTE_IN_SECONDS );
			return new WP_Error( 'lejek_bad_token', 'Nieprawidłowy albo odłączony klucz Claude.', array( 'status' => 401 ) );
		}

		$expires = self::expires( $a );
		if ( $expires && time() > $expires ) {
			return new WP_Error( 'lejek_expired', 'Klucz Claude wygasł ' . wp_date( 'Y-m-d', $expires ) . '. Utwórz nowy w Lejek → Ustawienia → Połączenie z Claude.', array( 'status' => 401 ) );
		}

		$user = get_userdata( (int) $a['user'] );
		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			return new WP_Error( 'lejek_owner', 'Osoba, która utworzyła klucz, nie jest już administratorem. Utwórz nowy klucz.', array( 'status' => 401 ) );
		}

		// Bez zgody „Skrypty i style” klucz nie może zapisywać kodu JavaScript: skrypt na stronie działa w przeglądarce
		// administratora, który ją otworzy, więc ktoś z wykradzionym kluczem mógłby przez niego przejąć panel.
		// Filtr musi być dodany przed wp_set_current_user(), bo wtedy WordPress włącza oczyszczanie treści (kses).
		if ( empty( $a['perms']['scripts'] ) ) {
			$owner_id = (int) $user->ID;
			add_filter(
				'user_has_cap',
				function ( $allcaps, $caps, $args, $u ) use ( $owner_id ) {
					if ( $u && (int) $u->ID === $owner_id ) {
						$allcaps['unfiltered_html'] = false;
					}
					return $allcaps;
				},
				999,
				4
			);
		}
		wp_set_current_user( $user->ID );
		self::$owner = (int) $user->ID;

		if ( time() - (int) $a['used'] > MINUTE_IN_SECONDS ) {
			$a['used'] = time();
			update_option( self::OPTION, $a, false );
		}
		return true;
	}

	/** permission_callback dla każdego adresu Claude. */
	public static function check( $perm ) {
		if ( ! self::$owner || get_current_user_id() !== self::$owner ) {
			return new WP_Error( 'lejek_no_token', 'Brak klucza Claude. Utwórz go w Lejek → Ustawienia → Połączenie z Claude.', array( 'status' => 401 ) );
		}
		if ( ! self::can( $perm ) ) {
			return self::perm_error( $perm );
		}
		$key = 'lejek_agent_rate_' . gmdate( 'YmdHi' );
		$n   = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, 2 * MINUTE_IN_SECONDS );
		if ( $n > self::RATE ) {
			return new WP_Error( 'lejek_rate', 'Za dużo zapytań. Spróbuj za minutę.', array( 'status' => 429 ) );
		}
		return true;
	}

	private static function perm_error( $perm ) {
		$labels = self::perms_labels();
		return new WP_Error(
			'lejek_perm',
			sprintf( 'Brak zgody na: „%s”. Można ją włączyć w Lejek → Ustawienia → Połączenie z Claude.', $labels[ $perm ][0] ),
			array( 'status' => 403 )
		);
	}

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	private static function respond( $data, $status = 200 ) {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/* ---------- Adresy ---------- */

	public static function routes() {
		$id   = '/(?P<id>\d+)';
		$list = array(
			array( '/site', 'GET', 'site', 'read' ),
			array( '/pages', 'GET', 'pages_list', 'read' ),
			array( '/pages', 'POST', 'page_create', 'pages' ),
			array( '/pages' . $id, 'GET', 'page_get', 'read' ),
			array( '/pages' . $id, 'POST', 'page_update', 'pages' ),
			array( '/front-page', 'POST', 'front_page', 'home' ),
			array( '/products', 'GET', 'products_list', 'read' ),
			array( '/products', 'POST', 'product_create', 'products' ),
			array( '/products' . $id, 'POST', 'product_update', 'products' ),
			array( '/stats', 'GET', 'stats', 'read' ),
			array( '/forms', 'GET', 'forms_list', 'read' ),
			array( '/forms', 'POST', 'form_create', 'forms' ),
			array( '/forms' . $id, 'GET', 'form_get', 'read' ),
			array( '/forms' . $id, 'POST', 'form_update', 'forms' ),
			array( '/forms' . $id . '/hooks', 'POST', 'form_hooks', 'hooks' ),
			array( '/leads', 'GET', 'leads', 'orders' ),
			array( '/calendar', 'GET', 'calendar', 'read' ),
			array( '/team', 'GET', 'team_status', 'read' ),
			array( '/team', 'POST', 'team_set', 'hooks' ),
			array( '/team/zoom-test', 'POST', 'team_zoom_test', 'hooks' ),
			array( '/orders', 'GET', 'orders', 'orders' ),
			array( '/log', 'GET', 'log_list', 'read' ),
			array( '/redirects', 'GET', 'redirects_list', 'read' ),
			array( '/redirects', 'POST', 'redirect_set', 'publish' ),
		);
		foreach ( $list as $r ) {
			$perm = $r[3];
			register_rest_route(
				self::NS,
				self::BASE . $r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( __CLASS__, $r[2] ),
					'permission_callback' => function () use ( $perm ) {
						return self::check( $perm );
					},
				)
			);
		}
	}

	/* ---------- Strona ---------- */

	private static function front_desc() {
		$id = (int) get_option( 'page_on_front' );
		if ( 'page' !== get_option( 'show_on_front' ) || ! $id ) {
			return array(
				'type'    => 'posts',
				'page_id' => 0,
				'title'   => 'Najnowsze wpisy',
			);
		}
		return array(
			'type'    => 'page',
			'page_id' => $id,
			'title'   => get_the_title( $id ),
			'link'    => get_permalink( $id ),
		);
	}

	public static function site() {
		$a    = self::settings();
		$mode = Lejek_Settings::mode();
		self::log( 'Podgląd strony', 'informacje o witrynie' );
		return self::respond(
			array(
				'name'            => get_bloginfo( 'name' ),
				'url'             => home_url( '/' ),
				'wordpress'       => get_bloginfo( 'version' ),
				'php'             => PHP_VERSION,
				'lejek'           => LEJEK_VERSION,
				'timezone'        => wp_timezone_string(),
				'theme'           => wp_get_theme()->get( 'Name' ),
				'block_theme'     => wp_is_block_theme(),
				'front_page'      => self::front_desc(),
				'thankyou_page'   => (int) Lejek_Settings::get( 'thankyou_page' ),
				'stripe'          => array(
					'mode'    => $mode,
					'key'     => '' !== Lejek_Settings::secret_key(),
					'webhook' => '' !== Lejek_Settings::webhook_secret( $mode ),
				),
				'permissions'     => $a['perms'],
				'unfiltered_html' => current_user_can( 'unfiltered_html' ),
				'db_postmeta'     => Lejek_DB::postmeta_counter(),
				'cache'           => array(
					'object_cache'      => (bool) wp_using_ext_object_cache(),
					'w3tc'              => defined( 'W3TC' ) || function_exists( 'w3tc_dbcache_flush' ),
					'db_cache_bypassed' => defined( 'DONOTCACHEDB' ) && DONOTCACHEDB,
				),
			)
		);
	}

	/* ---------- Strony ---------- */

	private static function page_out( $post, $with_content = false ) {
		$out = array(
			'id'           => (int) $post->ID,
			'title'        => $post->post_title,
			'slug'         => $post->post_name,
			'status'       => $post->post_status,
			'link'         => get_permalink( $post ),
			'has_password' => '' !== $post->post_password,
			'blank'        => (bool) get_post_meta( $post->ID, '_lejek_blank', true ),
			'noindex'      => (bool) get_post_meta( $post->ID, '_lejek_noindex', true ),
			'is_front'     => 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID,
			'modified'     => mysql_to_rfc3339( $post->post_modified_gmt ),
			'edit_link'    => admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' ),
		);
		if ( $with_content ) {
			$out['content'] = $post->post_content;
		}
		return $out;
	}

	/** Czy HTML zawiera kod, który WordPress wytnie użytkownikowi bez prawa do skryptów. */
	private static function has_code( $html ) {
		return (bool) preg_match( '/<(script|style|iframe|link|meta|object|embed|svg|base)\b|\son[a-z]+\s*=|javascript:/i', (string) $html );
	}

	/** Gdy WordPress zmienił zapisany kod strony, mówimy o tym zamiast udawać, że zapisało się dokładnie. */
	private static function with_warning( array $out, $intended, $post ) {
		if ( null !== $intended && $post->post_content !== $intended ) {
			$out['warning'] = 'WordPress zmienił część kodu strony przy zapisie. Sprawdź stronę w przeglądarce.';
		}
		if ( self::$meta_warning ) {
			$out['warning'] = trim( ( isset( $out['warning'] ) ? $out['warning'] . ' ' : '' ) . self::$meta_warning );
		}
		return $out;
	}

	private static function page_or_error( $id ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || 'page' !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			return self::error( 'lejek_not_found', 'Nie ma takiej strony.', 404 );
		}
		return $post;
	}

	/**
	 * Treść z pola html albo html_base64. Base64 przechodzi przez zapory serwerów, które blokują
	 * zapytania zawierające znacznik <script>.
	 *
	 * @return string|null|WP_Error null, gdy nie podano treści.
	 */
	private static function html_param( WP_REST_Request $req ) {
		$b64 = $req->get_param( 'html_base64' );
		if ( null !== $b64 ) {
			$html = base64_decode( preg_replace( '/\s+/', '', (string) $b64 ), true );
			if ( false === $html || ! wp_check_invalid_utf8( $html ) ) {
				return self::error( 'lejek_html', 'Pole html_base64 nie jest poprawnym base64 z tekstem UTF-8.' );
			}
			return $html;
		}
		$html = $req->get_param( 'html' );
		return null === $html ? null : (string) $html;
	}

	/** Pola strony z zapytania. Zwraca tylko te, które podano. */
	private static function page_fields( WP_REST_Request $req ) {
		$f = array();

		$title = $req->get_param( 'title' );
		if ( null !== $title ) {
			$f['post_title'] = sanitize_text_field( (string) $title );
		}

		$html = self::html_param( $req );
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		if ( null !== $html ) {
			if ( ! current_user_can( 'unfiltered_html' ) && self::has_code( $html ) ) {
				if ( ! self::can( 'scripts' ) ) {
					return self::perm_error( 'scripts' );
				}
				return self::error( 'lejek_unfiltered', 'Na tej stronie WordPress nie pozwala zapisywać skryptów ani stylów w treści (DISALLOW_UNFILTERED_HTML albo multisite). Zmieniłby kod strony, więc nic nie zapisałem.', 409 );
			}
			$f['post_content'] = has_blocks( $html ) ? $html : "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
		}

		$slug = $req->get_param( 'slug' );
		if ( null !== $slug ) {
			$f['post_name'] = sanitize_title( (string) $slug );
		}

		$status = $req->get_param( 'status' );
		if ( null !== $status ) {
			if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
				return self::error( 'lejek_status', 'Status strony: draft (szkic) albo publish (opublikowana).' );
			}
			$f['post_status'] = $status;
		}

		$password = $req->get_param( 'password' );
		if ( null !== $password ) {
			$f['post_password'] = mb_substr( trim( (string) $password ), 0, 20 );
		}
		return $f;
	}

	/** Opcje Lejka przy stronie: pusta strona (bez motywu) i ukrycie przed Google. */
	private static function page_meta( $id, WP_REST_Request $req, $is_new ) {
		$set = array(
			'blank'   => array( '_lejek_blank', $is_new ? true : null ),
			'noindex' => array( '_lejek_noindex', null ),
		);
		foreach ( $set as $param => $conf ) {
			$value = $req->get_param( $param );
			$value = null === $value ? $conf[1] : rest_sanitize_boolean( $value );
			if ( null === $value ) {
				continue;
			}
			$ok = $value ? Lejek_DB::set_meta( $id, $conf[0], 1 ) : Lejek_DB::delete_meta( $id, $conf[0] );
			if ( $ok && 'publish' === get_post_status( $id ) ) {
				Lejek_DB::flush_pages( $id );
			}
			if ( ! $ok ) {
				self::$meta_warning = 'WordPress nie zapisał ustawienia „' . $param . '” mimo kilku prób (błąd bazy: ' . ( Lejek_DB::$meta_error ? Lejek_DB::$meta_error : 'brak opisu' ) . ').';
			}
		}
	}

	public static function pages_list( WP_REST_Request $req ) {
		$args = array(
			'post_type'   => 'page',
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'numberposts' => 100,
			'orderby'     => 'modified',
			'order'       => 'DESC',
		);
		$search = $req->get_param( 'search' );
		if ( $search ) {
			$args['s'] = sanitize_text_field( (string) $search );
		}
		$out = array();
		foreach ( get_posts( $args ) as $p ) {
			$out[] = self::page_out( $p );
		}
		self::log( 'Podgląd stron', count( $out ) . ' stron' );
		return self::respond( array( 'pages' => $out ) );
	}

	public static function page_get( WP_REST_Request $req ) {
		$post = self::page_or_error( $req['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		self::log( 'Podgląd strony', sprintf( '„%s” (#%d)', $post->post_title, $post->ID ) );
		return self::respond( self::page_out( $post, true ) );
	}

	public static function page_create( WP_REST_Request $req ) {
		$f = self::page_fields( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( empty( $f['post_title'] ) ) {
			return self::error( 'lejek_title', 'Podaj tytuł strony (title).' );
		}
		if ( ! isset( $f['post_content'] ) ) {
			return self::error( 'lejek_html', 'Podaj treść strony (html albo html_base64).' );
		}
		$f['post_status'] = isset( $f['post_status'] ) ? $f['post_status'] : 'draft';
		if ( 'publish' === $f['post_status'] && ! self::can( 'publish' ) ) {
			return self::perm_error( 'publish' );
		}
		$f['post_type']   = 'page';
		$f['post_author'] = self::$owner;

		$id = wp_insert_post( wp_slash( $f ), true );
		if ( is_wp_error( $id ) ) {
			return self::error( 'lejek_save', 'Nie udało się zapisać strony: ' . $id->get_error_message(), 500 );
		}
		self::page_meta( $id, $req, true );
		$post = get_post( $id );
		self::log( 'Utworzono stronę', sprintf( '„%s” (#%d, %s)', $post->post_title, $id, 'publish' === $post->post_status ? 'opublikowana' : 'szkic' ) );
		return self::respond( self::with_warning( self::page_out( $post ), $f['post_content'], $post ), 201 );
	}

	public static function page_update( WP_REST_Request $req ) {
		$post = self::page_or_error( $req['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$f = self::page_fields( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}

		// Strony zaplanowane i prywatne też są „na żywo” (pojawią się same albo widzi je zalogowany zespół).
		$live = in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) || ( isset( $f['post_status'] ) && 'publish' === $f['post_status'] );
		if ( $live && ! self::can( 'publish' ) ) {
			return self::perm_error( 'publish' );
		}
		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
		if ( $is_front && isset( $f['post_status'] ) && 'publish' !== $f['post_status'] ) {
			return self::error( 'lejek_front', 'To jest strona główna. Najpierw ustaw inną stronę główną, potem zmień jej status.', 409 );
		}
		if ( $is_front && ! empty( $f['post_password'] ) ) {
			return self::error( 'lejek_front', 'Strona główna nie może mieć hasła.', 409 );
		}

		// Każdy zapis strony przepuszcza całą jej treść przez oczyszczanie WordPressa. Bez prawa do skryptów nawet
		// zmiana samego tytułu wycięłaby z istniejącej strony znaczniki <script> i pokazała kod jako tekst.
		if ( $f && ! isset( $f['post_content'] ) && ! current_user_can( 'unfiltered_html' ) && self::has_code( $post->post_content ) ) {
			if ( ! self::can( 'scripts' ) ) {
				return self::error( 'lejek_perm', 'Ta strona ma własny kod (skrypty lub style). Zapis bez zgody „Skrypty i style w stronach” by go uszkodził, więc nic nie zmieniłem. Zgodę włączysz w Lejek → Ustawienia → Połączenie z Claude.', 403 );
			}
			return self::error( 'lejek_unfiltered', 'Ta strona ma własny kod, a WordPress na tej stronie nie pozwala zapisywać skryptów. Zapis by go uszkodził, więc nic nie zmieniłem.', 409 );
		}

		$before_content = $post->post_content;
		$changed        = array_keys( $f );
		if ( $f ) {
			$f['ID'] = $post->ID;
			$r       = wp_update_post( wp_slash( $f ), true );
			if ( is_wp_error( $r ) ) {
				return self::error( 'lejek_save', 'Nie udało się zapisać strony: ' . $r->get_error_message(), 500 );
			}
		}
		self::page_meta( $post->ID, $req, false );
		foreach ( array( 'blank', 'noindex' ) as $p ) {
			if ( null !== $req->get_param( $p ) ) {
				$changed[] = $p;
			}
		}

		$names = array(
			'post_title'    => 'tytuł',
			'post_content'  => 'treść',
			'post_name'     => 'adres',
			'post_status'   => 'status',
			'post_password' => 'hasło',
			'blank'         => 'pusta strona',
			'noindex'       => 'noindex',
		);
		$labels = array();
		foreach ( $changed as $c ) {
			$labels[] = isset( $names[ $c ] ) ? $names[ $c ] : $c;
		}
		$post = get_post( $post->ID );
		self::log( 'Zmieniono stronę', sprintf( '„%s” (#%d): %s', $post->post_title, $post->ID, $labels ? implode( ', ', $labels ) : 'bez zmian' ) );
		return self::respond( self::with_warning( self::page_out( $post ), isset( $f['post_content'] ) ? $f['post_content'] : $before_content, $post ) );
	}

	public static function front_page( WP_REST_Request $req ) {
		$param = $req->get_param( 'page_id' );
		if ( null === $param ) {
			return self::error( 'lejek_page_id', 'Podaj page_id strony, która ma być główną (0 = najnowsze wpisy).' );
		}
		$before = self::front_desc();
		$id     = absint( $param );

		if ( 0 === $id ) {
			update_option( 'show_on_front', 'posts' );
		} else {
			$post = self::page_or_error( $id );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			if ( 'publish' !== $post->post_status ) {
				return self::error( 'lejek_front', 'Strona główna musi być opublikowana. Najpierw ją opublikuj.', 409 );
			}
			if ( '' !== $post->post_password ) {
				return self::error( 'lejek_front', 'Strona główna nie może mieć hasła.', 409 );
			}
			if ( (int) get_option( 'page_for_posts' ) === $id ) {
				update_option( 'page_for_posts', 0 );
			}
			update_option( 'page_on_front', $id );
			update_option( 'show_on_front', 'page' );
		}

		$after = self::front_desc();
		self::log( 'Zmieniono stronę główną', sprintf( 'z „%s” (#%d) na „%s” (#%d)', $before['title'], $before['page_id'], $after['title'], $after['page_id'] ) );
		return self::respond(
			array(
				'front_page' => $after,
				'previous'   => $before,
			)
		);
	}

	/* ---------- Produkty ---------- */

	private static function product_out( $id ) {
		$mode = Lejek_Settings::mode();
		$map  = get_post_meta( $id, '_lejek_stripe', true );
		$cur  = Lejek_Products::currency( $id );
		return array(
			'id'            => (int) $id,
			'title'         => get_the_title( $id ),
			'status'        => get_post_status( $id ),
			'price'         => number_format( Lejek_Products::price( $id ) / 100, 2, '.', '' ),
			'price_label'   => Lejek_Products::price_label( $id ),
			'currency'      => $cur,
			'type'          => Lejek_Products::type( $id ),
			'interval'      => Lejek_Products::is_subscription( $id ) ? Lejek_Products::interval( $id ) : null,
			'interval_count' => Lejek_Products::is_subscription( $id ) ? Lejek_Products::interval_count( $id ) : null,
			'setup_fee'     => number_format( Lejek_Products::setup_fee( $id ) / 100, 2, '.', '' ),
			'trial_days'    => Lejek_Products::trial_days( $id ),
			'single_use'    => Lejek_Products::single_use( $id ),
			'slug'          => Lejek_Products::slug( $id ),
			'limit'         => Lejek_Products::limit( $id ),
			'reservations'  => Lejek_Products::reservations( $id ),
			'thankyou_page' => (int) get_post_meta( $id, '_lejek_thankyou', true ),
			'buy_url'       => Lejek_Products::buy_url( $id ),
			'availability'  => Lejek_Products::availability( $id ),
			'funnel'        => Lejek_Products::funnel( $id ),
			'stripe'        => array(
				'mode'   => $mode,
				'price'  => ( is_array( $map ) && ! empty( $map[ $mode ]['price'] ) ) ? $map[ $mode ]['price'] : '',
				'error'  => (string) get_post_meta( $id, '_lejek_sync_error', true ),
			),
		);
	}

	private static function product_or_error( $id ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || Lejek_Products::CPT !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return self::error( 'lejek_not_found', 'Nie ma takiego produktu.', 404 );
		}
		return $post;
	}

	/**
	 * Pola produktu z zapytania (tylko podane) w formacie Lejek_Products::apply_fields().
	 *
	 * @param int $current ID zmienianego produktu (0 przy nowym) – do sprawdzenia, czy to subskrypcja.
	 */
	private static function product_fields( WP_REST_Request $req, $current = 0 ) {
		$f = array();

		$type = $req->get_param( 'type' );
		if ( null !== $type ) {
			if ( ! in_array( $type, array( 'one_time', 'subscription' ), true ) ) {
				return self::error( 'lejek_type', 'Rodzaj płatności (type): one_time (jednorazowa) albo subscription (subskrypcja).' );
			}
			$f['type'] = $type;
		}
		$is_sub = null !== $type ? 'subscription' === $type : ( $current && Lejek_Products::is_subscription( $current ) );

		$interval = $req->get_param( 'interval' );
		if ( null !== $interval ) {
			if ( ! isset( Lejek_Products::INTERVALS[ $interval ] ) ) {
				return self::error( 'lejek_interval', 'Okres (interval): week, month albo year.' );
			}
			$f['interval'] = $interval;
		}
		$count = $req->get_param( 'interval_count' );
		if ( null !== $count ) {
			$unit = isset( $f['interval'] ) ? $f['interval'] : ( $current ? Lejek_Products::interval( $current ) : 'month' );
			$max  = Lejek_Products::INTERVALS[ $unit ];
			if ( ! is_numeric( $count ) || (int) $count < 1 || (int) $count > $max ) {
				return self::error( 'lejek_interval', sprintf( 'Liczba okresów (interval_count) dla %s: od 1 do %d (Stripe pozwala maks. na 3 lata).', $unit, $max ) );
			}
			$f['interval_count'] = (int) $count;
		}

		$setup = $req->get_param( 'setup_fee' );
		if ( null !== $setup ) {
			$cents = Lejek_Products::parse_price( $setup );
			if ( null === $cents || ( $cents > 0 && $cents < 50 ) ) {
				return self::error( 'lejek_setup', 'Opłata startowa (setup_fee): 0 albo co najmniej 0.50.' );
			}
			$f['setup_fee'] = $cents;
		}
		$trial = $req->get_param( 'trial_days' );
		if ( null !== $trial ) {
			if ( ! is_numeric( $trial ) || (int) $trial < 0 || (int) $trial > 730 ) {
				return self::error( 'lejek_trial', 'Start płatności cyklicznej (trial_days): od 0 do 730 dni.' );
			}
			$f['trial_days'] = (int) $trial;
		}
		if ( ! $is_sub && ( ! empty( $f['setup_fee'] ) || ! empty( $f['trial_days'] ) || isset( $f['interval'] ) || isset( $f['interval_count'] ) ) ) {
			return self::error( 'lejek_type', 'Okres, opłata startowa i opóźniony start są tylko dla subskrypcji (type: subscription).' );
		}

		$single = $req->get_param( 'single_use' );
		if ( null !== $single ) {
			$f['single_use'] = rest_sanitize_boolean( $single );
		}

		$price = $req->get_param( 'price' );
		if ( null !== $price ) {
			$cents = Lejek_Products::parse_price( $price );
			if ( null === $cents || $cents < 50 ) {
				return self::error( 'lejek_price', 'Cena (price) musi być liczbą, co najmniej 0.50, np. 47 albo 47.00.' );
			}
			$f['price'] = $cents;
		}

		$currency = $req->get_param( 'currency' );
		if ( null !== $currency ) {
			$currency = strtolower( (string) $currency );
			if ( ! in_array( $currency, Lejek_Products::CURRENCIES, true ) ) {
				return self::error( 'lejek_currency', 'Waluta (currency): ' . implode( ', ', Lejek_Products::CURRENCIES ) . '.' );
			}
			$f['currency'] = $currency;
		}

		$limit = $req->get_param( 'limit' );
		if ( null !== $limit ) {
			if ( ! is_numeric( $limit ) || (int) $limit < 0 ) {
				return self::error( 'lejek_limit', 'Limit (limit) to liczba miejsc na miesiąc, 0 = bez limitu.' );
			}
			$f['limit'] = (int) $limit;
		}

		$res = $req->get_param( 'reservations' );
		if ( null !== $res ) {
			$f['reservations'] = rest_sanitize_boolean( $res );
		}

		$thanks = $req->get_param( 'thankyou_page' );
		if ( null !== $thanks ) {
			$thanks = absint( $thanks );
			if ( $thanks && 'page' !== get_post_type( $thanks ) ) {
				return self::error( 'lejek_thankyou', 'Strona podziękowania (thankyou_page) musi być ID strony albo 0.' );
			}
			$f['thankyou'] = $thanks;
		}

		$slug = $req->get_param( 'slug' );
		if ( null !== $slug ) {
			$f['slug'] = (string) $slug;
		}
		return $f;
	}

	private static function product_status( WP_REST_Request $req, $default ) {
		$status = $req->get_param( 'status' );
		if ( null === $status ) {
			return $default;
		}
		return in_array( $status, array( 'draft', 'publish' ), true ) ? $status : self::error( 'lejek_status', 'Status produktu: draft (ukryty) albo publish (link do kasy działa).' );
	}

	public static function products_list() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'   => Lejek_Products::CPT,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => 100,
			)
		) as $p ) {
			$out[] = self::product_out( $p->ID );
		}
		self::log( 'Podgląd produktów', count( $out ) . ' produktów' );
		return self::respond( array( 'products' => $out ) );
	}

	public static function product_create( WP_REST_Request $req ) {
		$title = sanitize_text_field( (string) $req->get_param( 'title' ) );
		if ( '' === $title ) {
			return self::error( 'lejek_title', 'Podaj nazwę produktu (title).' );
		}
		$f = self::product_fields( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( ! isset( $f['price'] ) ) {
			return self::error( 'lejek_price', 'Podaj cenę (price), np. 47 albo 47.00.' );
		}
		$status = self::product_status( $req, 'draft' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => Lejek_Products::CPT,
					'post_title'  => $title,
					'post_status' => $status,
					'post_author' => self::$owner,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return self::error( 'lejek_save', 'Nie udało się zapisać produktu: ' . $id->get_error_message(), 500 );
		}
		Lejek_Products::apply_fields( $id, $f );
		Lejek_Products::sync_stripe( $id );

		$out = self::product_out( $id );
		self::log( 'Utworzono produkt', sprintf( '„%s” (#%d): %s, %s', $title, $id, $out['price_label'], 'publish' === $status ? 'link do kasy aktywny' : 'ukryty' ) );
		return self::respond( $out, 201 );
	}

	public static function product_update( WP_REST_Request $req ) {
		$post = self::product_or_error( $req['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$f = self::product_fields( $req, $post->ID );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$status = self::product_status( $req, $post->post_status );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$changes = array();
		$title   = $req->get_param( 'title' );
		$update  = array( 'ID' => $post->ID );
		if ( null !== $title && '' !== sanitize_text_field( (string) $title ) ) {
			$update['post_title'] = sanitize_text_field( (string) $title );
			$changes[]            = 'nazwa';
		}
		if ( $status !== $post->post_status ) {
			$update['post_status'] = $status;
			$changes[]             = 'status';
		}
		if ( count( $update ) > 1 ) {
			$r = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $r ) ) {
				return self::error( 'lejek_save', 'Nie udało się zapisać produktu: ' . $r->get_error_message(), 500 );
			}
		}

		$before = Lejek_Products::price_label( $post->ID );
		Lejek_Products::apply_fields( $post->ID, $f );
		Lejek_Products::sync_stripe( $post->ID );

		$out = self::product_out( $post->ID );
		if ( $before !== $out['price_label'] ) {
			$changes[] = 'cena ' . $before . ' → ' . $out['price_label'];
		}
		foreach ( array( 'limit' => 'limit', 'reservations' => 'rezerwacje', 'thankyou' => 'strona podziękowania', 'slug' => 'adres', 'single_use' => 'link jednorazowy' ) as $k => $label ) {
			if ( isset( $f[ $k ] ) ) {
				$changes[] = $label;
			}
		}
		self::log( 'Zmieniono produkt', sprintf( '„%s” (#%d): %s', $out['title'], $post->ID, $changes ? implode( ', ', $changes ) : 'bez zmian' ) );
		return self::respond( $out );
	}

	/* ---------- Przekierowania ---------- */

	public static function redirects_list() {
		return self::respond( array( 'redirects' => Lejek_Redirects::rows() ) );
	}

	/** Dodanie lub zmiana: from + to. Usunięcie: from + remove=true. */
	public static function redirect_set( WP_REST_Request $req ) {
		$from = (string) $req->get_param( 'from' );
		if ( rest_sanitize_boolean( $req->get_param( 'remove' ) ) ) {
			if ( ! Lejek_Redirects::remove( $from ) ) {
				return self::error( 'lejek_not_found', 'Nie ma przekierowania z tego adresu.', 404 );
			}
			self::log( 'Usunięto przekierowanie', Lejek_Redirects::normalize_from( $from ) );
			return self::respond( array( 'redirects' => Lejek_Redirects::rows() ) );
		}
		$r = Lejek_Redirects::set( $from, (string) $req->get_param( 'to' ), 'Claude' );
		if ( is_wp_error( $r ) ) {
			return self::error( 'lejek_redirect', $r->get_error_message() );
		}
		self::log( 'Dodano przekierowanie', $r['from'] . ' → ' . $r['to'] );
		return self::respond(
			array(
				'saved'     => $r,
				'redirects' => Lejek_Redirects::rows(),
			)
		);
	}

	/* ---------- Statystyki i zamówienia ---------- */

	public static function stats( WP_REST_Request $req ) {
		$days = absint( $req->get_param( 'days' ) );
		$days = $days ? min( 365, $days ) : 30;
		self::log( 'Podgląd statystyk', $days . ' dni' );
		return self::respond( Lejek_Admin::stats_data( $days ) );
	}

	public static function orders( WP_REST_Request $req ) {
		global $wpdb;
		$t      = Lejek_DB::orders();
		$limit  = absint( $req->get_param( 'limit' ) );
		$limit  = $limit ? min( 100, $limit ) : 20;
		$status = (string) $req->get_param( 'status' );
		$mode   = Lejek_Settings::mode();

		$known  = Lejek_Orders::statuses();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( isset( $known[ $status ] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE mode = %s AND status = %s ORDER BY id DESC LIMIT %d", $mode, $status, $limit ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE mode = %s ORDER BY id DESC LIMIT %d", $mode, $limit ) );
		}
		// phpcs:enable

		$out = array();
		foreach ( $rows as $o ) {
			$out[] = array(
				'id'         => (int) $o->id,
				'created'    => get_date_from_gmt( $o->created_at, 'Y-m-d H:i' ),
				'status'     => $o->status,
				'product'    => $o->product_name,
				'amount'     => Lejek_Products::money( (int) $o->amount, $o->currency ),
				'slot_month' => $o->slot_month,
				'name'       => $o->name,
				'email'      => $o->email,
				'phone'      => $o->phone,
				'country'    => $o->country,
				'source'     => $o->utm_source,
				'note'       => $o->note,
			);
		}
		self::log( 'Podgląd zamówień', count( $out ) . ' zamówień' );
		return self::respond(
			array(
				'mode'   => $mode,
				'orders' => $out,
			)
		);
	}

	public static function log_list() {
		return self::respond( array( 'log' => self::log_entries( 50 ) ) );
	}

	/* ---------- Panel: klucz, uprawnienia, dziennik ---------- */

	/* ---------- Ankiety ---------- */

	private static function form_out( $post, $full = false ) {
		$hooks = Lejek_Forms::hooks( $post->ID );
		$out   = array(
			'id'        => (int) $post->ID,
			'title'     => $post->post_title,
			'slug'      => $post->post_name,
			'status'    => $post->post_status,
			'link'      => Lejek_Forms::public_url( $post ),
			'shortcode' => '[lejek_form id="' . ( $post->post_name ? $post->post_name : $post->ID ) . '"]',
			'edit_link' => admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' ),
			'hooks'     => array(
				'submit'  => array_map( array( 'Lejek_Forms', 'mask_url' ), $hooks['submit'] ),
				'booking' => array_map( array( 'Lejek_Forms', 'mask_url' ), $hooks['booking'] ),
			),
			'stats_30d' => Lejek_Leads::form_stats( $post->ID, 30 ),
		);
		if ( $full ) {
			$out['definition'] = Lejek_Forms::def( $post->ID );
		}
		return $out;
	}

	private static function form_or_error( $id ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || Lejek_Forms::CPT !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			return self::error( 'lejek_not_found', 'Nie ma takiej ankiety.', 404 );
		}
		return $post;
	}

	/** @return array|null|WP_Error Sprawdzona definicja, null gdy jej nie podano. */
	private static function definition_param( WP_REST_Request $req ) {
		$d = $req->get_param( 'definition' );
		if ( null === $d ) {
			return null;
		}
		if ( is_string( $d ) ) {
			$d = json_decode( $d, true );
		}
		$def = Lejek_Forms::sanitize_def( $d );
		return is_wp_error( $def ) ? self::error( 'lejek_def', $def->get_error_message() ) : $def;
	}

	public static function forms_list() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'   => Lejek_Forms::CPT,
				'post_status' => array( 'publish', 'draft', 'private', 'pending' ),
				'numberposts' => 100,
			)
		) as $p ) {
			$out[] = self::form_out( $p );
		}
		self::log( 'Podgląd ankiet', count( $out ) . ' ankiet' );
		return self::respond( array( 'forms' => $out ) );
	}

	public static function form_get( WP_REST_Request $req ) {
		$post = self::form_or_error( $req['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		self::log( 'Podgląd ankiety', sprintf( '„%s” (#%d)', $post->post_title, $post->ID ) );
		return self::respond( self::form_out( $post, true ) );
	}

	private static function form_status( WP_REST_Request $req ) {
		$status = $req->get_param( 'status' );
		if ( null === $status ) {
			return null;
		}
		if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
			return self::error( 'lejek_status', 'Status ankiety: draft (szkic) albo publish (opublikowana).' );
		}
		if ( 'publish' === $status && ! self::can( 'publish' ) ) {
			return self::perm_error( 'publish' );
		}
		return $status;
	}

	public static function form_create( WP_REST_Request $req ) {
		$title = sanitize_text_field( (string) $req->get_param( 'title' ) );
		if ( '' === $title ) {
			return self::error( 'lejek_title', 'Podaj nazwę ankiety (title).' );
		}
		$def = self::definition_param( $req );
		if ( is_wp_error( $def ) ) {
			return $def;
		}
		if ( null === $def ) {
			return self::error( 'lejek_def', 'Podaj definicję ankiety (definition).' );
		}
		$status = self::form_status( $req );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		$slug = $req->get_param( 'slug' );
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => Lejek_Forms::CPT,
					'post_title'  => $title,
					'post_name'   => sanitize_title( null !== $slug ? (string) $slug : $title ),
					'post_status' => $status ? $status : 'draft',
					'post_author' => self::$owner,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return self::error( 'lejek_save', 'Nie udało się zapisać ankiety: ' . $id->get_error_message(), 500 );
		}
		if ( ! Lejek_Forms::save_def( $id, $def ) ) {
			return self::error( 'lejek_save', 'Ankieta jest założona (#' . (int) $id . '), ale baza nie zapisała jej pytań: ' . ( Lejek_DB::$meta_error ? Lejek_DB::$meta_error : 'brak opisu błędu' ) . '. Spróbuj zapisać definicję ponownie.', 500 );
		}
		$post = get_post( $id );
		self::log( 'Utworzono ankietę', sprintf( '„%s” (#%d, %s, %d pytań)', $post->post_title, $id, 'publish' === $post->post_status ? 'opublikowana' : 'szkic', count( $def['questions'] ) ) );
		return self::respond( self::form_out( $post, true ), 201 );
	}

	public static function form_update( WP_REST_Request $req ) {
		$post = self::form_or_error( $req['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$status = self::form_status( $req );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		// Zmiana opublikowanej ankiety jest zmianą na żywo.
		if ( 'publish' === $post->post_status && ! self::can( 'publish' ) ) {
			return self::perm_error( 'publish' );
		}
		$def = self::definition_param( $req );
		if ( is_wp_error( $def ) ) {
			return $def;
		}
		$f       = array( 'ID' => $post->ID );
		$changed = array();
		if ( null !== $req->get_param( 'title' ) ) {
			$f['post_title'] = sanitize_text_field( (string) $req->get_param( 'title' ) );
			$changed[]       = 'nazwa';
		}
		if ( null !== $req->get_param( 'slug' ) ) {
			$f['post_name'] = sanitize_title( (string) $req->get_param( 'slug' ) );
			$changed[]      = 'adres';
		}
		if ( $status ) {
			$f['post_status'] = $status;
			$changed[]        = 'status';
		}
		if ( count( $f ) > 1 ) {
			$r = wp_update_post( wp_slash( $f ), true );
			if ( is_wp_error( $r ) ) {
				return self::error( 'lejek_save', 'Nie udało się zapisać ankiety: ' . $r->get_error_message(), 500 );
			}
		}
		if ( $def ) {
			if ( ! Lejek_Forms::save_def( $post->ID, $def ) ) {
				return self::error( 'lejek_save', 'Baza nie zapisała pytań ankiety: ' . ( Lejek_DB::$meta_error ? Lejek_DB::$meta_error : 'brak opisu błędu' ) . '. Spróbuj ponownie.', 500 );
			}
			$changed[] = 'pytania i ustawienia';
		}
		$post = get_post( $post->ID );
		self::log( 'Zmieniono ankietę', sprintf( '„%s” (#%d): %s', $post->post_title, $post->ID, $changed ? implode( ', ', $changed ) : 'bez zmian' ) );
		return self::respond( self::form_out( $post, true ) );
	}

	public static function form_hooks( WP_REST_Request $req ) {
		$post = self::form_or_error( $req['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$hooks = array();
		foreach ( array( 'submit', 'booking' ) as $k ) {
			if ( null !== $req->get_param( $k ) ) {
				$hooks[ $k ] = $req->get_param( $k );
			}
		}
		if ( ! $hooks ) {
			return self::error( 'lejek_hooks', 'Podaj adresy: submit (po wysłaniu ankiety) i/lub booking (po umówieniu spotkania).' );
		}
		$r = Lejek_Forms::set_hooks( $post->ID, $hooks, 'Claude' );
		if ( is_wp_error( $r ) ) {
			return self::error( 'lejek_hooks', $r->get_error_message() );
		}
		return self::respond( self::form_out( $post ) );
	}

	/* ---------- Leady i kalendarz ---------- */

	public static function leads( WP_REST_Request $req ) {
		global $wpdb;
		$days   = max( 1, min( 365, absint( $req->get_param( 'days' ) ? $req->get_param( 'days' ) : 30 ) ) );
		$form   = absint( $req->get_param( 'form' ) );
		$status = $req->get_param( 'status' );
		$where  = $wpdb->prepare( 'spam = 0 AND created_at >= %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		if ( $form ) {
			$where .= $wpdb->prepare( ' AND form_id = %d', $form );
		}
		if ( in_array( $status, array( 'complete', 'partial', 'started' ), true ) ) {
			$where .= $wpdb->prepare( ' AND status = %s', $status );
		} else {
			$where .= " AND status <> 'started'";
		}
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Lejek_DB::leads() . " WHERE {$where} ORDER BY id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $l ) {
			$out[] = array(
				'id'           => (int) $l->id,
				'form'         => get_the_title( $l->form_id ),
				'status'       => $l->status,
				'created'      => mysql_to_rfc3339( $l->created_at ),
				'submitted'    => $l->submitted_at ? mysql_to_rfc3339( $l->submitted_at ) : null,
				'first_name'   => $l->first_name,
				'last_name'    => $l->last_name,
				'email'        => $l->email,
				'phone'        => $l->phone,
				'qualified'    => (bool) $l->qualified,
				'answers'      => Lejek_Leads::answers( $l ),
				'last_step'    => (int) $l->last_step,
				'booking'      => Lejek_Calendar::describe( $l ),
				'asap'         => $l->asap_at ? mysql_to_rfc3339( $l->asap_at ) : null,
				'asap_done'    => ! empty( $l->asap_done_at ),
				'outcome'      => isset( $l->outcome ) ? (string) $l->outcome : '',
				'call_tries'   => isset( $l->call_tries ) ? (int) $l->call_tries : 0,
				'source'       => $l->utm_source,
				'campaign'     => $l->utm_campaign,
				'make'         => $l->hook_status,
			);
		}
		self::log( 'Podgląd leadów', count( $out ) . ' leadów z ' . $days . ' dni' );
		return self::respond( array( 'leads' => $out ) );
	}

	public static function calendar() {
		$s      = Lejek_Calendar::settings();
		$up     = Lejek_Calendar::upcoming( 14 );
		$people = self::can( 'orders' );
		$booked = array();
		foreach ( $up['booked'] as $l ) {
			$b        = Lejek_Calendar::describe( $l );
			$booked[] = array(
				'when_et' => $b['label_et'],
				'when_pl' => $b['label_pl'],
				'start'   => $b['start_utc'],
				'manual'  => 'manual' === $l->status,
				'zoom'    => ! empty( $l->zoom_url ),
			) + ( $people ? array(
				'name'  => Lejek_Leads::full_name( $l ),
				'phone' => $l->phone,
			) : array() );
		}
		self::log( 'Podgląd kalendarza', count( $booked ) . ' rozmów' );
		return self::respond(
			array(
				'settings'   => array(
					'timezone' => $s['timezone'],
					'days'     => $s['days'],
					'first'    => $s['first'],
					'last'     => $s['last'],
					'step'     => (int) $s['step'],
					'duration' => (int) $s['duration'],
					'capacity' => (int) $s['capacity'],
					'notice'   => $s['notice'],
					'window'   => (int) $s['window'],
					'window_days' => (int) $s['window_days'],
					'asap'     => (bool) $s['asap'],
				),
				'open_slots' => count( Lejek_Calendar::open_slots() ),
				'booked'     => $booked,
				'asap_3d'    => count( $up['asap'] ),
			)
		);
	}

	/* ---------- Kalendarz Michała: Zoom (Make) i bot Telegram ---------- */

	public static function team_status() {
		$c = Lejek_Team::cfg();
		return self::respond(
			array(
				'zoom'       => array(
					'ready' => Lejek_Team::zoom_ready(),
					'hook'  => $c['zoom_hook'] ? Lejek_Forms::mask_url( $c['zoom_hook'] ) : '',
				),
				'hooks'      => array_map( array( 'Lejek_Forms', 'mask_url' ), $c['hooks'] ),
				'klara'      => array(
					'ready' => '' !== $c['inbound_key'],
					'url'   => rest_url( 'lejek/v1/inbound/klara' ),
				),
				'telegram'   => Lejek_Telegram::status( true ),
				'panel_link' => '' !== Lejek_Calendar::team_link(),
			)
		);
	}

	/** Zoom przez scenariusz Make (adres + klucz) i adresy Make dla zmian w kalendarzu (np. CRM). */
	public static function team_set( WP_REST_Request $req ) {
		$in = array();
		foreach ( array( 'zoom_hook', 'zoom_key', 'inbound_key', 'hooks' ) as $k ) {
			if ( null !== $req->get_param( $k ) ) {
				$in[ $k ] = $req->get_param( $k );
			}
		}
		if ( ! $in ) {
			return self::error( 'lejek_team', 'Podaj zoom_hook i zoom_key (scenariusz Make dla Zoom) albo hooks (zmiany w kalendarzu).' );
		}
		$r = Lejek_Team::set_cfg( $in, 'Claude' );
		if ( is_wp_error( $r ) ) {
			return self::error( 'lejek_team', $r->get_error_message() );
		}
		return self::team_status();
	}

	/** Próba Zoom: tworzy spotkanie testowe na jutro i od razu je usuwa (bez leadów i bez wiadomości). */
	public static function team_zoom_test() {
		$r = Lejek_Team::zoom_call(
			array(
				'action'     => 'create',
				'topic'      => 'Test Lejka – do usunięcia',
				'start_time' => gmdate( 'Y-m-d\TH:i:s\Z', time() + DAY_IN_SECONDS ),
				'duration'   => 15,
				'agenda'     => 'Test połączenia – spotkanie usuwa się samo.',
			)
		);
		if ( is_wp_error( $r ) ) {
			return self::error( 'lejek_zoom', $r->get_error_message() );
		}
		$id  = isset( $r['id'] ) ? (string) $r['id'] : '';
		$del = $id ? Lejek_Team::zoom_call(
			array(
				'action'     => 'delete',
				'meeting_id' => $id,
			)
		) : new WP_Error( 'lejek_zoom', 'brak numeru spotkania' );
		self::log( 'Test Zoom', is_wp_error( $del ) ? 'utworzono, nie usunięto' : 'utworzono i usunięto' );
		return self::respond(
			array(
				'created'  => true,
				'join_url' => ! empty( $r['join_url'] ) && 0 === strpos( (string) $r['join_url'], 'https://' ),
				'deleted'  => ! is_wp_error( $del ),
				'error'    => is_wp_error( $del ) ? $del->get_error_message() : '',
			)
		);
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-settings#lejek-claude' ) );
		exit;
	}

	public static function handle_token() {
		self::guard( 'lejek_agent_token' );
		$had   = '' !== self::settings()['hash'];
		$token = self::create_token( get_current_user_id() );
		self::stash_token( get_current_user_id(), $token );
		self::log( $had ? 'Nowy klucz (stary przestał działać)' : 'Utworzono klucz', '', wp_get_current_user()->user_login );
		self::back();
	}

	/**
	 * Nowy klucz czeka na pokazanie administratorowi (po przekierowaniu) zaszyfrowany i najwyżej 10 minut,
	 * żeby nie leżał w bazie czytelnym tekstem.
	 */
	public static function stash_token( $user_id, $token ) {
		$enc = Lejek_Crypto::encrypt( $token );
		set_transient( 'lejek_agent_new_' . (int) $user_id, '' !== $enc ? $enc : $token, 10 * MINUTE_IN_SECONDS );
	}

	public static function take_token( $user_id ) {
		$key    = 'lejek_agent_new_' . (int) $user_id;
		$stored = get_transient( $key );
		if ( ! $stored ) {
			return '';
		}
		delete_transient( $key );
		return 0 === strpos( $stored, 'lejek_' ) ? $stored : Lejek_Crypto::decrypt( $stored );
	}

	public static function handle_revoke() {
		self::guard( 'lejek_agent_revoke' );
		self::revoke();
		self::log( 'Odłączono Claude', 'klucz przestał działać', wp_get_current_user()->user_login );
		Lejek_Admin::flash( 'Odłączono Claude. Klucz przestał działać.', 'success' );
		self::back();
	}

	public static function handle_perms() {
		self::guard( 'lejek_agent_perms' );
		$in = isset( $_POST['perms'] ) && is_array( $_POST['perms'] ) ? wp_unslash( $_POST['perms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$a  = self::settings();
		$on = array();
		foreach ( self::perms_labels() as $key => $label ) {
			$a['perms'][ $key ] = ! empty( $in[ $key ] );
			if ( $a['perms'][ $key ] ) {
				$on[] = $key;
			}
		}
		$ttl      = isset( $_POST['ttl'] ) ? absint( $_POST['ttl'] ) : 90;
		$a['ttl'] = array_key_exists( $ttl, self::ttl_options() ) ? $ttl : 90;
		update_option( self::OPTION, $a, false );
		self::log( 'Zmieniono uprawnienia', ( $on ? implode( ', ', $on ) : 'wszystko wyłączone' ) . '; klucz wygasa po: ' . self::ttl_options()[ $a['ttl'] ], wp_get_current_user()->user_login );
		Lejek_Admin::flash( 'Zapisano uprawnienia Claude.', 'success' );
		self::back();
	}

	private static function when( $ts ) {
		return $ts ? wp_date( 'j M Y, H:i', (int) $ts ) : '—';
	}

	public static function render_card() {
		$a     = self::settings();
		$fresh = self::take_token( get_current_user_id() );
		$owner = $a['user'] ? get_userdata( (int) $a['user'] ) : null;
		$post  = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<div class="lejek-card" id="lejek-claude">
			<h2>Połączenie z Claude</h2>
			<p>Claude może z czatu tworzyć strony i ankiety, ustawiać stronę główną, dodawać produkty z cenami i pokazywać statystyki. Działa na osobnym kluczu, bez Twojego hasła. Odłączysz go w każdej chwili.</p>

			<?php if ( $fresh ) : ?>
				<div class="lejek-token">
					<p><strong>Nowy klucz dla Claude.</strong> Skopiuj go teraz, pokazujemy go tylko raz:</p>
					<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $fresh ); ?>" onclick="this.select()"></p>
					<p>Wklej go w bezpiecznym formularzu, który Claude pokaże Ci w czacie. Nie wysyłaj go w wiadomości.</p>
				</div>
			<?php endif; ?>

			<?php if ( $a['hash'] ) : ?>
				<p><span class="lejek-ok">✓ Klucz aktywny</span>, kończy się na „<?php echo esc_html( $a['hint'] ); ?>”.
					<span class="lejek-muted">Utworzony <?php echo esc_html( self::when( $a['created'] ) ); ?><?php echo $owner ? ' przez ' . esc_html( $owner->user_login ) : ''; ?> · ostatnio użyty: <?php echo esc_html( $a['used'] ? self::when( $a['used'] ) : 'jeszcze nie' ); ?> · <?php echo self::expires( $a ) ? ( time() > self::expires( $a ) ? '<span class="lejek-err">wygasł ' . esc_html( self::when( self::expires( $a ) ) ) . '</span>' : 'wygasa ' . esc_html( self::when( self::expires( $a ) ) ) ) : 'nie wygasa'; ?></span></p>
			<?php else : ?>
				<p class="lejek-muted">Claude nie jest połączony.</p>
			<?php endif; ?>

			<div class="lejek-actions">
				<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
					<input type="hidden" name="action" value="lejek_agent_token">
					<?php wp_nonce_field( 'lejek_agent_token' ); ?>
					<?php if ( $a['hash'] ) : ?>
						<button type="submit" class="button" onclick="return confirm('Utworzyć nowy klucz? Obecny przestanie działać.');">Utwórz nowy klucz</button>
					<?php else : ?>
						<button type="submit" class="button button-primary">Utwórz klucz dla Claude</button>
					<?php endif; ?>
				</form>
				<?php if ( $a['hash'] ) : ?>
					<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
						<input type="hidden" name="action" value="lejek_agent_revoke">
						<?php wp_nonce_field( 'lejek_agent_revoke' ); ?>
						<button type="submit" class="button button-link-delete" onclick="return confirm('Odłączyć Claude? Klucz od razu przestanie działać.');">Odłącz Claude</button>
					</form>
				<?php endif; ?>
			</div>

			<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
				<input type="hidden" name="action" value="lejek_agent_perms">
				<?php wp_nonce_field( 'lejek_agent_perms' ); ?>
				<h3>Na co pozwalasz</h3>
				<fieldset>
					<?php foreach ( self::perms_labels() as $k => $label ) : ?>
						<label class="lejek-perm"><input type="checkbox" name="perms[<?php echo esc_attr( $k ); ?>]" value="1" <?php checked( ! empty( $a['perms'][ $k ] ) ); ?>> <?php echo esc_html( $label[0] ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><strong>Skrypty i style</strong> są potrzebne do stron z własnym kodem (strona sprzedażowa, podgląd dla klienta). Włączaj je tylko na czas wgrywania takiej strony: skrypt na stronie działa też w Twojej przeglądarce, gdy otworzysz ją zalogowany, więc ktoś z wykradzionym kluczem i tą zgodą mógłby przez nią przejąć panel. Bez tej zgody Claude wgra tylko zwykły HTML.</p>
				<p class="description"><strong>Gdzie trafiają leady</strong> pozwala Claude ustawić adresy webhooków Make przy ankietach (tylko adresy hook.…make.com). Każda zmiana wysyła Ci e-mail. Po ustawieniu możesz tę zgodę wyłączyć.</p>
				<p class="description">Claude nigdy nie może: usuwać stron ani produktów, zmieniać kluczy Stripe i ustawień wtyczki, robić zwrotów, anulować subskrypcji, instalować wtyczek ani zarządzać użytkownikami. Przed każdą zmianą na żywo pyta Cię w czacie.</p>
				<p><label>Klucz wygasa po
					<select name="ttl">
						<?php foreach ( self::ttl_options() as $days => $label ) : ?>
							<option value="<?php echo (int) $days; ?>" <?php selected( (int) $a['ttl'], $days ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></label>
					<span class="description">liczone od utworzenia klucza. Po wygaśnięciu utworzysz nowy jednym przyciskiem.</span></p>
				<?php submit_button( 'Zapisz uprawnienia', 'secondary', 'submit', false ); ?>
			</form>

			<h3>Dziennik zmian</h3>
			<p class="description">Działania Claude, zmiany ustawień wtyczki i kluczy.</p>
			<?php $log = self::log_entries( 30 ); ?>
			<?php if ( ! $log ) : ?>
				<p class="lejek-muted">Brak wpisów.</p>
			<?php else : ?>
				<table class="widefat striped lejek-log">
					<thead><tr><th>Kiedy</th><th>Kto</th><th>Co</th><th>Szczegóły</th></tr></thead>
					<tbody>
					<?php foreach ( $log as $e ) : ?>
						<tr>
							<td><?php echo esc_html( self::when( $e['t'] ) ); ?></td>
							<td><?php echo esc_html( $e['w'] ); ?></td>
							<td><?php echo esc_html( $e['a'] ); ?></td>
							<td><?php echo esc_html( $e['d'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
