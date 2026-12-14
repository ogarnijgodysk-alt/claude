<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kalendarz Michała w przeglądarce pod stałym adresem /kalendarzmichal/ (logowanie hasłem), wygląd jak Kalendarz
 * Google: tydzień / dzień z siatką godzin, lista na telefon, mały kalendarz miesiąca, nadchodzące spotkania,
 * okienka do dodawania, przekładania i odwoływania spotkań, blokowanie czasu, link Zoom i kalendarz w telefonie.
 */
class Lejek_Team_Panel {

	const SLUG   = 'kalendarzmichal';
	const COOKIE = 'lejek_cal';
	const HOUR   = 48;

	const MONTHS   = array( 1 => 'styczeń', 'luty', 'marzec', 'kwiecień', 'maj', 'czerwiec', 'lipiec', 'sierpień', 'wrzesień', 'październik', 'listopad', 'grudzień' );
	const MONTHS_G = array( 1 => 'stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia' );
	const MON_S    = array( 1 => 'sty', 'lut', 'mar', 'kwi', 'maj', 'cze', 'lip', 'sie', 'wrz', 'paź', 'lis', 'gru' );
	const DAY_UP   = array( 1 => 'PON', 'WT', 'ŚR', 'CZW', 'PT', 'SOB', 'ND' );
	const DAY_FULL = array( 1 => 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota', 'niedziela' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_serve' ), 5 );
		add_action( 'admin_post_lejek_cal_pass', array( __CLASS__, 'handle_pass' ) );
	}

	public static function fixed_url( array $args = array() ) {
		return add_query_arg( $args, home_url( '/' . self::SLUG . '/' ) );
	}

	private static function is_ours() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$rel  = trim( (string) substr( $path, strlen( rtrim( $home, '/' ) ) ), '/' );
		return self::SLUG === strtolower( $rel );
	}

	/* ---------- Dostęp: hasło i sesja w ciasteczku (bez kont WordPressa) ---------- */

	private static function key() {
		$t = Lejek_Calendar::team_opt();
		return hash_hmac( 'sha256', 'lejek-cal|' . ( isset( $t['pass'] ) ? $t['pass'] : '' ) . '|' . ( isset( $t['ver'] ) ? (int) $t['ver'] : 1 ), wp_salt( 'auth' ) );
	}

	public static function has_password() {
		$t = Lejek_Calendar::team_opt();
		return ! empty( $t['pass'] );
	}

	private static function cookie() {
		return isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? (string) $_COOKIE[ self::COOKIE ] : '';
	}

	public static function session_ok() {
		if ( ! preg_match( '/^(\d{10})\.([a-f0-9]{64})$/', self::cookie(), $m ) || (int) $m[1] < time() ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', $m[1], self::key() ), $m[2] );
	}

	/** Logowanie na 60 dni (po zmianie hasła albo „wyloguj wszystkie urządzenia” sesje przestają działać). */
	public static function start_session() {
		$exp = time() + 60 * DAY_IN_SECONDS;
		$val = $exp . '.' . hash_hmac( 'sha256', (string) $exp, self::key() );
		setcookie(
			self::COOKIE,
			$val,
			array(
				'expires'  => $exp,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::COOKIE ] = $val;
	}

	private static function end_session() {
		setcookie(
			self::COOKIE,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	private static function csrf() {
		return substr( hash_hmac( 'sha256', 'csrf|' . self::cookie(), self::key() ), 0, 24 );
	}

	/** Adres subskrypcji kalendarza w telefonie (zmienia się po zmianie hasła). */
	public static function ics_url() {
		return self::fixed_url( array( 'ics' => substr( hash_hmac( 'sha256', 'ics|' . self::key(), wp_salt( 'auth' ) ), 0, 32 ) ) );
	}

	public static function maybe_serve() {
		if ( ! self::is_ours() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		// phpcs:disable WordPress.Security.NonceVerification -- logowanie hasłem i własny token CSRF poniżej.
		if ( isset( $_GET['ics'] ) ) {
			$want = substr( hash_hmac( 'sha256', 'ics|' . self::key(), wp_salt( 'auth' ) ), 0, 32 );
			if ( is_string( $_GET['ics'] ) && hash_equals( $want, (string) $_GET['ics'] ) ) {
				Lejek_Team::ics_feed();
			}
			status_header( 403 );
			exit( 'Ten adres kalendarza jest nieaktualny.' );
		}
		if ( isset( $_GET['wyloguj'] ) ) {
			self::end_session();
			wp_safe_redirect( self::fixed_url() );
			exit;
		}
		$is_post = 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $is_post && isset( $_POST['pw'] ) ) {
			self::login();
			exit;
		}
		if ( ! self::session_ok() ) {
			self::render_login( '' );
			exit;
		}
		if ( $is_post ) {
			if ( ! hash_equals( self::csrf(), isset( $_POST['csrf'] ) ? (string) wp_unslash( $_POST['csrf'] ) : '' ) ) {
				wp_safe_redirect( self::fixed_url() );
				exit;
			}
			if ( Lejek_Security::over_limit( 'team_act', 300, HOUR_IN_SECONDS ) ) {
				wp_die( 'Za dużo zmian w krótkim czasie. Spróbuj za kilka minut.', '', array( 'response' => 429 ) );
			}
			if ( ! self::action() ) {
				Lejek_Calendar::team_action();
			}
			wp_safe_redirect( self::view_url( self::view_from( $_POST ) ) );
			exit;
		}
		// phpcs:enable
		self::render();
		exit;
	}

	private static function login() {
		// Liczymy tylko błędne hasła: 10 na godzinę z jednego adresu, potem przerwa.
		if ( Lejek_Security::blocked( 'cal_login', 10, HOUR_IN_SECONDS ) ) {
			self::render_login( 'Za dużo błędnych prób. Spróbuj za godzinę.' );
			return;
		}
		$t  = Lejek_Calendar::team_opt();
		$pw = isset( $_POST['pw'] ) ? (string) wp_unslash( $_POST['pw'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- hasło porównujemy z hashem.
		if ( empty( $t['pass'] ) || '' === $pw || ! wp_check_password( $pw, $t['pass'] ) ) {
			Lejek_Security::over_limit( 'cal_login', 10, HOUR_IN_SECONDS );
			self::render_login( 'Nieprawidłowe hasło.' );
			return;
		}
		self::start_session();
		Lejek_Agent::log( 'Logowanie do kalendarza', '', 'kalendarz' );
		wp_safe_redirect( self::fixed_url() );
	}

	/** Lejek → Kalendarz: hasło do kalendarza i wylogowanie wszystkich urządzeń. */
	public static function handle_pass() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lejek_cal_pass' );
		$t = Lejek_Calendar::team_opt();
		if ( ! empty( $_POST['logout_all'] ) ) {
			$t['ver'] = ( isset( $t['ver'] ) ? (int) $t['ver'] : 1 ) + 1;
			Lejek_DB::opt_set( Lejek_Calendar::TEAM, $t );
			Lejek_Agent::log( 'Wylogowano wszystkie urządzenia z kalendarza', '', wp_get_current_user()->user_login );
			Lejek_Admin::flash( 'Wylogowano wszystkie urządzenia – trzeba zalogować się hasłem jeszcze raz.' );
		} else {
			$pw = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- zapisujemy tylko hash.
			if ( mb_strlen( $pw ) < 8 ) {
				Lejek_Admin::flash( 'Hasło musi mieć co najmniej 8 znaków.', 'error' );
			} else {
				$t['pass'] = wp_hash_password( $pw );
				$t['ver']  = ( isset( $t['ver'] ) ? (int) $t['ver'] : 1 ) + 1;
				Lejek_DB::opt_set( Lejek_Calendar::TEAM, $t );
				Lejek_Agent::log( 'Ustawiono hasło do kalendarza', '', wp_get_current_user()->user_login );
				Lejek_Admin::flash( 'Zapisano hasło. Kalendarz Michała: ' . self::fixed_url() );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-calendar' ) );
		exit;
	}

	/* ---------- Widok: strefa, dzień, rodzaj ---------- */

	public static function zone_code_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification
		$z = isset( $_REQUEST['z'] ) && is_string( $_REQUEST['z'] ) ? strtoupper( sanitize_key( wp_unslash( $_REQUEST['z'] ) ) ) : '';
		if ( ! $z && isset( $_COOKIE['lejek_tz'] ) && is_string( $_COOKIE['lejek_tz'] ) ) {
			$z = strtoupper( sanitize_key( wp_unslash( $_COOKIE['lejek_tz'] ) ) );
		}
		// phpcs:enable
		return Lejek_Team::zone_tz( $z ) ? $z : Lejek_Team::zone_code( Lejek_Team::cal_tz() );
	}

	/** v (week|day|list), d (Y-m-d), z (kod strefy). */
	private static function view_from( $src ) {
		$v = isset( $src['v'] ) && in_array( $src['v'], array( 'week', 'day', 'list' ), true ) ? $src['v'] : '';
		$d = isset( $src['d'] ) && is_string( $src['d'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $src['d'] ) ? $src['d'] : '';
		return array(
			'v' => $v,
			'd' => $d,
			'z' => self::zone_code_from_request(),
		);
	}

	private static function view_url( array $view, array $over = array() ) {
		return self::fixed_url( array_filter( array_merge( $view, $over ) ) );
	}

	private static function flash_key() {
		return 'lejek_tf_' . substr( hash( 'sha256', self::cookie() ), 0, 20 );
	}

	private static function flash( array $f ) {
		set_transient( self::flash_key(), $f, 5 * MINUTE_IN_SECONDS );
	}

	/* ---------- Zmiany z okienek ---------- */

	/** Termin z formularza: gotowy znacznik (propozycja) albo data + godzina + strefa. */
	private static function posted_ts( $date_key = 'date', $time_key = 'time' ) {
		// phpcs:disable WordPress.Security.NonceVerification -- token CSRF sprawdzony w maybe_serve().
		if ( 'time' === $time_key && ! empty( $_POST['ts'] ) ) {
			return absint( $_POST['ts'] );
		}
		$date = isset( $_POST[ $date_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $date_key ] ) ) : '';
		$time = isset( $_POST[ $time_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $time_key ] ) ) : '';
		$tz   = Lejek_Team::zone_tz( isset( $_POST['zone'] ) ? sanitize_key( wp_unslash( $_POST['zone'] ) ) : '' );
		// phpcs:enable
		if ( ! $tz || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return 0;
		}
		try {
			return ( new DateTimeImmutable( $date . ' ' . $time, new DateTimeZone( $tz ) ) )->getTimestamp();
		} catch ( Exception $e ) {
			return 0;
		}
	}

	/**
	 * Nowe spotkanie, przełożenie, odwołanie, Zoom, blokowanie czasu.
	 *
	 * @return bool Czy akcja należała do tego panelu.
	 */
	public static function action() {
		// phpcs:disable WordPress.Security.NonceVerification -- token CSRF sprawdzony w maybe_serve().
		$act   = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$force = ! empty( $_POST['force'] );
		$zc    = isset( $_POST['zone'] ) && Lejek_Team::zone_tz( sanitize_key( wp_unslash( $_POST['zone'] ) ) ) ? strtoupper( sanitize_key( wp_unslash( $_POST['zone'] ) ) ) : self::zone_code_from_request();
		$zone  = Lejek_Team::zone_tz( $zc );
		if ( 'new' === $act ) {
			$p = array();
			foreach ( array( 'first_name', 'last_name', 'phone', 'email', 'note' ) as $k ) {
				$p[ $k ] = isset( $_POST[ $k ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, 250 ) : '';
			}
			$p['kind'] = isset( $_POST['kind'] ) && 'followup' === $_POST['kind'] ? 'followup' : '';
			$ts        = self::posted_ts();
			if ( ! $ts ) {
				self::flash( array( 'err' => 'Podaj datę, godzinę i strefę.' ) );
				return true;
			}
			$r = Lejek_Team::create( $p, $ts, $force, 'kalendarz' );
			if ( is_wp_error( $r ) ) {
				self::flash( self::conflict( $r, 'new', $ts, $zone, $p, 0 ) );
				return true;
			}
			Lejek_Telegram::notify_team_change( $r, 'new' );
			self::flash( array( 'ok' => ( Lejek_Team::is_followup( $r ) ? 'Follow-up: ' : 'Dodano: ' ) . Lejek_Leads::full_name( $r ) . ' – ' . Lejek_Team::label( $ts, $zone ) . self::zoom_note( $r ), 'open' => (int) $r->id ) );
			return true;
		}
		if ( 'followup' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$ts   = self::posted_ts();
			if ( ! $lead || ! $ts ) {
				self::flash( array( 'err' => 'Podaj datę, godzinę i strefę follow-upu.' ) );
				return true;
			}
			$r = Lejek_Team::followup( $lead, $ts, $force, 'kalendarz' );
			if ( is_wp_error( $r ) ) {
				self::flash( self::conflict( $r, 'followup', $ts, $zone, array(), (int) $lead->id ) );
				return true;
			}
			if ( $lead->asap_at && empty( $lead->asap_done_at ) ) {
				Lejek_Leads::update( $lead->id, array( 'asap_done_at' => current_time( 'mysql', true ) ) );
			}
			Lejek_Telegram::notify_team_change( $r, 'followup' );
			self::flash( array( 'ok' => 'Follow-up: ' . Lejek_Leads::full_name( $r ) . ' – ' . Lejek_Team::label( $ts, $zone ) . '. Klient nie dostał SMS-a.' . self::zoom_note( $r ), 'open' => (int) $r->id ) );
			return true;
		}
		if ( 'stage' === $act ) {
			$r = Lejek_Team::mark_followup( Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 ), 'kalendarz' );
			self::flash( is_wp_error( $r ) ? array( 'err' => $r->get_error_message() ) : array( 'ok' => Lejek_Leads::full_name( $r ) . ' – w dopinaniu (zielony). Umów follow-up z listy „Do dopięcia”.' ) );
			return true;
		}
		if ( 'asapdone' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$r    = Lejek_Team::asap_done( $lead, 'kalendarz' );
			self::flash( is_wp_error( $r ) ? array( 'err' => $r->get_error_message() ) : array( 'ok' => 'Prośba o telefon od ' . Lejek_Leads::full_name( $lead ) . ' oznaczona jako załatwiona.' ) );
			return true;
		}
		if ( in_array( $act, array( 'asapwon', 'asapno', 'asapdel' ), true ) ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$what = array(
				'asapwon' => 'won',
				'asapno'  => 'noanswer',
				'asapdel' => 'remove',
			)[ $act ];
			$r = Lejek_Team::asap_result( $lead, $what, 'kalendarz' );
			if ( is_wp_error( $r ) ) {
				self::flash( array( 'err' => $r->get_error_message() ) );
				return true;
			}
			$name = Lejek_Leads::full_name( $r );
			$msg  = array(
				'won'      => '💰 ' . $name . ' – kupił! Usunięto z listy próśb o telefon.',
				'noanswer' => '📵 ' . $name . ' – nie odebrał (próba ' . (int) $r->call_tries . '). Zostaje na liście, zadzwoń jeszcze raz.',
				'remove'   => 'Usunięto z listy próśb o telefon: ' . $name . '.',
			)[ $what ];
			self::flash( array( 'ok' => $msg ) );
			return true;
		}
		if ( 'move' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$ts   = self::posted_ts();
			if ( ! $lead || ! $ts ) {
				self::flash( array( 'err' => 'Podaj nową datę, godzinę i strefę.' ) );
				return true;
			}
			$r = Lejek_Team::move( $lead, $ts, $force, 'kalendarz' );
			if ( is_wp_error( $r ) ) {
				self::flash( self::conflict( $r, 'move', $ts, $zone, array(), (int) $lead->id ) );
				return true;
			}
			Lejek_Telegram::notify_team_change( $r, 'move' );
			self::flash( array( 'ok' => 'Przełożono: ' . Lejek_Leads::full_name( $r ) . ' → ' . Lejek_Team::label( $ts, $zone ) . '. Klient nie dostał SMS-a.' . self::zoom_note( $r ) ) );
			return true;
		}
		if ( 'cancel' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$r    = Lejek_Team::cancel( $lead, 'kalendarz' );
			self::flash( is_wp_error( $r ) ? array( 'err' => $r->get_error_message() ) : array( 'ok' => 'Odwołano rozmowę z ' . Lejek_Leads::full_name( $lead ) . '. Klient nie dostał wiadomości.' ) );
			return true;
		}
		if ( 'zoom' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$r    = $lead ? Lejek_Team::zoom_sync( $lead->id ) : new WP_Error( 'lead', 'Nie ma takiego spotkania.' );
			self::flash( is_wp_error( $r ) ? array( 'err' => $r->get_error_message() ) : array( 'ok' => 'Link Zoom gotowy.', 'open' => (int) $lead->id ) );
			return true;
		}
		if ( 'busy' === $act && isset( $_POST['zone'] ) ) {
			$date  = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$whole = ! empty( $_POST['whole'] );
			if ( $whole && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$from = ( new DateTimeImmutable( $date . ' 00:00', new DateTimeZone( $zone ) ) )->getTimestamp();
				$to   = ( new DateTimeImmutable( $date . ' 00:00', new DateTimeZone( $zone ) ) )->modify( '+1 day' )->getTimestamp();
			} else {
				$from = self::posted_ts( 'date', 'from' );
				$to   = self::posted_ts( 'date', 'to' );
			}
			if ( ! $from || ! $to || $to <= $from || $to - $from > 14 * DAY_IN_SECONDS ) {
				self::flash( array( 'err' => 'Podaj dzień oraz godziny od–do (albo zaznacz cały dzień).' ) );
				return true;
			}
			$note  = isset( $_POST['note'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['note'] ) ), 0, 80 ) : '';
			$blk   = Lejek_Calendar::blocks();
			$blk[] = array(
				'id'   => substr( md5( wp_rand() . $from ), 0, 10 ),
				'from' => $from,
				'to'   => $to,
				'note' => '' !== $note ? $note : ( $whole ? 'cały dzień' : 'zajęte' ),
			);
			Lejek_Calendar::save_blocks( $blk );
			Lejek_Agent::log( 'Dodano zajęty czas', Lejek_Team::label( $from, $zone ) . ' – ' . $note, 'kalendarz' );
			self::flash( array( 'ok' => 'Zablokowano czas – klienci nie wybiorą tych godzin.' ) );
			return true;
		}
		// phpcs:enable
		return false;
	}

	private static function zoom_note( $lead ) {
		if ( ! Lejek_Team::zoom_ready() ) {
			return '';
		}
		return ! empty( $lead->zoom_url ) ? ' Link Zoom jest w spotkaniu i na Telegramie.' : ' Zoom: nie udało się utworzyć linku – otwórz spotkanie i kliknij „Utwórz Zoom”.';
	}

	private static function conflict( WP_Error $e, $act, $ts, $zone, array $p, $lead_id ) {
		$f = array(
			'err'  => $e->get_error_message(),
			'when' => Lejek_Team::label( $ts, $zone ),
			'act'  => $act,
			'ts'   => $ts,
			'zone' => $zone,
			'p'    => $p,
			'lead' => $lead_id,
		);
		if ( in_array( $e->get_error_code(), array( 'full', 'blocked' ), true ) ) {
			$f['sug']   = Lejek_Team::suggest( $ts, $lead_id, 6 );
			$f['force'] = true;
		}
		return $f;
	}

	/* ---------- Strony ---------- */

	private static function head( $title ) {
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#ffffff">
<title><?php echo esc_html( $title ); ?></title>
<style><?php echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput ?></style></head>
		<?php
	}

	private static function render_login( $error ) {
		$s = Lejek_Calendar::settings();
		self::head( 'Kalendarz – ' . $s['host'] );
		?>
<body class="login"><main class="login-card">
	<div class="logo"><?php echo self::logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
	<h1>Kalendarz rozmów</h1>
	<p class="sub"><?php echo esc_html( $s['host'] . ' · ' . $s['company'] ); ?></p>
	<?php if ( ! self::has_password() ) : ?>
		<p class="note">Kalendarz nie jest jeszcze włączony. Właściciel ustawia hasło w WordPressie: Lejek → Kalendarz.</p>
	<?php else : ?>
		<?php if ( $error ) : ?><p class="err"><?php echo esc_html( $error ); ?></p><?php endif; ?>
		<form method="post" action="<?php echo esc_url( self::fixed_url() ); ?>">
			<label class="fld"><span>Hasło</span><input type="password" name="pw" autocomplete="current-password" required autofocus></label>
			<button type="submit" class="btn pri wide">Zaloguj</button>
		</form>
		<p class="hint">Zapamiętamy logowanie na tym urządzeniu przez 60 dni.</p>
	<?php endif; ?>
</main></body></html>
		<?php
	}

	private static function logo_svg() {
		return '<svg width="44" height="44" viewBox="0 0 48 48" aria-hidden="true"><rect x="5" y="8" width="38" height="34" rx="6" fill="#fff" stroke="#1a73e8" stroke-width="3"/><rect x="5" y="8" width="38" height="10" rx="5" fill="#1a73e8"/><rect x="13" y="3" width="4" height="10" rx="2" fill="#1a73e8"/><rect x="31" y="3" width="4" height="10" rx="2" fill="#1a73e8"/><text x="24" y="37" text-anchor="middle" font-family="system-ui,Arial" font-size="15" font-weight="700" fill="#1a73e8">' . esc_html( gmdate( 'j' ) ) . '</text></svg>';
	}

	private static function hidden( array $fields ) {
		$h = '';
		foreach ( $fields as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $h;
	}

	private static function zone_select( $name, $selected, $extra = '' ) {
		$h = '<select name="' . esc_attr( $name ) . '" ' . $extra . '>';
		foreach ( array_keys( Lejek_Team::ZONES ) as $code ) {
			$h .= '<option value="' . esc_attr( $code ) . '"' . selected( $selected, $code, false ) . '>' . esc_html( $code ) . '</option>';
		}
		return $h . '</select>';
	}

	/** Klasa koloru: z ankiety (niebieski), dodane przez Michała (fioletowy), od Klary (pomarańczowy), follow-up (zielony). */
	private static function kind( $l ) {
		if ( Lejek_Team::is_followup( $l ) ) {
			return ' followup';
		}
		return Lejek_Team::is_klara( $l ) ? ' klara' : ( Lejek_Team::is_manual( $l ) ? ' manual' : '' );
	}

	/** Pozycja prośby o telefon w kalendarzu (czas prośby). */
	private static function asap_ts( $a ) {
		return strtotime( $a->asap_at . ' UTC' );
	}

	private static function at( $ts, $zone ) {
		return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( new DateTimeZone( $zone ) );
	}

	/** Pasy godzin pracy (z ustawień kalendarza) w dniu widoku: [[od min, do min]] od północy w strefie widoku. */
	private static function work_bands( DateTimeImmutable $day, $zone ) {
		$s     = Lejek_Calendar::settings();
		$ctz   = Lejek_Calendar::tz();
		$f     = array_map( 'intval', explode( ':', $s['first'] ) );
		$l     = array_map( 'intval', explode( ':', $s['last'] ) );
		$d0    = $day->getTimestamp();
		$d1    = $day->modify( '+1 day' )->getTimestamp();
		$bands = array();
		$c     = $day->setTimezone( $ctz )->setTime( 0, 0 )->modify( '-1 day' );
		for ( $k = 0; $k < 3; $k++, $c = $c->modify( '+1 day' ) ) {
			if ( ! in_array( (int) $c->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ) ) {
				continue;
			}
			$a = max( $d0, $c->setTime( $f[0], $f[1] )->getTimestamp() );
			$b = min( $d1, $c->setTime( $l[0], $l[1] )->getTimestamp() + Lejek_Team::duration() );
			if ( $b > $a ) {
				$bands[] = array( (int) ( ( $a - $d0 ) / 60 ), (int) ( ( $b - $d0 ) / 60 ) );
			}
		}
		return $bands;
	}

	/** Układ zachodzących spotkań obok siebie (jak w Kalendarzu Google). */
	private static function lanes( array $items ) {
		usort(
			$items,
			function ( $a, $b ) {
				return $a['s'] - $b['s'] ? $a['s'] - $b['s'] : $b['e'] - $a['e'];
			}
		);
		$out     = array();
		$cluster = array();
		$ends    = array();
		$max_end = -1;
		$flush   = function () use ( &$cluster, &$ends, &$out ) {
			$n = max( 1, count( $ends ) );
			foreach ( $cluster as $c ) {
				$c['n'] = $n;
				$out[]  = $c;
			}
			$cluster = array();
			$ends    = array();
		};
		foreach ( $items as $it ) {
			if ( $cluster && $it['s'] >= $max_end ) {
				$flush();
				$max_end = -1;
			}
			$lane = null;
			foreach ( $ends as $i => $e ) {
				if ( $e <= $it['s'] ) {
					$lane = $i;
					break;
				}
			}
			if ( null === $lane ) {
				$lane = count( $ends );
			}
			$ends[ $lane ] = $it['e'];
			$it['lane']    = $lane;
			$cluster[]     = $it;
			$max_end       = max( $max_end, $it['e'] );
		}
		if ( $cluster ) {
			$flush();
		}
		return $out;
	}

	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification
		$view = self::view_from( $_GET );
		// phpcs:enable
		$zc    = $view['z'];
		$zone  = Lejek_Team::zone_tz( $zc );
		$ztz   = new DateTimeZone( $zone );
		$other = 'Europe/Warsaw' === $zone ? Lejek_Team::cal_tz() : 'Europe/Warsaw';
		$s     = Lejek_Calendar::settings();
		$dur   = Lejek_Team::duration();
		$now   = time();
		$today = ( new DateTimeImmutable( 'now', $ztz ) )->setTime( 0, 0 );
		$v     = $view['v'] ? $view['v'] : 'week';
		$d     = $view['d'] ? new DateTimeImmutable( $view['d'] . ' 00:00', $ztz ) : $today;
		if ( 'week' === $v ) {
			$start = $d->modify( '-' . ( (int) $d->format( 'N' ) - 1 ) . ' day' );
			$ndays = 7;
		} elseif ( 'day' === $v ) {
			$start = $d;
			$ndays = 1;
		} else {
			$start = $d;
			$ndays = 14;
		}
		$end   = $start->modify( '+' . $ndays . ' day' );
		$step  = 'week' === $v ? 7 : ( 'day' === $v ? 1 : 14 );
		$prev  = $start->modify( '-' . $step . ' day' )->format( 'Y-m-d' );
		$next  = $start->modify( '+' . $step . ' day' )->format( 'Y-m-d' );
		$keep  = array(
			'v' => $view['v'],
			'd' => $view['d'],
			'z' => $zc,
		);
		$formk = array(
			'csrf' => self::csrf(),
			'v'    => $v,
			'd'    => $view['d'],
			'z'    => $zc,
		);
		$flash = get_transient( self::flash_key() );
		if ( $flash ) {
			delete_transient( self::flash_key() );
		}
		if ( isset( $_GET['z'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			setcookie( 'lejek_tz', $zc, time() + YEAR_IN_SECONDS, '/', COOKIE_DOMAIN, is_ssl(), true );
		}

		// Spotkania w widoku (z zapasem na różnicę stref) i w miesiącu małego kalendarza.
		$rows  = Lejek_Team::meetings( $start->getTimestamp() - DAY_IN_SECONDS, $end->getTimestamp() + DAY_IN_SECONDS );
		$month = $d->modify( 'first day of this month' );
		$mrows = Lejek_Team::meetings( $month->modify( '-7 day' )->getTimestamp(), $month->modify( '+45 day' )->getTimestamp() );
		$dots  = array();
		foreach ( $mrows as $l ) {
			$dots[ self::at( Lejek_Team::start_of( $l ), $zone )->format( 'Y-m-d' ) ] = true;
		}
		$upcoming = array_slice( Lejek_Team::meetings( $now - $dur, $now + 60 * DAY_IN_SECONDS ), 0, 8 );
		$events   = array();
		foreach ( array_merge( $rows, $upcoming ) as $l ) {
			$events[ (int) $l->id ] = $l;
		}
		$blocks = array_values(
			array_filter(
				Lejek_Calendar::blocks(),
				function ( $b ) use ( $start, $end ) {
					return (int) $b['to'] > $start->getTimestamp() && (int) $b['from'] < $end->getTimestamp();
				}
			)
		);
		$asap = Lejek_Team::asap_open( 7 );
		$todo = Lejek_Team::followup_open( 45 );

		// Tytuł jak w Kalendarzu Google.
		if ( 'day' === $v ) {
			$title = self::DAY_FULL[ (int) $d->format( 'N' ) ] . ', ' . $d->format( 'j' ) . ' ' . self::MONTHS_G[ (int) $d->format( 'n' ) ] . ' ' . $d->format( 'Y' );
		} else {
			$last  = $end->modify( '-1 day' );
			$title = $start->format( 'n' ) === $last->format( 'n' )
				? $start->format( 'j' ) . ' – ' . $last->format( 'j' ) . ' ' . self::MONTHS_G[ (int) $last->format( 'n' ) ] . ' ' . $last->format( 'Y' )
				: $start->format( 'j' ) . ' ' . self::MON_S[ (int) $start->format( 'n' ) ] . ' – ' . $last->format( 'j' ) . ' ' . self::MON_S[ (int) $last->format( 'n' ) ] . ' ' . $last->format( 'Y' );
		}
		$t2 = function ( $ts ) use ( $zone ) {
			return self::at( $ts, $zone )->format( 'G:i' );
		};
		$lbl_other = function ( $ts ) use ( $zone, $other ) {
			$a = self::at( $ts, $zone );
			$b = self::at( $ts, $other );
			return ( $a->format( 'Ymd' ) !== $b->format( 'Ymd' ) ? Lejek_Team::DAYS[ (int) $b->format( 'N' ) ] . ' ' : '' ) . $b->format( 'G:i' ) . ' ' . Lejek_Team::zone_code( $other );
		};

		self::head( 'Kalendarz – ' . $s['host'] );
		?>
<body class="app v-<?php echo esc_attr( $v ); ?>">
<header class="top">
	<div class="brand"><?php echo self::logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput ?><span>Kalendarz</span></div>
	<a class="btn" href="<?php echo esc_url( self::view_url( $keep, array( 'd' => '' ) ) ); ?>">Dziś</a>
	<a class="icon" href="<?php echo esc_url( self::view_url( $keep, array( 'd' => $prev ) ) ); ?>" aria-label="Wstecz">‹</a>
	<a class="icon" href="<?php echo esc_url( self::view_url( $keep, array( 'd' => $next ) ) ); ?>" aria-label="Dalej">›</a>
	<h1 class="title"><?php echo esc_html( 'list' === $v ? 'Najbliższe 2 tygodnie' : $title ); ?></h1>
	<div class="right">
		<label class="zone" title="Strefa czasowa"><span>🌍</span><?php echo self::zone_select( 'z', $zc, 'onchange="location.href=this.dataset.base.replace(\'__Z__\',this.value)" data-base="' . esc_attr( self::view_url( $keep, array( 'z' => '__Z__' ) ) ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
		<nav class="seg">
			<?php foreach ( array( 'day' => 'Dzień', 'week' => 'Tydzień', 'list' => 'Lista' ) as $k => $label ) : ?>
				<a class="<?php echo $k === $v ? 'on' : ''; ?>" href="<?php echo esc_url( self::view_url( $keep, array( 'v' => $k ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<a class="logout" href="<?php echo esc_url( self::fixed_url( array( 'wyloguj' => 1 ) ) ); ?>">Wyloguj</a>
	</div>
</header>

<div class="shell">
<aside class="side">
	<button class="create" type="button" data-open="m-new"><span>+</span> Utwórz</button>
	<?php self::mini_month( $month, $today, $start, $end, $dots, $keep ); ?>
	<h3>Nadchodzące</h3>
	<?php if ( ! $upcoming ) : ?><p class="muted small">Brak zaplanowanych spotkań.</p><?php endif; ?>
	<ul class="up">
	<?php foreach ( $upcoming as $l ) : $ts = Lejek_Team::start_of( $l ); $a = self::at( $ts, $zone ); $diff = (int) round( ( $a->setTime( 0, 0 )->getTimestamp() - $today->getTimestamp() ) / DAY_IN_SECONDS ); ?>
		<li><button type="button" data-ev="<?php echo (int) $l->id; ?>" class="<?php echo esc_attr( trim( self::kind( $l ) ) ); ?>">
			<span class="when"><?php echo esc_html( ( 0 === $diff ? 'Dziś' : ( 1 === $diff ? 'Jutro' : Lejek_Team::DAYS[ (int) $a->format( 'N' ) ] . ' ' . $a->format( 'j.m' ) ) ) . ' · ' . $a->format( 'G:i' ) ); ?></span>
			<span class="who"><?php echo esc_html( ( '' !== Lejek_Leads::tag_label( $l ) ? '🏠 ' : '' ) . Lejek_Leads::full_name( $l ) ); ?></span>
		</button></li>
	<?php endforeach; ?>
	</ul>
	<?php if ( $asap ) : ?>
		<h3>📞 Prośby o telefon</h3>
		<ul class="up">
		<?php foreach ( $asap as $a ) : ?>
			<li><button type="button" class="asap" data-ev="a<?php echo (int) $a->id; ?>"><span class="when"><?php echo esc_html( 'Zadzwoń · od ' . self::at( self::asap_ts( $a ), $zone )->format( 'j.m G:i' ) ); ?></span><span class="who"><?php echo esc_html( Lejek_Leads::full_name( $a ) . ' · ' . $a->phone ); ?></span></button></li>
		<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<div class="side-actions">
		<button type="button" class="link" data-open="m-block">🚫 Zablokuj czas</button>
		<button type="button" class="link" data-open="m-ics">📲 Kalendarz w telefonie</button>
	</div>
	<p class="legend"><i class="c-form"></i> z ankiety <i class="c-followup"></i> follow-up po ofercie <i class="c-manual"></i> dodane przez Ciebie <i class="c-klara"></i> od Klary <i class="c-asap"></i> zadzwoń teraz <i class="c-block"></i> zajęte</p>
</aside>

<main class="main">
<?php if ( $asap ) : ?>
	<div class="asapbar"><b>📞 Zadzwoń – prośby o telefon:</b>
	<?php foreach ( $asap as $a ) : ?>
		<button type="button" data-ev="a<?php echo (int) $a->id; ?>" title="Kliknij, żeby zadzwonić i oznaczyć wynik"><?php echo esc_html( Lejek_Leads::full_name( $a ) . ' · od ' . self::at( self::asap_ts( $a ), $zone )->format( 'j.m G:i' ) . ( ! empty( $a->call_tries ) ? ' · nie odebrał ×' . (int) $a->call_tries : '' ) ); ?> <span class="tick">✓</span></button>
	<?php endforeach; ?>
	</div>
<?php endif; ?>
<?php if ( $todo ) : ?>
	<div class="asapbar todobar"><b>🟢 Do dopięcia – umów follow-up:</b>
	<?php foreach ( $todo as $a ) : ?>
		<button type="button" data-ev="t<?php echo (int) $a->id; ?>"><?php echo esc_html( Lejek_Leads::full_name( $a ) ); ?></button>
	<?php endforeach; ?>
	</div>
<?php endif; ?>
<?php if ( 'list' === $v ) : ?>
	<?php self::render_list( $rows, $blocks, $start, $ndays, $today, $zone, $dur, $lbl_other, $asap ); ?>
<?php else : ?>
	<div class="grid-head" style="--n:<?php echo (int) $ndays; ?>">
		<div class="gutter-h"><?php echo esc_html( Lejek_Team::zone_code( $zone ) ); ?></div>
		<?php for ( $i = 0; $i < $ndays; $i++ ) : $day = $start->modify( '+' . $i . ' day' ); $is_today = $day->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ); ?>
			<a class="dh<?php echo $is_today ? ' today' : ''; ?>" href="<?php echo esc_url( self::view_url( $keep, array( 'v' => 'day', 'd' => $day->format( 'Y-m-d' ) ) ) ); ?>"><span class="dn"><?php echo esc_html( self::DAY_UP[ (int) $day->format( 'N' ) ] ); ?></span><span class="dd"><?php echo esc_html( $day->format( 'j' ) ); ?></span></a>
		<?php endfor; ?>
	</div>
	<div class="scroller" id="scroller">
		<div class="grid" style="--n:<?php echo (int) $ndays; ?>;--h:<?php echo (int) self::HOUR; ?>px">
			<div class="gutter"><?php for ( $h = 1; $h < 24; $h++ ) : ?><span style="top:<?php echo (int) ( $h * self::HOUR ); ?>px"><?php echo (int) $h; ?>:00</span><?php endfor; ?></div>
			<?php
			for ( $i = 0; $i < $ndays; $i++ ) :
				$day  = $start->modify( '+' . $i . ' day' );
				$d0   = $day->getTimestamp();
				$d1   = $day->modify( '+1 day' )->getTimestamp();
				$items = array();
				foreach ( $rows as $l ) {
					$ts = Lejek_Team::start_of( $l );
					if ( $ts >= $d0 && $ts < $d1 ) {
						$items[] = array(
							's' => (int) ( ( $ts - $d0 ) / 60 ),
							'e' => (int) min( 1440, ( $ts + $dur - $d0 ) / 60 ),
							'l' => $l,
						);
					}
				}
				foreach ( $asap as $l ) {
					$ts = self::asap_ts( $l );
					if ( $ts >= $d0 && $ts < $d1 ) {
						$items[] = array(
							's'    => (int) ( ( $ts - $d0 ) / 60 ),
							'e'    => (int) min( 1440, ( $ts + 30 * MINUTE_IN_SECONDS - $d0 ) / 60 ),
							'l'    => $l,
							'asap' => true,
						);
					}
				}
				?>
				<div class="col<?php echo $day->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ) ? ' today' : ''; ?>" data-date="<?php echo esc_attr( $day->format( 'Y-m-d' ) ); ?>">
					<?php foreach ( self::work_bands( $day, $zone ) as $band ) : ?>
						<div class="work" style="top:<?php echo (int) ( $band[0] * self::HOUR / 60 ); ?>px;height:<?php echo (int) ( ( $band[1] - $band[0] ) * self::HOUR / 60 ); ?>px"></div>
					<?php endforeach; ?>
					<?php foreach ( $blocks as $b ) : $a = max( $d0, (int) $b['from'] ); $z = min( $d1, (int) $b['to'] ); if ( $z <= $a ) { continue; } ?>
						<button type="button" class="blk" data-blk="<?php echo esc_attr( $b['id'] ); ?>" style="top:<?php echo (int) ( ( $a - $d0 ) / 60 * self::HOUR / 60 ); ?>px;height:<?php echo (int) max( 14, ( $z - $a ) / 60 * self::HOUR / 60 - 1 ); ?>px"><span><?php echo esc_html( '' !== (string) $b['note'] ? $b['note'] : 'zablokowane' ); ?></span></button>
					<?php endforeach; ?>
					<?php foreach ( self::lanes( $items ) as $it ) : $l = $it['l']; $w = 100 / $it['n']; $hgt = max( 18, ( $it['e'] - $it['s'] ) * self::HOUR / 60 - 2 ); ?>
						<?php if ( ! empty( $it['asap'] ) ) : $ts = self::asap_ts( $l ); ?>
						<button type="button" data-ev="a<?php echo (int) $l->id; ?>" class="ev asap<?php echo $hgt < 40 ? ' short' : ''; ?>" style="top:<?php echo (int) ( $it['s'] * self::HOUR / 60 ); ?>px;height:<?php echo (int) $hgt; ?>px;left:calc(<?php echo esc_attr( round( $it['lane'] * $w, 3 ) ); ?>% + 1px);width:calc(<?php echo esc_attr( round( $w, 3 ) ); ?>% - 4px)">
							<b>📞 <?php echo esc_html( Lejek_Leads::full_name( $l ) ); ?></b>
							<span><?php echo esc_html( 'Zadzwoń · od ' . $t2( $ts ) ); ?></span>
						</button>
						<?php continue; endif; $ts = Lejek_Team::start_of( $l ); ?>
						<button type="button" data-ev="<?php echo (int) $l->id; ?>" class="ev<?php echo self::kind( $l ); ?><?php echo $ts + $dur < $now ? ' past' : ''; ?><?php echo $hgt < 40 ? ' short' : ''; ?>" style="top:<?php echo (int) ( $it['s'] * self::HOUR / 60 ); ?>px;height:<?php echo (int) $hgt; ?>px;left:calc(<?php echo esc_attr( round( $it['lane'] * $w, 3 ) ); ?>% + 1px);width:calc(<?php echo esc_attr( round( $w, 3 ) ); ?>% - 4px)">
							<b><?php echo esc_html( Lejek_Leads::full_name( $l ) ); ?></b>
							<span><?php echo esc_html( $t2( $ts ) . '–' . $t2( $ts + $dur ) ); ?><?php echo ! empty( $l->zoom_url ) ? ' · 🎥' : ''; ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endfor; ?>
		</div>
	</div>
<?php endif; ?>
</main>
</div>

<button class="fab" type="button" data-open="m-new" aria-label="Nowe spotkanie">+</button>

<?php
// ---------- Okienka ----------
self::modal_start( 'm-event', '' );
foreach ( $events as $l ) {
	self::event_detail( $l, $zone, $zc, $dur, $formk, $lbl_other );
}
foreach ( $asap as $l ) {
	self::asap_detail( $l, $zone, $zc, $formk, $lbl_other );
}
foreach ( $todo as $l ) {
	self::todo_detail( $l, $zone, $zc, $formk );
}
self::modal_end();
self::modal_start( 'm-blk', 'Zablokowany czas' );
foreach ( $blocks as $b ) :
	?>
	<div class="evd" id="blk-<?php echo esc_attr( $b['id'] ); ?>" hidden>
		<p class="big"><?php echo esc_html( '' !== (string) $b['note'] ? $b['note'] : 'Zablokowane' ); ?></p>
		<p class="muted"><?php echo esc_html( Lejek_Team::label( (int) $b['from'], $zone ) . ' – ' . self::at( (int) $b['to'], $zone )->format( 'j.m G:i' ) . ' ' . Lejek_Team::zone_code( $zone ) ); ?></p>
		<form method="post"><?php echo self::hidden( $formk + array( 'act' => 'remove', 'id' => $b['id'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="btn danger" type="submit">Usuń blokadę</button></form>
	</div>
	<?php
endforeach;
self::modal_end();
$fp = $flash && ! empty( $flash['p'] ) ? $flash['p'] : array();
self::modal_start( 'm-new', 'Nowe spotkanie' );
?>
	<form method="post" class="form">
		<?php echo self::hidden( $formk + array( 'act' => 'new' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="row2">
			<label class="fld"><span>Imię *</span><input name="first_name" required maxlength="100" value="<?php echo esc_attr( isset( $fp['first_name'] ) ? $fp['first_name'] : '' ); ?>"></label>
			<label class="fld"><span>Nazwisko</span><input name="last_name" maxlength="100" value="<?php echo esc_attr( isset( $fp['last_name'] ) ? $fp['last_name'] : '' ); ?>"></label>
		</div>
		<div class="row2">
			<label class="fld"><span>Telefon</span><input name="phone" type="tel" maxlength="40" placeholder="+1 305 555 0100" value="<?php echo esc_attr( isset( $fp['phone'] ) ? $fp['phone'] : '' ); ?>"></label>
			<label class="fld"><span>E-mail</span><input name="email" type="email" maxlength="190" value="<?php echo esc_attr( isset( $fp['email'] ) ? $fp['email'] : '' ); ?>"></label>
		</div>
		<div class="row3">
			<label class="fld"><span>Data *</span><input name="date" type="date" required value="<?php echo esc_attr( $today->modify( '+1 day' )->format( 'Y-m-d' ) ); ?>"></label>
			<label class="fld"><span>Godzina *</span><input name="time" type="time" required step="300" value="10:00"></label>
			<label class="fld"><span>Strefa</span><?php echo self::zone_select( 'zone', $zc ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
		</div>
		<label class="fld"><span>Notatka</span><input name="note" maxlength="250" value="<?php echo esc_attr( isset( $fp['note'] ) ? $fp['note'] : '' ); ?>"></label>
		<label class="fld"><span>Rodzaj</span><select name="kind"><option value="">Rozmowa (fioletowy)</option><option value="followup"<?php selected( isset( $fp['kind'] ) ? $fp['kind'] : '', 'followup' ); ?>>Follow-up po ofercie (zielony)</option></select></label>
		<p class="muted small">Klient nie dostaje SMS-a. Link Zoom zobaczysz w spotkaniu i na Telegramie.</p>
		<div class="actions"><button type="button" class="btn" data-close>Anuluj</button><button type="submit" class="btn pri">Zapisz</button></div>
	</form>
<?php
self::modal_end();
self::modal_start( 'm-block', 'Zablokuj czas' );
?>
	<form method="post" class="form">
		<?php echo self::hidden( $formk + array( 'act' => 'busy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="row3">
			<label class="fld"><span>Dzień</span><input name="date" type="date" required value="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>"></label>
			<label class="fld"><span>Od</span><input name="from" type="time" step="300" value="12:00"></label>
			<label class="fld"><span>Do</span><input name="to" type="time" step="300" value="13:00"></label>
		</div>
		<div class="row2">
			<label class="fld"><span>Strefa</span><?php echo self::zone_select( 'zone', $zc ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
			<label class="fld"><span>Notatka</span><input name="note" maxlength="80" placeholder="np. dentysta"></label>
		</div>
		<label class="chk"><input type="checkbox" name="whole" value="1"> Cały dzień</label>
		<p class="muted small">Klienci nie wybiorą tych godzin w kalendarzu na stronie.</p>
		<div class="actions"><button type="button" class="btn" data-close>Anuluj</button><button type="submit" class="btn pri">Zablokuj</button></div>
	</form>
<?php
self::modal_end();
self::modal_start( 'm-ics', 'Kalendarz w telefonie' );
?>
	<p>Dodaj ten adres jako <b>subskrypcję kalendarza</b> – spotkania z linkami Zoom pojawią się w telefonie same.</p>
	<p><input class="copy" type="text" readonly value="<?php echo esc_attr( self::ics_url() ); ?>" onclick="this.select()"></p>
	<p class="muted small"><b>iPhone:</b> Ustawienia → Kalendarz → Konta → Dodaj konto → Inne → Dodaj subskrybowany kalendarz.<br><b>Google Calendar</b> (na komputerze): Inne kalendarze → + → Z adresu URL. Google odświeża co kilka godzin.</p>
	<div class="actions"><button type="button" class="btn pri" data-close>Gotowe</button></div>
<?php
self::modal_end();

// Komunikat: zajęty termin (propozycje) albo błąd.
if ( $flash && ! empty( $flash['err'] ) ) :
	self::modal_start( 'm-flash', ! empty( $flash['sug'] ) || ! empty( $flash['force'] ) ? 'Ten termin jest zajęty' : 'Nie udało się', true );
	?>
	<p class="big">❌ <?php echo esc_html( ( ! empty( $flash['when'] ) ? $flash['when'] . ' – ' : '' ) . $flash['err'] ); ?></p>
	<?php if ( ! empty( $flash['sug'] ) || ! empty( $flash['force'] ) ) : ?>
		<?php
		$keepf = $formk + array( 'act' => $flash['act'], 'zone' => Lejek_Team::zone_code( $flash['zone'] ) );
		if ( in_array( $flash['act'], array( 'move', 'followup' ), true ) ) {
			$keepf['lead'] = (int) $flash['lead'];
		} else {
			foreach ( array( 'first_name', 'last_name', 'phone', 'email', 'note', 'kind' ) as $k ) {
				$keepf[ $k ] = isset( $flash['p'][ $k ] ) ? $flash['p'][ $k ] : '';
			}
		}
		?>
		<?php if ( ! empty( $flash['sug'] ) ) : ?><p>Najbliższe wolne terminy – kliknij, żeby zapisać:</p><?php endif; ?>
		<div class="chips">
		<?php foreach ( (array) ( isset( $flash['sug'] ) ? $flash['sug'] : array() ) as $x ) : ?>
			<form method="post"><?php echo self::hidden( $keepf + array( 'ts' => (int) $x ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button type="submit" class="chip"><?php echo esc_html( Lejek_Team::short( (int) $x, $flash['zone'] ) ); ?></button></form>
		<?php endforeach; ?>
		</div>
		<div class="actions">
			<button type="button" class="btn" data-close>Anuluj</button>
			<?php if ( ! empty( $flash['force'] ) ) : ?>
				<form method="post"><?php echo self::hidden( $keepf + array( 'ts' => (int) $flash['ts'], 'force' => 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button type="submit" class="btn danger">Zapisz mimo to</button></form>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="actions"><button type="button" class="btn pri" data-close>OK</button></div>
	<?php endif; ?>
	<?php
	self::modal_end();
endif;
?>
<?php if ( $flash && ! empty( $flash['ok'] ) ) : ?><div class="toast" id="toast">✅ <?php echo esc_html( $flash['ok'] ); ?></div><?php endif; ?>

<script>
<?php
echo 'var LJ=' . wp_json_encode(
	array(
		'zone'   => $zone,
		'today'  => $today->format( 'Y-m-d' ),
		'hour'   => self::HOUR,
		'scroll' => max( 0, (int) ( self::first_minute( $start, $ndays, $zone, $rows ) / 60 * self::HOUR ) - self::HOUR ),
		'vset'   => (bool) $view['v'],
		'list'   => self::view_url( $keep, array( 'v' => 'list' ) ),
		'open'   => $flash && ! empty( $flash['open'] ) ? (int) $flash['open'] : 0,
		'zc'     => $zc,
	),
	JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) . ";\n";
echo self::js(); // phpcs:ignore WordPress.Security.EscapeOutput
?>
</script>
</body></html>
		<?php
	}

	/** Pierwsza minuta do przewinięcia: wcześniejsza z godzin pracy i pierwszego spotkania w widoku. */
	private static function first_minute( DateTimeImmutable $start, $ndays, $zone, array $rows ) {
		// Początek głównych godzin pracy (pomijamy krótkie „ogony” po północy, np. 0:00–1:00 w czasie polskim).
		$min = 1440;
		for ( $i = 0; $i < $ndays; $i++ ) {
			foreach ( self::work_bands( $start->modify( '+' . $i . ' day' ), $zone ) as $b ) {
				if ( $b[1] - $b[0] >= 180 ) {
					$min = min( $min, $b[0] );
				}
			}
		}
		foreach ( $rows as $l ) {
			$a   = self::at( Lejek_Team::start_of( $l ), $zone );
			$min = min( $min, (int) $a->format( 'G' ) * 60 + (int) $a->format( 'i' ) );
		}
		return 1440 === $min ? 8 * 60 : $min;
	}

	private static function modal_start( $id, $title, $open = false ) {
		echo '<div class="modal" id="' . esc_attr( $id ) . '"' . ( $open ? ' data-auto' : '' ) . ' hidden><div class="sheet" role="dialog" aria-modal="true">'
			. '<button type="button" class="x" data-close aria-label="Zamknij">×</button>'
			. ( $title ? '<h2>' . esc_html( $title ) . '</h2>' : '' );
	}

	private static function modal_end() {
		echo '</div></div>';
	}

	/** Szczegóły spotkania (jak karta wydarzenia w Kalendarzu Google). */
	private static function event_detail( $l, $zone, $zc, $dur, array $formk, $lbl_other ) {
		$ts     = Lejek_Team::start_of( $l );
		$a      = self::at( $ts, $zone );
		$manual = Lejek_Team::is_manual( $l );
		?>
		<div class="evd" id="ev-<?php echo (int) $l->id; ?>" hidden>
			<div class="ev-title"><i class="sq <?php echo esc_attr( 'c-' . ( '' !== trim( self::kind( $l ) ) ? trim( self::kind( $l ) ) : 'form' ) ); ?>"></i><div><h2><?php echo esc_html( Lejek_Leads::full_name( $l ) ); ?></h2>
				<p class="muted"><?php echo esc_html( self::DAY_FULL[ (int) $a->format( 'N' ) ] . ', ' . $a->format( 'j' ) . ' ' . self::MONTHS_G[ (int) $a->format( 'n' ) ] . ' · ' . $a->format( 'G:i' ) . '–' . self::at( $ts + $dur, $zone )->format( 'G:i' ) . ' ' . $zc ); ?> <span class="small">(<?php echo esc_html( $lbl_other( $ts ) ); ?>)</span></p></div></div>
			<?php if ( ! empty( $l->zoom_url ) ) : ?>
				<a class="btn pri zoom" href="<?php echo esc_url( $l->zoom_url ); ?>" target="_blank" rel="noopener noreferrer">🎥 Dołącz do Zoom</a>
				<p class="small muted zl"><?php echo esc_html( $l->zoom_url ); ?></p>
			<?php elseif ( Lejek_Team::zoom_ready() ) : ?>
				<form method="post"><?php echo self::hidden( $formk + array( 'act' => 'zoom', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="btn" type="submit">🎥 Utwórz Zoom</button></form>
			<?php endif; ?>
			<ul class="facts">
				<?php if ( $l->phone ) : ?><li><span>📞</span><a href="tel:<?php echo esc_attr( $l->phone ); ?>"><?php echo esc_html( $l->phone ); ?></a></li><?php endif; ?>
				<?php if ( $l->email ) : ?><li><span>✉️</span><a href="mailto:<?php echo esc_attr( $l->email ); ?>"><?php echo esc_html( $l->email ); ?></a></li><?php endif; ?>
				<?php if ( '' !== Lejek_Leads::tag_label( $l ) ) : ?><li><span>🏷️</span><b><?php echo esc_html( Lejek_Leads::tag_label( $l ) ); ?></b></li><?php endif; ?>
				<li><span>🏷️</span><?php echo Lejek_Team::is_followup( $l ) ? 'Follow-up po ofercie' : ( Lejek_Team::is_klara( $l ) ? 'Od Klary (Tavus) – termin z rozmowy' : ( $manual ? 'Dodane przez Ciebie' : 'Z ankiety – klient sam wybrał godzinę' ) ); ?></li>
				<?php if ( ! empty( $l->note ) ) : ?><li><span>📝</span><?php echo esc_html( $l->note ); ?></li><?php endif; ?>
				<?php foreach ( Lejek_Team::answer_lines( $l ) as $ans ) : ?><li><span>•</span><?php echo esc_html( $ans ); ?></li><?php endforeach; ?>
			</ul>
			<details class="move"><summary class="btn">🔁 Przełóż</summary>
				<form method="post" class="form">
					<?php echo self::hidden( $formk + array( 'act' => 'move', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="row3">
						<label class="fld"><span>Data</span><input type="date" name="date" required value="<?php echo esc_attr( $a->format( 'Y-m-d' ) ); ?>"></label>
						<label class="fld"><span>Godzina</span><input type="time" name="time" required step="300" value="<?php echo esc_attr( $a->format( 'H:i' ) ); ?>"></label>
						<label class="fld"><span>Strefa</span><?php echo self::zone_select( 'zone', $zc ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
					</div>
					<p class="muted small">Klient nie dostanie SMS-a – napisz do niego sam, jeśli trzeba.</p>
					<div class="actions"><button type="submit" class="btn pri">Zapisz nowy termin</button></div>
				</form>
			</details>
			<?php if ( ! Lejek_Team::is_followup( $l ) ) : ?>
				<form method="post"><?php echo self::hidden( $formk + array( 'act' => 'stage', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button type="submit" class="btn ghost fu-stage">🟢 Przeszedł do dopinania (termin później)</button></form>
			<?php endif; ?>
			<?php self::followup_form( $l, $zone, $zc, $formk ); ?>
			<form method="post" class="cancel" onsubmit="return confirm('Odwołać tę rozmowę? Klient nie dostanie wiadomości.');">
				<?php echo self::hidden( $formk + array( 'act' => 'cancel', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<button type="submit" class="btn danger ghost">Odwołaj rozmowę</button>
			</form>
		</div>
		<?php
	}

	/** „🟢 Umów follow-up” – nowy termin tej samej osoby, na zielono. */
	private static function followup_form( $l, $zone, $zc, array $formk, $label = '🟢 Umów follow-up' ) {
		$def = self::at( max( time(), Lejek_Team::start_of( $l ) ) + 2 * DAY_IN_SECONDS, $zone );
		?>
		<details class="move fu"><summary class="btn"><?php echo esc_html( $label ); ?></summary>
			<form method="post" class="form">
				<?php echo self::hidden( $formk + array( 'act' => 'followup', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<div class="row3">
					<label class="fld"><span>Data</span><input type="date" name="date" required value="<?php echo esc_attr( $def->format( 'Y-m-d' ) ); ?>"></label>
					<label class="fld"><span>Godzina</span><input type="time" name="time" required step="300" value="<?php echo esc_attr( $def->format( 'H' ) . ':00' ); ?>"></label>
					<label class="fld"><span>Strefa</span><?php echo self::zone_select( 'zone', $zc ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
				</div>
				<p class="muted small">Dla osób, które dostały ofertę i są zainteresowane. Spotkanie będzie zielone; klient nie dostanie SMS-a.</p>
				<div class="actions"><button type="submit" class="btn pri">Zapisz follow-up</button></div>
			</form>
		</details>
		<?php
	}

	/** Karta osoby w dopinaniu bez terminu follow-upu. */
	private static function todo_detail( $l, $zone, $zc, array $formk ) {
		$was = Lejek_Team::start_of( $l );
		?>
		<div class="evd" id="ev-t<?php echo (int) $l->id; ?>" hidden>
			<div class="ev-title"><i class="sq c-followup"></i><div><h2><?php echo esc_html( Lejek_Leads::full_name( $l ) ); ?></h2>
				<p class="muted"><?php echo esc_html( 'W dopinaniu – brak terminu follow-upu' . ( $was ? '. Ostatnia rozmowa: ' . Lejek_Team::label( $was, $zone ) : '' ) ); ?></p></div></div>
			<ul class="facts">
				<?php if ( $l->phone ) : ?><li><span>📞</span><a href="tel:<?php echo esc_attr( $l->phone ); ?>"><?php echo esc_html( $l->phone ); ?></a></li><?php endif; ?>
				<?php if ( $l->email ) : ?><li><span>✉️</span><a href="mailto:<?php echo esc_attr( $l->email ); ?>"><?php echo esc_html( $l->email ); ?></a></li><?php endif; ?>
				<?php if ( ! empty( $l->note ) ) : ?><li><span>📝</span><?php echo esc_html( $l->note ); ?></li><?php endif; ?>
				<?php foreach ( Lejek_Team::answer_lines( $l ) as $ans ) : ?><li><span>•</span><?php echo esc_html( $ans ); ?></li><?php endforeach; ?>
			</ul>
			<?php self::followup_form( $l, $zone, $zc, $formk ); ?>
		</div>
		<?php
	}

	/** Karta prośby o telefon („Call me as soon as possible”). */
	private static function asap_detail( $l, $zone, $zc, array $formk, $lbl_other ) {
		$ts  = self::asap_ts( $l );
		$a   = self::at( $ts, $zone );
		$def = self::at( max( time() + HOUR_IN_SECONDS, $ts ), $zone );
		?>
		<div class="evd" id="ev-a<?php echo (int) $l->id; ?>" hidden>
			<div class="ev-title"><i class="sq c-asap"></i><div><h2>📞 <?php echo esc_html( Lejek_Leads::full_name( $l ) ); ?></h2>
				<p class="muted"><?php echo esc_html( 'Prosi o telefon jak najszybciej – od ' . self::DAY_FULL[ (int) $a->format( 'N' ) ] . ', ' . $a->format( 'j' ) . ' ' . self::MONTHS_G[ (int) $a->format( 'n' ) ] . ' · ' . $a->format( 'G:i' ) . ' ' . $zc ); ?> <span class="small">(<?php echo esc_html( $lbl_other( $ts ) ); ?>)</span></p></div></div>
			<?php if ( $l->phone ) : ?><a class="btn pri zoom asapcall" href="tel:<?php echo esc_attr( $l->phone ); ?>">📞 Zadzwoń <?php echo esc_html( $l->phone ); ?></a><?php endif; ?>
			<?php if ( ! empty( $l->call_tries ) ) : ?><p class="tries">📵 Nie odebrał ×<?php echo (int) $l->call_tries; ?><?php echo $l->call_tried_at ? esc_html( ' · ostatnio ' . self::at( strtotime( $l->call_tried_at . ' UTC' ), $zone )->format( 'j.m G:i' ) . ' ' . $zc ) : ''; ?></p><?php endif; ?>
			<div class="outcome">
				<p class="oh">✅ Po telefonie – co dalej?</p>
				<?php self::followup_form( $l, $zone, $zc, $formk, '🟢 Follow-up na…' ); ?>
				<div class="obtn">
					<form method="post" onsubmit="return confirm('<?php echo esc_js( Lejek_Leads::full_name( $l ) ); ?> kupił? Zniknie z listy próśb o telefon.');">
						<?php echo self::hidden( $formk + array( 'act' => 'asapwon', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<button type="submit" class="btn won">💰 Kupił</button>
					</form>
					<form method="post">
						<?php echo self::hidden( $formk + array( 'act' => 'asapno', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<button type="submit" class="btn">📵 Nie odebrał</button>
					</form>
					<form method="post" onsubmit="return confirm('Usunąć <?php echo esc_js( Lejek_Leads::full_name( $l ) ); ?> z listy próśb o telefon?');">
						<?php echo self::hidden( $formk + array( 'act' => 'asapdel', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<button type="submit" class="btn ghost">🗑 Usuń z listy</button>
					</form>
				</div>
				<p class="muted small">„Nie odebrał” zostawia osobę na liście z licznikiem prób. „Usuń z listy” – np. już umówiony inaczej albo niezainteresowany.</p>
			</div>
			<ul class="facts">
				<?php if ( $l->email ) : ?><li><span>✉️</span><a href="mailto:<?php echo esc_attr( $l->email ); ?>"><?php echo esc_html( $l->email ); ?></a></li><?php endif; ?>
				<li><span>🏷️</span>Z ankiety – kliknął „Call me as soon as possible”</li>
				<?php foreach ( Lejek_Team::answer_lines( $l ) as $ans ) : ?><li><span>•</span><?php echo esc_html( $ans ); ?></li><?php endforeach; ?>
			</ul>
			<details class="move"><summary class="btn">📅 Umów rozmowę</summary>
				<form method="post" class="form">
					<?php echo self::hidden( $formk + array( 'act' => 'move', 'lead' => (int) $l->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="row3">
						<label class="fld"><span>Data</span><input type="date" name="date" required value="<?php echo esc_attr( $def->format( 'Y-m-d' ) ); ?>"></label>
						<label class="fld"><span>Godzina</span><input type="time" name="time" required step="300" value="<?php echo esc_attr( $def->format( 'H' ) . ':00' ); ?>"></label>
						<label class="fld"><span>Strefa</span><?php echo self::zone_select( 'zone', $zc ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
					</div>
					<div class="actions"><button type="submit" class="btn pri">Zapisz rozmowę</button></div>
				</form>
			</details>
		</div>
		<?php
	}

	private static function mini_month( DateTimeImmutable $month, DateTimeImmutable $today, DateTimeImmutable $start, DateTimeImmutable $end, array $dots, array $keep ) {
		$first = $month->modify( '-' . ( (int) $month->format( 'N' ) - 1 ) . ' day' );
		?>
		<div class="mini">
			<div class="mini-h">
				<b><?php echo esc_html( ucfirst( self::MONTHS[ (int) $month->format( 'n' ) ] ) . ' ' . $month->format( 'Y' ) ); ?></b>
				<span><a href="<?php echo esc_url( self::view_url( $keep, array( 'd' => $month->modify( '-1 month' )->format( 'Y-m-d' ) ) ) ); ?>">‹</a><a href="<?php echo esc_url( self::view_url( $keep, array( 'd' => $month->modify( '+1 month' )->format( 'Y-m-d' ) ) ) ); ?>">›</a></span>
			</div>
			<div class="mini-g">
				<?php foreach ( array( 'P', 'W', 'Ś', 'C', 'P', 'S', 'N' ) as $x ) : ?><i><?php echo esc_html( $x ); ?></i><?php endforeach; ?>
				<?php
				for ( $i = 0; $i < 42; $i++ ) :
					$day = $first->modify( '+' . $i . ' day' );
					$key = $day->format( 'Y-m-d' );
					$cls = array();
					if ( $day->format( 'n' ) !== $month->format( 'n' ) ) {
						$cls[] = 'out';
					}
					if ( $key === $today->format( 'Y-m-d' ) ) {
						$cls[] = 'today';
					}
					if ( $day >= $start && $day < $end ) {
						$cls[] = 'sel';
					}
					if ( isset( $dots[ $key ] ) ) {
						$cls[] = 'dot';
					}
					?>
					<a class="<?php echo esc_attr( implode( ' ', $cls ) ); ?>" href="<?php echo esc_url( self::view_url( $keep, array( 'd' => $key ) ) ); ?>"><?php echo esc_html( $day->format( 'j' ) ); ?></a>
				<?php endfor; ?>
			</div>
		</div>
		<?php
	}

	/** Lista (jak „Harmonogram” w Kalendarzu Google) – domyślnie na telefonie. */
	private static function render_list( array $rows, array $blocks, DateTimeImmutable $start, $ndays, DateTimeImmutable $today, $zone, $dur, $lbl_other, array $asap = array() ) {
		echo '<div class="agenda">';
		$any = false;
		for ( $i = 0; $i < $ndays; $i++ ) {
			$day  = $start->modify( '+' . $i . ' day' );
			$d0   = $day->getTimestamp();
			$d1   = $day->modify( '+1 day' )->getTimestamp();
			$list = array();
			foreach ( $rows as $l ) {
				$ts = Lejek_Team::start_of( $l );
				if ( $ts >= $d0 && $ts < $d1 ) {
					$list[] = $l;
				}
			}
			$blk = array_filter(
				$blocks,
				function ( $b ) use ( $d0, $d1 ) {
					return (int) $b['from'] < $d1 && (int) $b['to'] > $d0;
				}
			);
			$calls    = array_filter(
				$asap,
				function ( $a ) use ( $d0, $d1 ) {
					$t = self::asap_ts( $a );
					return $t >= $d0 && $t < $d1;
				}
			);
			$is_today = $day->format( 'Y-m-d' ) === $today->format( 'Y-m-d' );
			if ( ! $list && ! $blk && ! $calls && ! $is_today ) {
				continue;
			}
			$any = true;
			echo '<section class="ad' . ( $is_today ? ' today' : '' ) . '"><div class="ad-date"><span class="dn">' . esc_html( self::DAY_UP[ (int) $day->format( 'N' ) ] ) . '</span><span class="dd">' . esc_html( $day->format( 'j' ) ) . '</span><span class="dm">' . esc_html( self::MON_S[ (int) $day->format( 'n' ) ] ) . '</span></div><div class="ad-items">';
			if ( ! $list && ! $blk && ! $calls ) {
				echo '<p class="muted small ad-empty">Brak spotkań</p>';
			}
			$items = array();
			foreach ( $calls as $c ) {
				$ct      = self::asap_ts( $c );
				$items[] = array( $ct, '<button type="button" class="ai asap" data-ev="a' . (int) $c->id . '"><span class="t">' . esc_html( 'od ' . self::at( $ct, $zone )->format( 'G:i' ) ) . '<small>' . esc_html( $lbl_other( $ct ) ) . '</small></span><span class="n"><i></i>📞 Zadzwoń: ' . esc_html( Lejek_Leads::full_name( $c ) ) . '<small>' . esc_html( $c->phone ) . '</small></span></button>' );
			}
			foreach ( $blk as $b ) {
				$items[] = array( max( $d0, (int) $b['from'] ), '<button type="button" class="ai blk-i" data-blk="' . esc_attr( $b['id'] ) . '"><span class="t">' . esc_html( self::at( max( $d0, (int) $b['from'] ), $zone )->format( 'G:i' ) . '–' . ( (int) $b['to'] >= $d1 ? '24:00' : self::at( (int) $b['to'], $zone )->format( 'G:i' ) ) ) . '</span><span class="n">🚫 ' . esc_html( '' !== (string) $b['note'] ? $b['note'] : 'zablokowane' ) . '</span></button>' );
			}
			foreach ( $list as $l ) {
				$ts      = Lejek_Team::start_of( $l );
				$items[] = array( $ts, '<button type="button" class="ai' . ( self::kind( $l ) ) . ( $ts + $dur < time() ? ' past' : '' ) . '" data-ev="' . (int) $l->id . '"><span class="t">' . esc_html( self::at( $ts, $zone )->format( 'G:i' ) . '–' . self::at( $ts + $dur, $zone )->format( 'G:i' ) ) . '<small>' . esc_html( $lbl_other( $ts ) ) . '</small></span><span class="n"><i></i>' . esc_html( ( '' !== Lejek_Leads::tag_label( $l ) ? '🏠 ' : '' ) . Lejek_Leads::full_name( $l ) ) . ( ! empty( $l->zoom_url ) ? ' · 🎥' : '' ) . '<small>' . esc_html( $l->phone ) . '</small></span></button>' );
			}
			usort(
				$items,
				function ( $a, $b ) {
					return $a[0] - $b[0];
				}
			);
			foreach ( $items as $it ) {
				echo $it[1]; // phpcs:ignore WordPress.Security.EscapeOutput -- zbudowane wyżej z esc_html/esc_attr.
			}
			echo '</div></section>';
		}
		if ( ! $any ) {
			echo '<p class="muted">Brak spotkań w tym okresie.</p>';
		}
		echo '</div>';
	}

	private static function css() {
		return <<<'CSS'
:root{--klara:#f4511e;--follow:#0b8043;--asap:#d50000;--blue:#1a73e8;--ink:#3c4043;--ink2:#70757a;--line:#dadce0;--bg:#fff;--soft:#f1f3f4;--form:#039be5;--manual:#8e24aa;--red:#d93025;--h:48px}
*{box-sizing:border-box}html,body{margin:0;height:100%}body{font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
a{color:var(--blue);text-decoration:none}button{font:inherit;color:inherit}
.btn{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--line);background:#fff;border-radius:6px;padding:8px 14px;cursor:pointer;color:var(--ink);font-weight:500}
.btn:hover{background:var(--soft)}.btn.pri{background:var(--blue);border-color:var(--blue);color:#fff}.btn.pri:hover{background:#1765cc}
.btn.danger{color:var(--red);border-color:#f3c1bd}.btn.ghost{border-color:transparent;background:none}.btn.wide{width:100%;justify-content:center;padding:11px}
.muted{color:var(--ink2)}.small{font-size:12px}
/* logowanie */
body.login{display:flex;align-items:center;justify-content:center;background:#f8f9fa;padding:16px}
.login-card{width:100%;max-width:380px;background:#fff;border:1px solid var(--line);border-radius:12px;padding:32px 28px;text-align:center}
.login-card h1{font-size:22px;font-weight:500;margin:10px 0 2px}.login-card .sub{color:var(--ink2);margin:0 0 22px}
.login-card .err{background:#fce8e6;color:var(--red);border-radius:6px;padding:8px}.login-card .note{background:#e8f0fe;border-radius:8px;padding:12px}.login-card .hint{color:var(--ink2);font-size:12px;margin-top:14px}
.fld{display:flex;flex-direction:column;gap:4px;text-align:left;margin:0 0 12px;font-size:12px;color:var(--ink2)}
.fld input,.fld select{font:inherit;font-size:15px;color:var(--ink);border:1px solid var(--line);border-radius:6px;padding:9px 10px;background:#fff;width:100%}
.fld input:focus,.fld select:focus{outline:2px solid var(--blue);border-color:transparent}
/* aplikacja */
body.app{display:flex;flex-direction:column;height:100vh;height:100dvh;overflow:hidden}
.top{display:flex;align-items:center;gap:8px;padding:8px 16px;border-bottom:1px solid var(--line);min-height:64px;flex-wrap:nowrap}
.brand{display:flex;align-items:center;gap:8px;font-size:20px;color:var(--ink);margin-right:14px}.brand svg{width:36px;height:36px}
.icon{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;font-size:22px;color:var(--ink)}.icon:hover{background:var(--soft)}
.title{font-size:20px;font-weight:400;margin:0 0 0 6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.right{margin-left:auto;display:flex;align-items:center;gap:8px}
.zone{display:flex;align-items:center;gap:4px;border:1px solid var(--line);border-radius:6px;padding:0 4px 0 8px}.zone select{border:0;font:inherit;padding:8px 4px;background:none;color:var(--ink);font-weight:500}
.logout{color:var(--ink2);font-size:13px;padding:8px 6px;border-radius:6px}.logout:hover{background:var(--soft)}
.seg{display:flex;border:1px solid var(--line);border-radius:6px;overflow:hidden}.seg a{padding:8px 12px;color:var(--ink);font-weight:500}.seg a+a{border-left:1px solid var(--line)}.seg a.on{background:#e8f0fe;color:#185abc}
.shell{flex:1;display:flex;min-height:0}
.side{width:256px;flex:none;padding:12px 12px 24px;overflow:auto}
.create{display:inline-flex;align-items:center;gap:12px;border:0;background:#fff;border-radius:24px;padding:12px 22px 12px 16px;box-shadow:0 1px 3px rgba(60,64,67,.3),0 4px 8px 3px rgba(60,64,67,.15);cursor:pointer;font-weight:500;margin:4px 0 16px}
.create span{font-size:28px;line-height:20px;color:var(--blue)}.create:hover{box-shadow:0 1px 3px rgba(60,64,67,.3),0 6px 10px 4px rgba(60,64,67,.15);background:#f6fafe}
.mini{padding:0 4px 8px}.mini-h{display:flex;justify-content:space-between;align-items:center;padding:4px 4px 8px}.mini-h b{font-weight:500}.mini-h a{color:var(--ink);font-size:18px;padding:0 8px}
.mini-g{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;text-align:center;font-size:11px}.mini-g i{font-style:normal;color:var(--ink2);padding:2px 0}
.mini-g a{color:var(--ink);border-radius:50%;width:26px;height:26px;line-height:26px;margin:auto;position:relative}.mini-g a.out{color:#b0b3b8}.mini-g a:hover{background:var(--soft)}
.mini-g a.sel{background:#e8f0fe}.mini-g a.today{background:var(--blue);color:#fff}.mini-g a.dot:after{content:"";position:absolute;left:50%;bottom:1px;width:4px;height:4px;margin-left:-2px;border-radius:50%;background:var(--form)}
.side h3{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--ink2);font-weight:600;margin:18px 6px 6px}
.up{list-style:none;margin:0;padding:0}.up button,.up a.asap{width:100%;text-align:left;border:0;background:none;border-radius:8px;padding:7px 8px;cursor:pointer;display:flex;flex-direction:column;border-left:3px solid var(--form)}
.up button.manual{border-left-color:var(--manual)}.up button.klara{border-left-color:var(--klara)}.up button.followup{border-left-color:var(--follow)}.up button.asap,.up a.asap{border-left-color:var(--asap);color:var(--ink)}.up button:hover,.up a.asap:hover{background:var(--soft)}
.up .when{font-size:12px;color:var(--ink2)}.up .who{font-weight:500}
.side-actions{display:flex;flex-direction:column;align-items:flex-start;margin-top:14px}.link{border:0;background:none;color:var(--ink);padding:8px 6px;cursor:pointer;border-radius:6px}.link:hover{background:var(--soft)}
.legend{font-size:12px;color:var(--ink2);margin:12px 6px}.legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin:0 4px 0 8px;vertical-align:-1px}.legend i:first-child{margin-left:0}
.c-form{background:var(--form)}.c-manual{background:var(--manual)}.c-klara{background:var(--klara)}.c-followup{background:var(--follow)}.c-asap{background:var(--asap)}.c-block{background:repeating-linear-gradient(45deg,#e8eaed,#e8eaed 3px,#cfd3d7 3px,#cfd3d7 6px)}
.main{flex:1;min-width:0;display:flex;flex-direction:column;border-left:1px solid var(--line)}
.grid-head{display:grid;grid-template-columns:56px repeat(var(--n),1fr);border-bottom:1px solid var(--line);padding-right:var(--sb,0)}
.gutter-h{font-size:10px;color:var(--ink2);display:flex;align-items:flex-end;justify-content:center;padding-bottom:6px}
.dh{display:flex;flex-direction:column;align-items:center;padding:8px 0 6px;color:var(--ink)}.dh .dn{font-size:11px;font-weight:500;color:var(--ink2)}.dh .dd{font-size:24px;width:44px;height:44px;line-height:44px;text-align:center;border-radius:50%}
.dh:hover .dd{background:var(--soft)}.dh.today .dn{color:var(--blue)}.dh.today .dd{background:var(--blue);color:#fff}
.scroller{flex:1;overflow-y:auto;position:relative}
.grid{display:grid;grid-template-columns:56px repeat(var(--n),1fr);height:calc(24*var(--h));position:relative;background:linear-gradient(var(--line) 1px,transparent 1px) 0 -1px/100% var(--h)}
.gutter{position:relative;background:#fff}.gutter span{position:absolute;right:8px;transform:translateY(-50%);font-size:10px;color:var(--ink2)}
.col{position:relative;border-left:1px solid var(--line);background:rgba(241,243,244,.55);cursor:cell}
.col .work{position:absolute;left:0;right:0;background:#fff;pointer-events:none}
.col.today .work{background:#fbfdff}
.ev{position:absolute;z-index:2;border:0;border-radius:6px;background:var(--form);color:#fff;text-align:left;padding:3px 6px;overflow:hidden;cursor:pointer;box-shadow:0 0 0 1px #fff;display:flex;flex-direction:column;line-height:1.25}
.ev b{font-weight:600;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.ev span{font-size:11px;opacity:.95;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ev.short{flex-direction:row;gap:4px;align-items:center}.ev.manual{background:var(--manual)}.ev.klara{background:var(--klara)}.ev.followup{background:var(--follow)}.ev.asap{background:#fce8e6;color:var(--asap);border:2px solid var(--asap);font-weight:600}.ev.past{opacity:.55}.ev:hover{filter:brightness(1.07);box-shadow:0 0 0 1px #fff,0 2px 6px rgba(0,0,0,.25)}
.blk{position:absolute;left:0;right:0;z-index:1;border:0;border-radius:4px;background:repeating-linear-gradient(45deg,#eceff1,#eceff1 5px,#dde1e4 5px,#dde1e4 10px);text-align:left;padding:2px 6px;font-size:11px;color:var(--ink2);cursor:pointer;overflow:hidden}
.now{position:absolute;left:-1px;right:0;height:2px;background:var(--red);z-index:3;pointer-events:none}.now:before{content:"";position:absolute;left:-6px;top:-5px;width:12px;height:12px;border-radius:50%;background:var(--red)}
.agenda{overflow-y:auto;padding:8px 16px 96px}
.ad{display:flex;gap:12px;padding:10px 0;border-bottom:1px solid #f1f3f4}.ad-date{width:56px;flex:none;display:flex;flex-direction:column;align-items:center}
.ad-date .dn{font-size:11px;color:var(--ink2);font-weight:500}.ad-date .dd{font-size:22px;width:40px;height:40px;line-height:40px;text-align:center;border-radius:50%}.ad-date .dm{font-size:11px;color:var(--ink2)}
.ad.today .dn{color:var(--blue)}.ad.today .dd{background:var(--blue);color:#fff}
.ad-items{flex:1;display:flex;flex-direction:column;gap:6px;min-width:0;padding-top:6px}.ad-empty{margin:8px 0}
.ai{display:flex;gap:12px;align-items:flex-start;border:0;background:none;text-align:left;padding:8px 10px;border-radius:8px;cursor:pointer;width:100%}.ai:hover{background:var(--soft)}
.ai .t{width:96px;flex:none;font-size:13px}.ai .t small{display:block;color:var(--ink2);font-size:11px}
.ai .n{font-weight:500;min-width:0}.ai .n i{display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--form);margin-right:8px}.ai.manual .n i{background:var(--manual)}.ai.klara .n i{background:var(--klara)}.ai.followup .n i{background:var(--follow)}.ai.asap .n i{background:var(--asap)}.ai.asap{background:#fce8e6}.asapbar{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:8px 10px;padding:8px 10px;border-radius:10px;background:#fce8e6;color:var(--asap);font-size:14px}.asapbar button{border:1px solid var(--asap);background:#fff;color:var(--asap);border-radius:16px;padding:4px 10px;font:inherit;cursor:pointer}.btn.asapcall{background:var(--asap);border-color:var(--asap)}.asapbar .tick{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;margin-left:4px;border-radius:50%;background:var(--asap);color:#fff;font-size:11px;font-weight:700}.outcome{margin:12px 0;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:#f8f9fa}.outcome .oh{margin:0 0 8px;font-weight:600}.outcome .obtn{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}.outcome .obtn form{margin:0}.btn.won{background:#e6f4ea;border-color:#0b8043;color:#0b8043}.tries{margin:8px 0 0;color:var(--asap);font-weight:500}.move.fu summary{color:var(--follow)}.todobar{background:#e6f4ea;color:var(--follow)}.todobar button{border-color:var(--follow);color:var(--follow)}.fu-stage{color:var(--follow)}.ai .n small{display:block;color:var(--ink2);font-weight:400;margin-left:18px}
.ai.past{opacity:.6}.ai.blk-i{color:var(--ink2)}
.fab{display:none;position:fixed;right:18px;bottom:22px;width:58px;height:58px;border-radius:18px;border:0;background:#fff;color:var(--blue);font-size:32px;box-shadow:0 1px 3px rgba(60,64,67,.3),0 4px 8px 3px rgba(60,64,67,.15);z-index:20;cursor:pointer}
/* okienka */
.modal{position:fixed;inset:0;background:rgba(32,33,36,.45);display:flex;align-items:center;justify-content:center;z-index:50;padding:16px}.modal[hidden]{display:none}
.sheet{position:relative;background:#fff;border-radius:12px;box-shadow:0 24px 38px 3px rgba(0,0,0,.14),0 9px 46px 8px rgba(0,0,0,.12);width:100%;max-width:480px;max-height:92vh;overflow:auto;padding:22px 22px 18px}
.sheet h2{font-size:20px;font-weight:400;margin:0 34px 14px 0}.x{position:absolute;right:10px;top:10px;width:36px;height:36px;border-radius:50%;border:0;background:none;font-size:24px;color:var(--ink2);cursor:pointer}.x:hover{background:var(--soft)}
.ev-title{display:flex;gap:14px;align-items:flex-start;margin-right:30px}.ev-title h2{margin:0}.ev-title p{margin:4px 0 12px}.sq{flex:none;width:16px;height:16px;border-radius:4px;margin-top:6px}
.zoom{margin:4px 0 2px}.zl{word-break:break-all;margin:4px 0 8px}
.facts{list-style:none;padding:0;margin:10px 0;display:flex;flex-direction:column;gap:8px}.facts li{display:flex;gap:12px}.facts li span{width:20px;flex:none;text-align:center}
.move{margin:10px 0}.move summary{list-style:none;cursor:pointer}.move summary::-webkit-details-marker{display:none}.move .form{margin-top:12px}
.cancel{margin-top:6px}
.row2{display:grid;grid-template-columns:1fr 1fr;gap:10px}.row3{display:grid;grid-template-columns:1.3fr 1fr .8fr;gap:10px}
.actions{display:flex;justify-content:flex-end;gap:8px;margin-top:8px;flex-wrap:wrap}.actions form{display:inline}
.chk{display:flex;align-items:center;gap:8px;margin:2px 0 8px}.big{font-size:16px}
.chips{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}.chips form{display:inline}.chip{border:1px solid var(--line);background:#fff;border-radius:16px;padding:7px 12px;cursor:pointer}.chip:hover{background:#e8f0fe;border-color:#c6dafc}
.copy{width:100%;font:13px ui-monospace,monospace;padding:9px;border:1px solid var(--line);border-radius:6px}
.toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:#323232;color:#fff;border-radius:6px;padding:12px 18px;z-index:60;box-shadow:0 3px 8px rgba(0,0,0,.3);max-width:min(560px,92vw);transition:opacity .4s}
@media (max-width:1100px){.side{width:220px}.brand span{display:none}}
@media (max-width:860px){.side{display:none}.main{border-left:0}.fab{display:block}.top{padding:8px 10px;gap:4px;min-height:56px}.title{font-size:16px}.brand{margin-right:4px}.brand svg{width:30px;height:30px}
 .seg a{padding:7px 9px;font-size:13px}.zone span{display:none}.zone select{padding:7px 2px}.top>.btn{padding:6px 10px}}
@media (max-width:560px){.top{flex-wrap:wrap}.right{width:100%;justify-content:space-between;margin:2px 0 0}.title{flex:1}.grid-head,.grid{grid-template-columns:40px repeat(var(--n),1fr)}.dh .dd{font-size:18px;width:34px;height:34px;line-height:34px}
 .ev{padding:2px 3px}.ev b{font-size:11px}.ev span{display:none}.ev.short span{display:none}.row3{grid-template-columns:1fr 1fr}.row3 .fld:last-child{grid-column:span 2}.sheet{align-self:flex-end;border-radius:16px 16px 0 0;max-height:88vh}.modal{padding:0}}
CSS;
	}

	private static function js() {
		return <<<'JS'
(function(){
 if(!LJ.vset && window.innerWidth<760){ location.replace(LJ.list); return; }
 function $(s,r){return (r||document).querySelector(s);} function $$(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}
 function open(id,show){ var m=document.getElementById(id); if(!m) return; $$('.evd',m).forEach(function(x){x.hidden=true;}); if(show){var e=document.getElementById(show); if(e) e.hidden=false;} m.hidden=false; var f=$('input:not([type=hidden]):not([readonly])',m); if(f&&id==='m-new') setTimeout(function(){f.focus();},50); }
 function closeAll(){ $$('.modal').forEach(function(m){m.hidden=true;}); }
 document.addEventListener('click',function(e){
  var t=e.target.closest('[data-ev]'); if(t){ e.stopPropagation(); open('m-event','ev-'+t.getAttribute('data-ev')); return; }
  t=e.target.closest('[data-blk]'); if(t){ e.stopPropagation(); open('m-blk','blk-'+t.getAttribute('data-blk')); return; }
  t=e.target.closest('[data-open]'); if(t){ open(t.getAttribute('data-open')); return; }
  if(e.target.closest('[data-close]')){ closeAll(); return; }
  if(e.target.classList.contains('modal')){ closeAll(); return; }
  var c=e.target.closest('.col'); if(c && e.target===c || (c && e.target.classList.contains('work'))){
   var r=c.getBoundingClientRect(), y=e.clientY-r.top, min=Math.max(0,Math.min(23*60+30,Math.floor(y/LJ.hour*2)*30));
   var f=$('#m-new form'); f.querySelector('[name=date]').value=c.getAttribute('data-date');
   f.querySelector('[name=time]').value=('0'+Math.floor(min/60)).slice(-2)+':'+('0'+min%60).slice(-2);
   f.querySelector('[name=zone]').value=LJ.zc; open('m-new');
  }
 });
 document.addEventListener('keydown',function(e){ if(e.key==='Escape') closeAll(); });
 var sc=document.getElementById('scroller'); if(sc){ sc.scrollTop=LJ.scroll; var h=$('.grid-head'); if(h) h.style.setProperty('--sb',(sc.offsetWidth-sc.clientWidth)+'px'); }
 function nowLine(){
  $$('.now').forEach(function(n){n.remove();});
  var p={}; try{ new Intl.DateTimeFormat('en-CA',{timeZone:LJ.zone,year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date()).forEach(function(x){p[x.type]=x.value;}); }catch(err){ return; }
  var col=$('.col[data-date="'+p.year+'-'+p.month+'-'+p.day+'"]'); if(!col) return;
  var d=document.createElement('div'); d.className='now'; d.style.top=((+p.hour*60+ +p.minute)/60*LJ.hour)+'px'; col.appendChild(d);
 }
 nowLine(); setInterval(nowLine,60000);
 var auto=$('.modal[data-auto]'); if(auto) auto.hidden=false;
 if(LJ.open){ open('m-event','ev-'+LJ.open); }
 var t=document.getElementById('toast'); if(t){ setTimeout(function(){t.style.opacity=0;},5000); setTimeout(function(){t.remove();},5600); }
})();
JS;
	}
}
