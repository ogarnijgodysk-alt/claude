<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kalendarz rozmów: wolne godziny na stronie podziękowania, rezerwacje (najwyżej N osób na godzinę),
 * prośba „zadzwońcie jak najszybciej”, e-maile z potwierdzeniem i prywatny panel dla osoby, która dzwoni
 * (blokowanie godzin bez logowania do WordPressa).
 */
class Lejek_Calendar {

	const OPTION = 'lejek_calendar';
	const BLOCKS = 'lejek_cal_blocks';
	const TEAM   = 'lejek_cal_team';

	public static function init() {
		add_shortcode( 'lejek_booking', array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'lead_page_privacy' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'team_page' ), 1 );
		add_action( 'admin_post_lejek_cal_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_lejek_cal_team', array( __CLASS__, 'handle_team_link' ) );
		add_action( 'admin_post_lejek_cal_unblock', array( __CLASS__, 'handle_admin_unblock' ) );
	}

	/* ---------- Ustawienia ---------- */

	public static function defaults() {
		return array(
			'timezone'     => 'America/New_York',
			'days'         => array( 1, 2, 3, 4, 5, 6, 7 ),
			'first'        => '08:00',
			'last'         => '18:00',
			'step'         => 60,
			'duration'     => 60,
			'capacity'     => 2,
			'notice'       => 2,
			'window'       => 48,
			'asap'         => 1,
			'notify_email' => '',
			'host'         => 'Michael',
			'company'      => '',
		);
	}

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		$s = wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
		if ( '' === $s['company'] ) {
			$s['company'] = get_bloginfo( 'name' );
		}
		if ( '' === $s['notify_email'] ) {
			$s['notify_email'] = (string) Lejek_Settings::get( 'notify_email' );
		}
		return $s;
	}

	public static function tz() {
		$s = self::settings();
		try {
			return new DateTimeZone( $s['timezone'] );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'America/New_York' );
		}
	}

	private static function hm( $value ) {
		return preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', (string) $value ) ? (string) $value : null;
	}

	/* ---------- Wolne godziny ---------- */

	/** Wszystkie godziny startu w oknie rezerwacji (znaczniki czasu UTC), bez sprawdzania zajętości. */
	public static function candidates( $now = null ) {
		$s    = self::settings();
		$tz   = self::tz();
		$now  = null === $now ? time() : (int) $now;
		$min  = $now + (int) round( (float) $s['notice'] * HOUR_IN_SECONDS );
		$max  = $now + (int) $s['window'] * HOUR_IN_SECONDS;
		$day  = ( new DateTimeImmutable( '@' . $min ) )->setTimezone( $tz )->setTime( 0, 0 );
		$end  = ( new DateTimeImmutable( '@' . $max ) )->setTimezone( $tz )->setTime( 0, 0 );
		$f    = array_map( 'intval', explode( ':', self::hm( $s['first'] ) ? $s['first'] : '08:00' ) );
		$l    = array_map( 'intval', explode( ':', self::hm( $s['last'] ) ? $s['last'] : '18:00' ) );
		$step = max( 15, (int) $s['step'] );
		$out  = array();
		for ( $d = $day; $d <= $end; $d = $d->modify( '+1 day' ) ) {
			if ( ! in_array( (int) $d->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ) ) {
				continue;
			}
			$last = $d->setTime( $l[0], $l[1] );
			for ( $t = $d->setTime( $f[0], $f[1] ); $t <= $last; $t = $t->modify( '+' . $step . ' minutes' ) ) {
				$ts = $t->getTimestamp();
				if ( $ts >= $min && $ts <= $max ) {
					$out[] = $ts;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function blocks() {
		$b = get_option( self::BLOCKS, array() );
		return is_array( $b ) ? $b : array();
	}

	private static function save_blocks( array $blocks ) {
		$cut    = time() - DAY_IN_SECONDS;
		$blocks = array_values(
			array_filter(
				$blocks,
				function ( $b ) use ( $cut ) {
					return isset( $b['to'] ) && (int) $b['to'] > $cut;
				}
			)
		);
		update_option( self::BLOCKS, array_slice( $blocks, -500 ), false );
	}

	public static function is_blocked( $ts, $blocks = null ) {
		$s   = self::settings();
		$end = $ts + max( 15, (int) $s['duration'] ) * MINUTE_IN_SECONDS;
		foreach ( null === $blocks ? self::blocks() : $blocks as $b ) {
			if ( (int) $b['from'] < $end && (int) $b['to'] > $ts ) {
				return true;
			}
		}
		return false;
	}

	/** Ile osób jest zapisanych na każdą godzinę w zakresie: [ts => liczba]. */
	public static function counts( $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slot_start, COUNT(*) c FROM ' . Lejek_DB::bookings() . ' WHERE slot_start >= %s AND slot_start <= %s GROUP BY slot_start', gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ strtotime( $r->slot_start . ' UTC' ) ] = (int) $r->c;
		}
		return $out;
	}

	/** Wolne godziny dla klienta: [['t' => ts, 'left' => ile miejsc]]. */
	public static function open_slots( $now = null ) {
		$s      = self::settings();
		$cands  = self::candidates( $now );
		if ( ! $cands ) {
			return array();
		}
		$counts = self::counts( min( $cands ), max( $cands ) );
		$blocks = self::blocks();
		$out    = array();
		foreach ( $cands as $ts ) {
			$left = (int) $s['capacity'] - ( isset( $counts[ $ts ] ) ? $counts[ $ts ] : 0 );
			if ( $left > 0 && ! self::is_blocked( $ts, $blocks ) ) {
				$out[] = array(
					't'    => $ts,
					'left' => $left,
				);
			}
		}
		return $out;
	}

	/* ---------- Rezerwacja ---------- */

	/**
	 * Zapisuje leada na godzinę. Miejsca liczy baza (unikalny numer miejsca na godzinę), więc dwie osoby
	 * klikające naraz nie przekroczą limitu.
	 *
	 * @return true|WP_Error
	 */
	public static function book( $lead, $ts ) {
		global $wpdb;
		$s  = self::settings();
		$ts = (int) $ts;
		if ( $lead->spam ) {
			// Zgłoszenie od bota: nie zajmuje miejsca. Odpowiadamy jak przy zajętej godzinie, żeby nie zdradzać filtra.
			return new WP_Error( 'lejek_full', 'This time was just taken. Please pick another one.' );
		}
		if ( ! in_array( $ts, self::candidates(), true ) || self::is_blocked( $ts ) ) {
			return new WP_Error( 'lejek_slot', 'This time is no longer available. Please pick another one.' );
		}
		if ( $lead->booking_start && strtotime( $lead->booking_start . ' UTC' ) === $ts ) {
			return true;
		}
		if ( (int) $lead->booking_changes >= 5 ) {
			return new WP_Error( 'lejek_slot', 'You have changed your time several times already. Please reply to our text message and we will help.' );
		}
		$t      = Lejek_DB::bookings();
		$slot   = gmdate( 'Y-m-d H:i:s', $ts );
		$new_id = 0;
		for ( $seat = 1; $seat <= max( 1, (int) $s['capacity'] ); $seat++ ) {
			$ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (created_at, slot_start, seat, lead_id) VALUES (%s, %s, %d, %d)", current_time( 'mysql', true ), $slot, $seat, $lead->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $ok ) {
				$new_id = (int) $wpdb->insert_id;
				break;
			}
		}
		if ( ! $new_id ) {
			return new WP_Error( 'lejek_full', 'This time was just taken. Please pick another one.' );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE lead_id = %d AND id <> %d", $lead->id, $new_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		Lejek_Leads::update(
			$lead->id,
			array(
				'booking_start'   => $slot,
				'booking_changes' => (int) $lead->booking_changes + ( $lead->booking_start ? 1 : 0 ),
			)
		);
		$lead = Lejek_Leads::get( $lead->id );
		self::email_customer( $lead );
		self::email_team( $lead, 'booking' );
		if ( ! $lead->spam && 'publish' === get_post_status( $lead->form_id ) ) {
			Lejek_Leads::send( $lead, 'booking' );
		}
		return true;
	}

	/** Klient prosi o telefon od razu. Zapisujemy raz na 30 minut, żeby powtórne kliknięcia nie spamowały Michała. */
	public static function asap( $lead ) {
		if ( $lead->spam ) {
			return; // Bot: bez powiadomień i bez wpisu.
		}
		if ( $lead->asap_at && time() - strtotime( $lead->asap_at . ' UTC' ) < 30 * MINUTE_IN_SECONDS ) {
			return;
		}
		Lejek_Leads::update( $lead->id, array( 'asap_at' => current_time( 'mysql', true ) ) );
		$lead = Lejek_Leads::get( $lead->id );
		self::email_team( $lead, 'asap' );
		if ( ! $lead->spam && 'publish' === get_post_status( $lead->form_id ) ) {
			Lejek_Leads::send( $lead, 'asap' );
		}
	}

	public static function cancel( $lead_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Lejek_DB::bookings() . ' WHERE lead_id = %d', $lead_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		Lejek_Leads::update( $lead_id, array( 'booking_start' => null ) );
	}

	/** Termin spotkania leada w różnych formatach albo null. */
	public static function describe( $lead ) {
		if ( empty( $lead->booking_start ) ) {
			return null;
		}
		$s   = self::settings();
		$ts  = strtotime( $lead->booking_start . ' UTC' );
		$end = $ts + max( 15, (int) $s['duration'] ) * MINUTE_IN_SECONDS;
		$tz  = self::tz();
		$pl  = new DateTimeZone( 'Europe/Warsaw' );
		$abbr = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'T' );
		return array(
			'start_utc' => gmdate( 'Y-m-d\TH:i:s\Z', $ts ),
			'end_utc'   => gmdate( 'Y-m-d\TH:i:s\Z', $end ),
			'timezone'  => $tz->getName(),
			'label_et'  => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'D, M j, g:i A' ) . ' ' . ( preg_match( '/^[A-Z]{2,5}$/', $abbr ) ? $abbr : '' ),
			'label_pl'  => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $pl )->format( 'd.m H:i' ) . ' czasu PL',
			'long_en'   => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'l, F j \a\t g:i A' ) . ' (' . self::zone_name( $tz ) . ')',
		);
	}

	/** Nazwa strefy dla klienta, np. „Eastern Time”. */
	public static function zone_name( DateTimeZone $tz ) {
		$names = array(
			'America/New_York'    => 'Eastern Time',
			'America/Detroit'     => 'Eastern Time',
			'America/Chicago'     => 'Central Time',
			'America/Denver'      => 'Mountain Time',
			'America/Phoenix'     => 'Mountain Time (Arizona)',
			'America/Los_Angeles' => 'Pacific Time',
			'Europe/Warsaw'       => 'Polish time',
			'Europe/London'       => 'UK time',
		);
		$n = $tz->getName();
		return isset( $names[ $n ] ) ? $names[ $n ] : str_replace( '_', ' ', $n ) . ' time';
	}

	/* ---------- E-maile ---------- */

	private static function ics( $lead ) {
		$s    = self::settings();
		$b    = self::describe( $lead );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$esc  = function ( $v ) {
			return str_replace( array( '\\', ';', ',', "\r", "\n" ), array( '\\\\', '\\;', '\\,', '', '\\n' ), (string) $v );
		};
		$fmt  = function ( $iso ) {
			return gmdate( 'Ymd\THis\Z', strtotime( $iso ) );
		};
		return implode(
			"\r\n",
			array(
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Lejek//Booking//EN',
				'METHOD:PUBLISH',
				'BEGIN:VEVENT',
				'UID:lejek-' . (int) $lead->id . '-' . $fmt( $b['start_utc'] ) . '@' . $host,
				'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
				'DTSTART:' . $fmt( $b['start_utc'] ),
				'DTEND:' . $fmt( $b['end_utc'] ),
				'SUMMARY:' . $esc( 'Call with ' . $s['host'] . ' (' . $s['company'] . ')' ),
				'DESCRIPTION:' . $esc( $s['host'] . ' will call you at ' . $lead->phone . '.' ),
				'END:VEVENT',
				'END:VCALENDAR',
				'',
			)
		);
	}

	private static function change_link( $lead ) {
		$def = Lejek_Forms::def( $lead->form_id );
		if ( $def && $def['thankyou_page'] && get_permalink( $def['thankyou_page'] ) ) {
			return add_query_arg( 'lejek_lead', $lead->token, get_permalink( $def['thankyou_page'] ) );
		}
		return '';
	}

	public static function email_customer( $lead ) {
		if ( ! is_email( $lead->email ) || $lead->spam ) {
			return;
		}
		$s     = self::settings();
		$b     = self::describe( $lead );
		$first = $lead->first_name ? $lead->first_name : 'there';
		$link  = self::change_link( $lead );
		$body  = "Hi {$first},\n\n"
			. "You're booked for a call with {$s['host']} from {$s['company']}.\n\n"
			. "When: {$b['long_en']}\n"
			. "How: {$s['host']} will call you at {$lead->phone}. Please keep your phone nearby.\n\n"
			. ( $link ? "Need a different time? Pick a new one here: {$link}\n\n" : '' )
			. "Talk soon,\n{$s['company']}\n";
		$ics   = self::ics( $lead );
		$attach = function ( $mailer ) use ( $ics ) {
			$mailer->addStringAttachment( $ics, 'call.ics', 'base64', 'text/calendar' );
		};
		add_action( 'phpmailer_init', $attach );
		wp_mail( $lead->email, sprintf( 'Your call with %s is booked: %s', $s['company'], $b['label_et'] ), $body );
		remove_action( 'phpmailer_init', $attach );
	}

	public static function email_team( $lead, $kind ) {
		$s  = self::settings();
		$to = $s['notify_email'];
		if ( ! $to || $lead->spam ) {
			return;
		}
		$def     = Lejek_Forms::def( $lead->form_id );
		$answers = Lejek_Leads::answers( $lead );
		$name    = Lejek_Leads::full_name( $lead );
		$b       = self::describe( $lead );
		$lines   = array();
		if ( 'asap' === $kind ) {
			$subject = sprintf( '[ZADZWOŃ TERAZ] %s %s', $name, $lead->phone );
			$lines[] = 'Klient prosi o telefon jak najszybciej.';
		} else {
			$subject = sprintf( '[Spotkanie] %s – %s / %s', $name, $b['label_et'], $b['label_pl'] );
			$lines[] = 'Nowe spotkanie: ' . $b['label_et'] . ' (' . $b['label_pl'] . ')';
		}
		$lines[] = '';
		$lines[] = 'Imię i nazwisko: ' . $name;
		$lines[] = 'Telefon: ' . $lead->phone;
		$lines[] = 'E-mail: ' . $lead->email;
		$lines[] = '';
		foreach ( $def ? $def['questions'] : array() as $q ) {
			if ( ! $q['field'] && isset( $answers[ $q['id'] ] ) ) {
				$lines[] = $q['label'] . ': ' . $answers[ $q['id'] ];
			}
		}
		$lines[] = '';
		$lines[] = 'Lead w panelu: ' . admin_url( 'admin.php?page=lejek-leads&lead=' . (int) $lead->id );
		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/* ---------- Strona podziękowania z kalendarzem ---------- */

	/** Teksty widżetu dla klienta (po angielsku). */
	public static function client_labels() {
		$s = self::settings();
		return array(
			'title'      => 'Pick a time for your call',
			'subtitle'   => sprintf( '%s will call you. Times are shown in your time zone.', $s['host'] ),
			'asap'       => (bool) $s['asap'],
			'asap_label' => 'Call me as soon as possible',
			'host'       => $s['host'],
			'duration'   => (int) $s['duration'],
			'timezone'   => self::tz()->getName(),
		);
	}

	private static function lead_param() {
		$t = isset( $_GET['lejek_lead'] ) && is_string( $_GET['lejek_lead'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['lejek_lead'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return preg_match( '/^[a-f0-9]{32}$/', $t ) ? $t : '';
	}

	/** Strona z numerem leada w adresie: bez pamięci podręcznej, bez wyszukiwarek, bez nagłówka Referer. */
	public static function lead_page_privacy() {
		if ( ! self::lead_param() ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	public static function shortcode( $atts = array() ) {
		$atts = shortcode_atts( array( 'apply' => '' ), $atts );
		Lejek_Forms::enqueue();
		$cfg = array(
			'kind'      => 'booking',
			'api'       => esc_url_raw( rest_url( 'lejek/v1/' ) ),
			'labels'    => self::client_labels(),
			'apply_url' => self::apply_url( $atts['apply'] ),
		);
		$el  = 'lejek-booking-' . wp_rand( 1000, 9999 );
		return '<div class="lejek-form lejek-booking-page" id="' . esc_attr( $el ) . '" data-clarity-mask="true"></div>'
			. '<script type="application/json" data-lejek-for="' . esc_attr( $el ) . '">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
	}

	/**
	 * Adres ankiety dla kogoś, kto wszedł na stronę z kalendarzem bez ankiety.
	 * [lejek_booking apply="/adres-ankiety/"] albo sam: ankieta, która prowadzi na tę stronę,
	 * i strona, na której ta ankieta stoi (inaczej jej własny adres /?lejek_form=...).
	 */
	private static function apply_url( $given ) {
		$given = trim( (string) $given );
		if ( '' !== $given ) {
			if ( '/' === $given[0] && ( ! isset( $given[1] ) || '/' !== $given[1] ) ) {
				return esc_url_raw( home_url( $given ) );
			}
			$host = wp_parse_url( $given, PHP_URL_HOST );
			if ( $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return esc_url_raw( $given );
			}
		}
		$page_id = (int) get_queried_object_id();
		if ( ! $page_id ) {
			return '';
		}
		$forms = get_posts(
			array(
				'post_type'      => Lejek_Forms::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
			)
		);
		foreach ( $forms as $form ) {
			$def = Lejek_Forms::def( $form->ID );
			if ( ! $def || (int) $def['thankyou_page'] !== $page_id ) {
				continue;
			}
			global $wpdb;
			$pages = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ID <> %d AND post_content LIKE %s LIMIT 20", $page_id, '%' . $wpdb->esc_like( '[lejek_form' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids   = array_filter( array( (string) $form->ID, (string) $form->post_name ), 'strlen' );
			foreach ( (array) $pages as $p ) {
				if ( preg_match_all( '/\[lejek_form\s[^\]]*id\s*=\s*["\']?([^"\'\s\]]+)/i', $p->post_content, $m ) && array_intersect( $m[1], $ids ) ) {
					return esc_url_raw( get_permalink( $p->ID ) );
				}
			}
			return esc_url_raw( Lejek_Forms::public_url( $form ) );
		}
		return '';
	}

	public static function routes() {
		register_rest_route(
			'lejek/v1',
			'/booking/slots',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_slots' ),
				'permission_callback' => '__return_true',
			)
		);
		foreach ( array( 'book', 'asap' ) as $r ) {
			register_rest_route(
				'lejek/v1',
				'/booking/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_' . $r ),
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/** Lead z numeru (tokenu), który wysłał ankietę i nie jest botem. */
	private static function lead_from( $token ) {
		$lead = Lejek_Leads::get_by_token( is_string( $token ) ? strtolower( $token ) : '' );
		return ( $lead && 'complete' === $lead->status ) ? $lead : null;
	}

	private static function lead_out( $lead ) {
		$def    = Lejek_Forms::def( $lead->form_id );
		$digits = preg_replace( '/\D/', '', $lead->phone );
		return array(
			'first_name' => $lead->first_name,
			'phone_hint' => $digits ? '•••• ' . substr( $digits, -4 ) : '',
			'booked'     => self::describe( $lead ),
			'asap'       => (bool) $lead->asap_at,
			// Szkic ankiety (podgląd): bez zdarzeń piksela, żeby testy nie trafiały do Meta.
			'events'     => $def && 'publish' === get_post_status( $lead->form_id ) ? $def['events'] : null,
		);
	}

	public static function rest_slots( WP_REST_Request $req ) {
		if ( Lejek_Security::over_limit( 'booking_slots', 120, HOUR_IN_SECONDS ) ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => 'Too many attempts. Please try again in a few minutes.',
				),
				429
			);
		}
		$lead = self::lead_from( $req->get_param( 'token' ) );
		if ( ! $lead ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => 'We could not find your application. Please fill out the form first.',
				),
				404
			);
		}
		return Lejek_Forms::out(
			array(
				'ok'    => true,
				'lead'  => self::lead_out( $lead ),
				'slots' => self::open_slots(),
			)
		);
	}

	public static function rest_book( WP_REST_Request $req ) {
		if ( Lejek_Security::over_limit( 'booking_book', 20, HOUR_IN_SECONDS ) ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => 'Too many attempts. Please try again in a few minutes.',
				),
				429
			);
		}
		$p    = $req->get_json_params();
		$p    = is_array( $p ) ? $p : array();
		$lead = self::lead_from( isset( $p['token'] ) ? $p['token'] : '' );
		if ( ! $lead ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => 'We could not find your application. Please fill out the form first.',
				),
				404
			);
		}
		$r = self::book( $lead, isset( $p['start'] ) && is_numeric( $p['start'] ) ? (int) $p['start'] : 0 );
		if ( is_wp_error( $r ) ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => $r->get_error_message(),
					'slots'   => self::open_slots(),
				),
				409
			);
		}
		return Lejek_Forms::out(
			array(
				'ok'   => true,
				'lead' => self::lead_out( Lejek_Leads::get( $lead->id ) ),
			)
		);
	}

	public static function rest_asap( WP_REST_Request $req ) {
		if ( Lejek_Security::over_limit( 'booking_asap', 10, HOUR_IN_SECONDS ) ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => 'Too many attempts. Please try again in a few minutes.',
				),
				429
			);
		}
		$p    = $req->get_json_params();
		$p    = is_array( $p ) ? $p : array();
		$lead = self::lead_from( isset( $p['token'] ) ? $p['token'] : '' );
		if ( ! $lead || ! self::settings()['asap'] ) {
			return Lejek_Forms::out(
				array(
					'ok'      => false,
					'message' => 'We could not find your application. Please fill out the form first.',
				),
				404
			);
		}
		self::asap( $lead );
		return Lejek_Forms::out(
			array(
				'ok'   => true,
				'lead' => self::lead_out( Lejek_Leads::get( $lead->id ) ),
			)
		);
	}

	/* ---------- Prywatny panel osoby, która dzwoni (bez logowania) ---------- */

	public static function team_url( $token ) {
		return add_query_arg( 'lejek_team', $token, home_url( '/' ) );
	}

	private static function team_ok( $token ) {
		$t = get_option( self::TEAM, array() );
		return is_array( $t ) && ! empty( $t['hash'] ) && is_string( $token ) && preg_match( '/^[a-f0-9]{40}$/', $token ) && hash_equals( $t['hash'], hash( 'sha256', $token ) );
	}

	public static function team_page() {
		if ( ! isset( $_GET['lejek_team'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$token = is_string( $_GET['lejek_team'] ) ? sanitize_text_field( wp_unslash( $_GET['lejek_team'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		if ( Lejek_Security::over_limit( 'team_fail', 30, HOUR_IN_SECONDS ) && ! self::team_ok( $token ) ) {
			wp_die( 'Za dużo prób. Spróbuj za godzinę.', '', array( 'response' => 429 ) );
		}
		if ( ! self::team_ok( $token ) ) {
			wp_die( 'Ten link jest nieaktualny. Poproś o nowy link do kalendarza.', '', array( 'response' => 403 ) );
		}
		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( Lejek_Security::over_limit( 'team_act', 300, HOUR_IN_SECONDS ) ) {
				wp_die( 'Za dużo zmian w krótkim czasie. Spróbuj za kilka minut.', '', array( 'response' => 429 ) );
			}
			self::team_action( $token );
			wp_safe_redirect( self::team_url( $token ) );
			exit;
		}
		self::render_team( $token );
		exit;
	}

	/** Akcje z panelu: zablokuj/odblokuj godzinę lub dzień, dodaj zajęty czas, odwołaj rozmowę. */
	private static function team_action( $token ) {
		// phpcs:disable WordPress.Security.NonceVerification -- autoryzacja: tajny link (token) sprawdzony wyżej, wysyłany w adresie formularza.
		$act = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$tz  = self::tz();
		$s   = self::settings();
		$blk = self::blocks();
		$who = 'panel kalendarza';
		if ( 'block' === $act || 'unblock' === $act ) {
			$ts = isset( $_POST['ts'] ) ? absint( $_POST['ts'] ) : 0;
			if ( ! $ts ) {
				return;
			}
			$to = $ts + max( 15, (int) $s['step'] ) * MINUTE_IN_SECONDS;
			if ( 'block' === $act ) {
				$blk[] = array(
					'id'   => substr( md5( wp_rand() . $ts ), 0, 10 ),
					'from' => $ts,
					'to'   => $to,
					'note' => '',
				);
			} else {
				$blk = array_values(
					array_filter(
						$blk,
						function ( $b ) use ( $ts, $to ) {
							return ! ( (int) $b['from'] < $to && (int) $b['to'] > $ts );
						}
					)
				);
			}
			self::save_blocks( $blk );
		} elseif ( 'block_day' === $act || 'unblock_day' === $act ) {
			$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				return;
			}
			$from = ( new DateTimeImmutable( $date . ' 00:00', $tz ) )->getTimestamp();
			$to   = ( new DateTimeImmutable( $date . ' 00:00', $tz ) )->modify( '+1 day' )->getTimestamp();
			$blk  = array_values(
				array_filter(
					$blk,
					function ( $b ) use ( $from, $to ) {
						return ! ( (int) $b['from'] >= $from && (int) $b['to'] <= $to );
					}
				)
			);
			if ( 'block_day' === $act ) {
				$blk[] = array(
					'id'   => substr( md5( wp_rand() . $from ), 0, 10 ),
					'from' => $from,
					'to'   => $to,
					'note' => 'cały dzień',
				);
			}
			self::save_blocks( $blk );
			Lejek_Agent::log( 'block_day' === $act ? 'Zablokowano dzień' : 'Odblokowano dzień', $date, $who );
		} elseif ( 'busy' === $act ) {
			$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$f    = self::hm( isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '' );
			$t    = self::hm( isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '' );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! $f || ! $t ) {
				return;
			}
			$from = ( new DateTimeImmutable( $date . ' ' . $f, $tz ) )->getTimestamp();
			$to   = ( new DateTimeImmutable( $date . ' ' . $t, $tz ) )->getTimestamp();
			if ( $to <= $from || $to - $from > 14 * DAY_IN_SECONDS ) {
				return;
			}
			$blk[] = array(
				'id'   => substr( md5( wp_rand() . $from ), 0, 10 ),
				'from' => $from,
				'to'   => $to,
				'note' => mb_substr( sanitize_text_field( wp_unslash( isset( $_POST['note'] ) ? $_POST['note'] : '' ) ), 0, 80 ),
			);
			self::save_blocks( $blk );
			Lejek_Agent::log( 'Dodano zajęty czas', $date . ' ' . $f . '–' . $t, $who );
		} elseif ( 'remove' === $act ) {
			$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			$blk = array_values(
				array_filter(
					$blk,
					function ( $b ) use ( $id ) {
						return $b['id'] !== $id;
					}
				)
			);
			self::save_blocks( $blk );
		} elseif ( 'cancel' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			if ( $lead && $lead->booking_start ) {
				self::cancel( $lead->id );
				Lejek_Agent::log( 'Odwołano rozmowę', 'lead #' . (int) $lead->id, $who );
			}
		}
		// phpcs:enable
	}

	/** Nadchodzące rozmowy i prośby o telefon (do panelu i dla administratora). */
	public static function upcoming( $days = 14 ) {
		global $wpdb;
		$t = Lejek_DB::leads();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$booked = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE booking_start IS NOT NULL AND booking_start >= %s AND booking_start <= %s ORDER BY booking_start", gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) ) );
		$asap   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE asap_at IS NOT NULL AND asap_at >= %s ORDER BY asap_at DESC", gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
		return array(
			'booked' => $booked,
			'asap'   => $asap,
		);
	}

	private static function render_team( $token ) {
		$s      = self::settings();
		$tz     = self::tz();
		$up     = self::upcoming( 14 );
		$blocks = self::blocks();
		$url    = self::team_url( $token );
		$days   = array();
		$start  = ( new DateTimeImmutable( 'now', $tz ) )->setTime( 0, 0 );
		$f      = array_map( 'intval', explode( ':', $s['first'] ) );
		$l      = array_map( 'intval', explode( ':', $s['last'] ) );
		$cands  = array();
		for ( $i = 0; $i < 14; $i++ ) {
			$d     = $start->modify( '+' . $i . ' day' );
			$slots = array();
			for ( $t = $d->setTime( $f[0], $f[1] ); $t <= $d->setTime( $l[0], $l[1] ); $t = $t->modify( '+' . max( 15, (int) $s['step'] ) . ' minutes' ) ) {
				$slots[] = $t->getTimestamp();
			}
			$cands = array_merge( $cands, $slots );
			$days[] = array( $d, $slots, in_array( (int) $d->format( 'N' ), array_map( 'intval', $s['days'] ), true ) );
		}
		$counts = $cands ? self::counts( min( $cands ), max( $cands ) ) : array();
		$post   = function ( $fields, $label, $class = '' ) use ( $url ) {
			$h = '<form method="post" action="' . esc_url( $url ) . '" class="inl">';
			foreach ( $fields as $k => $v ) {
				$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
			}
			return $h . '<button type="submit" class="' . esc_attr( $class ) . '">' . $label . '</button></form>';
		};
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Kalendarz rozmów</title>
<style>
body{margin:0;font:15px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f6f7fb;color:#0f172a}
main{max-width:980px;margin:0 auto;padding:20px 16px 60px}h1{font-size:22px;margin:4px 0 16px}h2{font-size:17px;margin:28px 0 10px}
.card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin:10px 0}
.muted{color:#64748b;font-size:13px}.row{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.inl{display:inline}button{font:inherit;border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:6px 10px;cursor:pointer}
button.free{border-color:#86efac;background:#f0fdf4}button.part{border-color:#fde68a;background:#fffbeb}button.full{border-color:#fca5a5;background:#fef2f2}
button.blocked{background:#e2e8f0;color:#64748b;text-decoration:line-through}button.danger{color:#b42318}
.day{display:flex;gap:12px;align-items:flex-start;border-top:1px solid #eef2f7;padding:10px 0}.day:first-child{border-top:0}
.day b{display:block;min-width:120px}.off{opacity:.55}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:8px 6px;border-top:1px solid #eef2f7;vertical-align:top}
a{color:#2563eb}input{font:inherit;padding:5px 8px;border:1px solid #cbd5e1;border-radius:8px}
</style></head><body><main>
<h1>Kalendarz rozmów – <?php echo esc_html( $s['company'] ); ?></h1>
<p class="muted">Godziny w strefie <?php echo esc_html( $tz->getName() ); ?> (w nawiasie czas polski). Kliknij godzinę, żeby ją zablokować albo odblokować. Ten link jest tajny – nie przesyłaj go dalej.</p>

<h2>Prośby o telefon od razu (ostatnie 3 dni)</h2>
<div class="card">
<?php if ( ! $up['asap'] ) : ?><p class="muted">Brak.</p><?php endif; ?>
<table><?php foreach ( $up['asap'] as $a ) : ?>
<tr><td><?php echo esc_html( wp_date( 'D d.m H:i', strtotime( $a->asap_at . ' UTC' ), $tz ) ); ?></td><td><strong><?php echo esc_html( Lejek_Leads::full_name( $a ) ); ?></strong><br><span class="muted"><?php echo esc_html( $a->email ); ?></span></td><td><a href="tel:<?php echo esc_attr( $a->phone ); ?>"><?php echo esc_html( $a->phone ); ?></a></td></tr>
<?php endforeach; ?></table>
</div>

<h2>Umówione rozmowy</h2>
<div class="card">
<?php if ( ! $up['booked'] ) : ?><p class="muted">Brak umówionych rozmów.</p><?php endif; ?>
<table><?php foreach ( $up['booked'] as $b ) : $d = self::describe( $b ); ?>
<tr><td><strong><?php echo esc_html( $d['label_et'] ); ?></strong><br><span class="muted"><?php echo esc_html( $d['label_pl'] ); ?></span></td>
<td><strong><?php echo esc_html( Lejek_Leads::full_name( $b ) ); ?></strong><br><span class="muted"><?php echo esc_html( $b->email ); ?></span></td>
<td><a href="tel:<?php echo esc_attr( $b->phone ); ?>"><?php echo esc_html( $b->phone ); ?></a></td>
<td><?php echo $post( array( 'act' => 'cancel', 'lead' => $b->id ), 'Odwołaj', 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
<?php endforeach; ?></table>
</div>

<h2>Dostępność (14 dni)</h2>
<div class="card">
<?php foreach ( $days as $day ) : list( $d, $slots, $on ) = $day; $date = $d->format( 'Y-m-d' ); $day_blocked = true; ?>
<div class="day<?php echo $on ? '' : ' off'; ?>"><b><?php echo esc_html( wp_date( 'D d.m', $d->getTimestamp(), $tz ) ); ?><?php echo $on ? '' : '<br><span class="muted">dzień wyłączony</span>'; ?></b><div class="row">
<?php foreach ( $slots as $ts ) :
	$n       = isset( $counts[ $ts ] ) ? $counts[ $ts ] : 0;
	$blocked = self::is_blocked( $ts, $blocks );
	$day_blocked = $day_blocked && $blocked;
	$class   = $blocked ? 'blocked' : ( $n >= (int) $s['capacity'] ? 'full' : ( $n ? 'part' : 'free' ) );
	$label   = esc_html( wp_date( 'H:i', $ts, $tz ) ) . ( $n ? ' · ' . (int) $n . '/' . (int) $s['capacity'] : '' );
	echo $post( array( 'act' => $blocked ? 'unblock' : 'block', 'ts' => $ts ), $label, $class ); // phpcs:ignore WordPress.Security.EscapeOutput
endforeach; ?>
<?php echo $post( array( 'act' => $day_blocked ? 'unblock_day' : 'block_day', 'date' => $date ), $day_blocked ? 'Odblokuj dzień' : 'Zablokuj cały dzień' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
</div></div>
<?php endforeach; ?>
</div>

<h2>Dodaj zajęty czas</h2>
<div class="card"><form method="post" action="<?php echo esc_url( $url ); ?>" class="row">
<input type="hidden" name="act" value="busy">
<input type="date" name="date" required> od <input type="time" name="from" required> do <input type="time" name="to" required>
<input type="text" name="note" placeholder="np. dentysta" maxlength="80">
<button type="submit">Zapisz</button></form>
<?php
$custom = array_filter(
	$blocks,
	function ( $b ) {
		return '' !== $b['note'];
	}
);
?>
<?php if ( $custom ) : ?><table><?php foreach ( $custom as $b ) : ?>
<tr><td><?php echo esc_html( wp_date( 'D d.m H:i', (int) $b['from'], $tz ) . ' – ' . wp_date( 'D d.m H:i', (int) $b['to'], $tz ) ); ?></td><td><?php echo esc_html( $b['note'] ); ?></td><td><?php echo $post( array( 'act' => 'remove', 'id' => $b['id'] ), 'Usuń', 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
<?php endforeach; ?></table><?php endif; ?>
</div>
</main></body></html>
		<?php
	}

	/* ---------- Panel administratora: Lejek → Kalendarz ---------- */

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lejek_cal_save' );
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- każde pole sprawdzane niżej.
		$s    = self::settings();
		$days = array();
		foreach ( isset( $in['days'] ) && is_array( $in['days'] ) ? $in['days'] : array() as $d ) {
			if ( (int) $d >= 1 && (int) $d <= 7 ) {
				$days[] = (int) $d;
			}
		}
		$tz = isset( $in['timezone'] ) ? sanitize_text_field( $in['timezone'] ) : $s['timezone'];
		$new = array(
			'timezone'     => in_array( $tz, timezone_identifiers_list(), true ) ? $tz : $s['timezone'],
			'days'         => $days,
			'first'        => self::hm( isset( $in['first'] ) ? $in['first'] : '' ) ? $in['first'] : $s['first'],
			'last'         => self::hm( isset( $in['last'] ) ? $in['last'] : '' ) ? $in['last'] : $s['last'],
			'step'         => in_array( (int) ( isset( $in['step'] ) ? $in['step'] : 0 ), array( 15, 30, 45, 60, 90, 120 ), true ) ? (int) $in['step'] : $s['step'],
			'duration'     => in_array( (int) ( isset( $in['duration'] ) ? $in['duration'] : 0 ), array( 15, 30, 45, 60, 90, 120 ), true ) ? (int) $in['duration'] : $s['duration'],
			'capacity'     => max( 1, min( 20, (int) ( isset( $in['capacity'] ) ? $in['capacity'] : 1 ) ) ),
			'notice'       => max( 0, min( 72, (float) ( isset( $in['notice'] ) ? $in['notice'] : 2 ) ) ),
			'window'       => max( 1, min( 720, (int) ( isset( $in['window'] ) ? $in['window'] : 48 ) ) ),
			'asap'         => empty( $in['asap'] ) ? 0 : 1,
			'notify_email' => isset( $in['notify_email'] ) && is_email( trim( $in['notify_email'] ) ) ? sanitize_email( $in['notify_email'] ) : '',
			'host'         => mb_substr( sanitize_text_field( isset( $in['host'] ) ? $in['host'] : '' ), 0, 60 ),
			'company'      => mb_substr( sanitize_text_field( isset( $in['company'] ) ? $in['company'] : '' ), 0, 80 ),
		);
		if ( $new['last'] < $new['first'] ) {
			$new['last'] = $new['first'];
		}
		update_option( self::OPTION, $new, false );
		Lejek_Agent::log( 'Zmieniono ustawienia kalendarza', '', wp_get_current_user()->user_login );
		Lejek_Admin::flash( 'Zapisano ustawienia kalendarza.' );
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-calendar' ) );
		exit;
	}

	public static function handle_team_link() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lejek_cal_team' );
		if ( ! empty( $_POST['revoke'] ) ) {
			delete_option( self::TEAM );
			Lejek_Agent::log( 'Wyłączono link do kalendarza', '', wp_get_current_user()->user_login );
			Lejek_Admin::flash( 'Link do kalendarza przestał działać.' );
		} else {
			$token = bin2hex( random_bytes( 20 ) );
			update_option(
				self::TEAM,
				array(
					'hash'    => hash( 'sha256', $token ),
					'created' => time(),
				),
				false
			);
			set_transient( 'lejek_team_link_' . get_current_user_id(), Lejek_Crypto::encrypt( $token ), 10 * MINUTE_IN_SECONDS );
			Lejek_Agent::log( 'Utworzono link do kalendarza', '', wp_get_current_user()->user_login );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-calendar' ) );
		exit;
	}

	public static function handle_admin_unblock() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lejek_cal_unblock' );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		self::save_blocks(
			array_values(
				array_filter(
					self::blocks(),
					function ( $b ) use ( $id ) {
						return $b['id'] !== $id;
					}
				)
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-calendar' ) );
		exit;
	}

	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::settings();
		$team  = get_option( self::TEAM, array() );
		$fresh = get_transient( 'lejek_team_link_' . get_current_user_id() );
		if ( $fresh ) {
			delete_transient( 'lejek_team_link_' . get_current_user_id() );
			$fresh = Lejek_Crypto::decrypt( $fresh );
		}
		$up    = self::upcoming( 14 );
		$post  = esc_url( admin_url( 'admin-post.php' ) );
		$names = array( 1 => 'pon', 2 => 'wt', 3 => 'śr', 4 => 'czw', 5 => 'pt', 6 => 'sob', 7 => 'ndz' );
		$tz    = self::tz();
		?>
		<div class="wrap lejek-wrap">
			<h1>Kalendarz rozmów</h1>
			<?php Lejek_Admin::render_flash(); ?>
			<div class="lejek-cols">
				<div class="lejek-card">
					<h2>Godziny</h2>
					<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
						<input type="hidden" name="action" value="lejek_cal_save">
						<?php wp_nonce_field( 'lejek_cal_save' ); ?>
						<p><label>Strefa czasowa <input type="text" name="timezone" value="<?php echo esc_attr( $s['timezone'] ); ?>" class="regular-text"></label><br><span class="description">Np. America/New_York (czas wschodni USA, z automatyczną zmianą czasu).</span></p>
						<p>Dni: <?php foreach ( $names as $n => $label ) : ?><label style="margin-right:8px"><input type="checkbox" name="days[]" value="<?php echo (int) $n; ?>" <?php checked( in_array( $n, array_map( 'intval', $s['days'] ), true ) ); ?>> <?php echo esc_html( $label ); ?></label><?php endforeach; ?></p>
						<p><label>Pierwsza rozmowa o <input type="time" name="first" value="<?php echo esc_attr( $s['first'] ); ?>"></label>
							<label>ostatnia zaczyna się o <input type="time" name="last" value="<?php echo esc_attr( $s['last'] ); ?>"></label></p>
						<p><label>Co ile minut <select name="step"><?php foreach ( array( 15, 30, 45, 60, 90, 120 ) as $v ) : ?><option <?php selected( (int) $s['step'], $v ); ?>><?php echo (int) $v; ?></option><?php endforeach; ?></select></label>
							<label>Długość rozmowy <select name="duration"><?php foreach ( array( 15, 30, 45, 60, 90, 120 ) as $v ) : ?><option <?php selected( (int) $s['duration'], $v ); ?>><?php echo (int) $v; ?></option><?php endforeach; ?></select> min</label></p>
						<p><label>Ile osób na jedną godzinę <input type="number" name="capacity" min="1" max="20" value="<?php echo (int) $s['capacity']; ?>" class="small-text"></label></p>
						<p><label>Najwcześniej za <input type="number" name="notice" min="0" max="72" step="0.5" value="<?php echo esc_attr( $s['notice'] ); ?>" class="small-text"> godz.</label>
							<label>najdalej <input type="number" name="window" min="1" max="720" value="<?php echo (int) $s['window']; ?>" class="small-text"> godz. do przodu</label></p>
						<p><label><input type="checkbox" name="asap" value="1" <?php checked( (bool) $s['asap'] ); ?>> Przycisk „Call me as soon as possible”</label></p>
						<p><label>Kto dzwoni (widzi klient) <input type="text" name="host" value="<?php echo esc_attr( $s['host'] ); ?>"></label>
							<label>Firma <input type="text" name="company" value="<?php echo esc_attr( $s['company'] ); ?>"></label></p>
						<p><label>E-mail z powiadomieniami o rozmowach <input type="email" name="notify_email" value="<?php echo esc_attr( $s['notify_email'] ); ?>" class="regular-text"></label></p>
						<?php submit_button( 'Zapisz', 'primary', 'submit', false ); ?>
					</form>
				</div>
				<div class="lejek-card">
					<h2>Link dla osoby, która dzwoni</h2>
					<p>Pod tym linkiem widać umówione rozmowy i prośby o telefon, a godziny i dni można blokować jednym kliknięciem. Bez logowania do WordPressa – traktuj link jak hasło.</p>
					<?php if ( $fresh ) : ?>
						<div class="lejek-token"><p><strong>Nowy link</strong> (pokazujemy go tylko raz):</p>
							<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( self::team_url( $fresh ) ); ?>" onclick="this.select()"></p></div>
					<?php endif; ?>
					<p><?php echo ! empty( $team['hash'] ) ? '<span class="lejek-ok">✓ Link aktywny</span> od ' . esc_html( wp_date( 'j M Y, H:i', (int) $team['created'] ) ) : '<span class="lejek-muted">Link nie jest utworzony.</span>'; ?></p>
					<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>" class="lejek-actions">
						<input type="hidden" name="action" value="lejek_cal_team">
						<?php wp_nonce_field( 'lejek_cal_team' ); ?>
						<button type="submit" class="button button-primary" <?php echo ! empty( $team['hash'] ) ? 'onclick="return confirm(\'Utworzyć nowy link? Stary przestanie działać.\');"' : ''; ?>><?php echo ! empty( $team['hash'] ) ? 'Utwórz nowy link' : 'Utwórz link'; ?></button>
						<?php if ( ! empty( $team['hash'] ) ) : ?>
							<button type="submit" name="revoke" value="1" class="button button-link-delete">Wyłącz link</button>
						<?php endif; ?>
					</form>
					<h2>Najbliższe rozmowy</h2>
					<?php if ( ! $up['booked'] ) : ?><p class="lejek-muted">Brak.</p><?php endif; ?>
					<ul>
						<?php foreach ( $up['booked'] as $b ) : $d = self::describe( $b ); ?>
							<li><strong><?php echo esc_html( $d['label_et'] ); ?></strong> (<?php echo esc_html( $d['label_pl'] ); ?>) – <a href="<?php echo esc_url( admin_url( 'admin.php?page=lejek-leads&lead=' . (int) $b->id ) ); ?>"><?php echo esc_html( Lejek_Leads::full_name( $b ) ); ?></a>, <?php echo esc_html( $b->phone ); ?></li>
						<?php endforeach; ?>
					</ul>
					<h2>Zablokowany czas</h2>
					<?php $blocks = self::blocks(); ?>
					<?php if ( ! $blocks ) : ?><p class="lejek-muted">Brak.</p><?php endif; ?>
					<?php foreach ( $blocks as $b ) : ?>
						<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
							<input type="hidden" name="action" value="lejek_cal_unblock">
							<input type="hidden" name="id" value="<?php echo esc_attr( $b['id'] ); ?>">
							<?php wp_nonce_field( 'lejek_cal_unblock' ); ?>
							<?php echo esc_html( wp_date( 'D d.m H:i', (int) $b['from'], $tz ) . ' – ' . wp_date( 'D d.m H:i', (int) $b['to'], $tz ) . ( $b['note'] ? ' (' . $b['note'] . ')' : '' ) ); ?>
							<button type="submit" class="button-link">odblokuj</button>
						</form>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
