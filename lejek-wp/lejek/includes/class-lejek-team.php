<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kalendarz osoby, która dzwoni (Michał).
 *
 * - Wszystkie spotkania: z ankiety (klient sam wybrał godzinę) i dodane ręcznie przez Michała.
 * - Dodawanie, przekładanie i odwoływanie: z panelu (tajny link, bez logowania) i z Telegrama.
 * - Sprawdzanie miejsc: ta sama pojemność co dla klientów (ile osób na godzinę) i zablokowany czas;
 *   gdy brak miejsca – propozycje najbliższych wolnych godzin.
 * - Godziny w dowolnej strefie z dopiskiem (PL, ET, CT, MT, PT, UK…) – Lejek przelicza.
 * - Link Zoom do każdego spotkania (scenariusz Make z połączeniem Zoom właściciela) – widzi go tylko Michał.
 * - Klient NIE dostaje SMS ani e-maila, gdy Michał sam umawia lub przekłada spotkanie.
 */
class Lejek_Team {

	const OPTION = 'lejek_team_cfg';

	const DAYS = array(
		1 => 'pon',
		2 => 'wt',
		3 => 'śr',
		4 => 'czw',
		5 => 'pt',
		6 => 'sob',
		7 => 'nd',
	);

	/** Strefy do wyboru w panelu i na przyciskach bota (kod => strefa IANA). */
	const ZONES = array(
		'PL'  => 'Europe/Warsaw',
		'ET'  => 'America/New_York',
		'CT'  => 'America/Chicago',
		'MT'  => 'America/Denver',
		'AZ'  => 'America/Phoenix',
		'PT'  => 'America/Los_Angeles',
		'UK'  => 'Europe/London',
		'UTC' => 'UTC',
	);

	public static function init() {
		add_action( 'lejek_zoom_retry', array( __CLASS__, 'zoom_retry' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Co 10 minut: pytanie do Michała po zakończonych spotkaniach („jak poszło – follow-up?”).
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( 'lejek_after_meetings', array( __CLASS__, 'after_meetings' ) );
		add_action(
			'init',
			function () {
				if ( ! wp_next_scheduled( 'lejek_after_meetings' ) ) {
					wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'lejek_10min', 'lejek_after_meetings' );
				}
			}
		);
	}

	public static function cron_schedules( $s ) {
		$s['lejek_10min'] = array(
			'interval' => 10 * MINUTE_IN_SECONDS,
			'display'  => 'Lejek – co 10 minut',
		);
		return $s;
	}

	/**
	 * Spotkania zakończone w ostatnich 3 godzinach, o które jeszcze nie pytaliśmy: Telegram „Jak poszło? Follow-up?”.
	 * Pomija wpisy bez telefonu i e-maila (np. „Trening”).
	 */
	public static function after_meetings() {
		global $wpdb;
		if ( ! Lejek_Telegram::ready() ) {
			return;
		}
		$t    = Lejek_DB::leads();
		$dur  = self::duration();
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND booking_start IS NOT NULL AND booking_start >= %s AND booking_start <= %s AND ( fu_asked_at IS NULL OR fu_asked_at < booking_start ) AND ( phone <> '' OR email <> '' ) ORDER BY booking_start LIMIT 10", gmdate( 'Y-m-d H:i:s', time() - 3 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - $dur - 5 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $l ) {
			Lejek_Leads::update( $l->id, array( 'fu_asked_at' => current_time( 'mysql', true ) ) );
			Lejek_Telegram::ask_next_step( Lejek_Leads::get( $l->id ), 'meeting' );
		}
	}

	/** Lead przechodzi do dopinania (follow-up po ofercie), na razie bez terminu. */
	public static function mark_followup( $lead, $who = 'Michał' ) {
		if ( ! $lead || $lead->spam ) {
			return new WP_Error( 'lead', 'Nie ma takiej osoby.' );
		}
		Lejek_Leads::update( $lead->id, array( 'kind' => 'followup' ) );
		Lejek_Agent::log( 'Dopinanie (follow-up)', Lejek_Leads::full_name( $lead ), $who );
		return Lejek_Leads::get( $lead->id );
	}

	/**
	 * Osoby w dopinaniu bez przyszłego terminu (do umówienia follow-upu).
	 *
	 * @return object[]
	 */
	public static function followup_open( $days = 45 ) {
		global $wpdb;
		$t = Lejek_DB::leads();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND kind = 'followup' AND updated_at >= %s AND ( booking_start IS NULL OR booking_start < %s ) ORDER BY updated_at DESC LIMIT 20", gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Lead po numerze telefonu (ostatnie 10 cyfr), najnowszy z ostatnich N dni. */
	public static function find_by_phone( $phone, $days = 60 ) {
		global $wpdb;
		$d = substr( preg_replace( '/\D/', '', (string) $phone ), -10 );
		if ( strlen( $d ) < 7 ) {
			return null;
		}
		$t = Lejek_DB::leads();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND phone <> '' AND phone LIKE %s AND created_at >= %s ORDER BY ( booking_start IS NOT NULL ) DESC, id DESC LIMIT 1", '%' . $wpdb->esc_like( $d ), gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ---------- Ustawienia: Zoom (scenariusz Make) i webhooki zmian w kalendarzu ---------- */

	public static function cfg() {
		$c = Lejek_DB::opt( self::OPTION, array() );
		$c = wp_parse_args(
			is_array( $c ) ? $c : array(),
			array(
				'zoom_hook' => '',
				'zoom_key'    => '',
				'inbound_key' => '',
				'hooks'       => array(),
			)
		);
		$c['hooks'] = array_values( array_filter( (array) $c['hooks'], array( 'Lejek_Forms', 'valid_hook_url' ) ) );
		if ( '' !== $c['zoom_hook'] && ! Lejek_Forms::valid_hook_url( $c['zoom_hook'] ) ) {
			$c['zoom_hook'] = '';
		}
		return $c;
	}

	public static function zoom_ready() {
		$c = self::cfg();
		return '' !== $c['zoom_hook'] && '' !== $c['zoom_key'];
	}

	/**
	 * Zapis ustawień (z panelu WordPress albo przez Claude). Każda zmiana trafia do dziennika i wysyła e-mail do właściciela.
	 *
	 * @return true|WP_Error
	 */
	public static function set_cfg( array $in, $who ) {
		$c     = self::cfg();
		$new   = $c;
		$lines = array();
		if ( array_key_exists( 'zoom_hook', $in ) ) {
			$u = trim( (string) $in['zoom_hook'] );
			if ( '' !== $u && ! Lejek_Forms::valid_hook_url( $u ) ) {
				return new WP_Error( 'lejek_team', 'Adres do Zoom musi być webhookiem Make (https://hook.eu1.make.com/…).' );
			}
			$new['zoom_hook'] = '' === $u ? '' : esc_url_raw( $u );
			if ( '' === $u ) {
				$new['zoom_key'] = '';
			}
			$lines[] = 'Zoom (Make): ' . ( '' === $u ? 'wyłączony' : Lejek_Forms::mask_url( $u ) );
		}
		if ( array_key_exists( 'zoom_key', $in ) && '' !== (string) $in['zoom_key'] ) {
			$k = (string) $in['zoom_key'];
			if ( ! preg_match( '/^[A-Za-z0-9_-]{24,128}$/', $k ) ) {
				return new WP_Error( 'lejek_team', 'Klucz do Zoom: 24–128 znaków (litery, cyfry, _ i -).' );
			}
			$new['zoom_key'] = Lejek_Crypto::encrypt( $k );
			$lines[]         = 'Zoom: nowy klucz scenariusza';
		}
		if ( array_key_exists( 'inbound_key', $in ) && '' !== (string) $in['inbound_key'] ) {
			$k = (string) $in['inbound_key'];
			if ( ! preg_match( '/^[A-Za-z0-9_-]{24,128}$/', $k ) ) {
				return new WP_Error( 'lejek_team', 'Klucz dla Klary: 24–128 znaków (litery, cyfry, _ i -).' );
			}
			$new['inbound_key'] = Lejek_Crypto::encrypt( $k );
			$lines[]            = 'Klara (Tavus → Make → kalendarz): nowy klucz';
		}
		if ( array_key_exists( 'hooks', $in ) ) {
			$list = $in['hooks'];
			if ( is_string( $list ) ) {
				$list = preg_split( '/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY );
			}
			$urls = array();
			foreach ( (array) $list as $u ) {
				$u = trim( (string) $u );
				if ( '' === $u ) {
					continue;
				}
				if ( ! Lejek_Forms::valid_hook_url( $u ) ) {
					return new WP_Error( 'lejek_team', 'Dozwolone są tylko adresy webhooków Make. Odrzucony adres: ' . mb_substr( $u, 0, 80 ) );
				}
				$urls[] = esc_url_raw( $u );
			}
			$new['hooks'] = array_slice( array_values( array_unique( $urls ) ), 0, 5 );
			$lines[]      = 'Zmiany w kalendarzu → ' . ( $new['hooks'] ? implode( ', ', array_map( array( 'Lejek_Forms', 'mask_url' ), $new['hooks'] ) ) : 'brak' );
		}
		if ( $new === $c ) {
			return true;
		}
		Lejek_DB::opt_set( self::OPTION, $new );
		Lejek_Agent::log( 'Zmieniono Zoom / webhooki kalendarza', implode( '; ', $lines ), $who );
		$to = Lejek_Settings::get( 'notify_email' );
		if ( $to ) {
			wp_mail(
				$to,
				'[' . wp_parse_url( home_url(), PHP_URL_HOST ) . '] Zmieniono połączenia kalendarza (Zoom / Make)',
				sprintf( "Zmienił: %s\n\n%s\n\nJeśli to nie Ty ani Claude na Twoją prośbę, sprawdź Lejek → Kalendarz i odłącz klucz Claude.", $who, implode( "\n", $lines ) )
			);
		}
		return true;
	}

	/* ---------- Strefy i daty ---------- */

	/** Dopiski stref, które rozumie bot i panel (małe litery => kod). */
	public static function zone_alias( $word ) {
		$w   = remove_accents( mb_strtolower( trim( (string) $word, " .,;:!?()\t" ) ) );
		$map = array(
			'pl'        => 'PL',
			'pol'       => 'PL',
			'polska'    => 'PL',
			'polski'    => 'PL',
			'polskiego' => 'PL',
			'polskim'   => 'PL',
			'polsku'    => 'PL',
			'cet'       => 'PL',
			'cest'      => 'PL',
			'warszawa'  => 'PL',
			'et'        => 'ET',
			'est'       => 'ET',
			'edt'       => 'ET',
			'eastern'   => 'ET',
			'ny'        => 'ET',
			'nyc'       => 'ET',
			'ct'        => 'CT',
			'cst'       => 'CT',
			'cdt'       => 'CT',
			'central'   => 'CT',
			'chicago'   => 'CT',
			'mt'        => 'MT',
			'mst'       => 'MT',
			'mdt'       => 'MT',
			'mountain'  => 'MT',
			'denver'    => 'MT',
			'az'        => 'AZ',
			'arizona'   => 'AZ',
			'pt'        => 'PT',
			'pst'       => 'PT',
			'pdt'       => 'PT',
			'pacific'   => 'PT',
			'la'        => 'PT',
			'uk'        => 'UK',
			'gmt'       => 'UK',
			'bst'       => 'UK',
			'londyn'    => 'UK',
			'london'    => 'UK',
			'utc'       => 'UTC',
		);
		return isset( $map[ $w ] ) ? $map[ $w ] : null;
	}

	public static function zone_tz( $code ) {
		$code = strtoupper( (string) $code );
		return isset( self::ZONES[ $code ] ) ? self::ZONES[ $code ] : null;
	}

	/** Krótki kod strefy do opisu godziny. */
	public static function zone_code( $tz_name ) {
		$k = array_search( $tz_name, self::ZONES, true );
		if ( false !== $k ) {
			return $k;
		}
		$fallback = array(
			'America/Detroit'  => 'ET',
			'Europe/Berlin'    => 'CET',
			'America/Anchorage' => 'AKT',
			'Pacific/Honolulu' => 'HST',
		);
		return isset( $fallback[ $tz_name ] ) ? $fallback[ $tz_name ] : $tz_name;
	}

	public static function cal_tz() {
		return Lejek_Calendar::tz()->getName();
	}

	private static function dt( $ts, $tz_name ) {
		return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( new DateTimeZone( $tz_name ) );
	}

	/**
	 * Opis terminu, np. „czw 10.12, 9:00 ET (15:00 PL)” – najpierw w strefie, której użył Michał,
	 * w nawiasie czas kalendarza (ET) i polski.
	 */
	public static function label( $ts, $zone = '' ) {
		$zone  = $zone ? $zone : self::cal_tz();
		$main  = self::dt( $ts, $zone );
		$out   = self::DAYS[ (int) $main->format( 'N' ) ] . ' ' . $main->format( 'd.m' ) . ', ' . $main->format( 'G:i' ) . ' ' . self::zone_code( $zone );
		$extra = array();
		foreach ( array_unique( array( self::cal_tz(), 'Europe/Warsaw' ) ) as $o ) {
			if ( $o === $zone ) {
				continue;
			}
			$x       = self::dt( $ts, $o );
			$extra[] = ( $x->format( 'Y-m-d' ) !== $main->format( 'Y-m-d' ) ? self::DAYS[ (int) $x->format( 'N' ) ] . ' ' : '' ) . $x->format( 'G:i' ) . ' ' . self::zone_code( $o );
		}
		return $out . ( $extra ? ' (' . implode( ', ', $extra ) . ')' : '' );
	}

	/** Sama godzina w dwóch strefach, np. „9:00 ET / 15:00 PL” (przyciski z propozycjami). */
	public static function short( $ts, $zone = '' ) {
		$zone  = $zone ? $zone : self::cal_tz();
		$other = 'Europe/Warsaw' === $zone ? self::cal_tz() : 'Europe/Warsaw';
		$a     = self::dt( $ts, $zone );
		return self::DAYS[ (int) $a->format( 'N' ) ] . ' ' . $a->format( 'd.m G:i' ) . ' ' . self::zone_code( $zone ) . ' / ' . self::dt( $ts, $other )->format( 'G:i' ) . ' ' . self::zone_code( $other );
	}

	/**
	 * Rozbiór tekstu z datą i godziną („jutro 15:00 PL”, „czw 10am ET”, „9.12 o 14”, „sob 14-16 pl”).
	 * Wynik: day (null | [rel,n] | [wd,n] | [date,d,m,y]), time „H:i”, time2 (koniec zakresu), zone (kod), rest (reszta tekstu).
	 */
	public static function parse( $text ) {
		$s   = ' ' . trim( preg_replace( '/\s+/u', ' ', (string) $text ) ) . ' ';
		$out = array(
			'day'   => null,
			'time'  => null,
			'time2' => null,
			'zone'  => null,
			'rest'  => '',
		);
		$b1  = '(?<![\p{L}\p{N}])';
		$b2  = '(?![\p{L}\p{N}])';
		$zc  = 'czasu\s+polskiego|polskiego|polskim|pl|cet|cest|et|est|edt|eastern|ny|nyc|ct|cst|cdt|central|mt|mst|mdt|mountain|az|pt|pst|pdt|pacific|la|uk|gmt|bst|utc';
		$hm  = function ( $h, $m, $ampm, $part ) {
			$h = (int) $h;
			$m = '' === (string) $m ? 0 : (int) $m;
			$a = strtolower( str_replace( '.', '', (string) $ampm ) );
			if ( 'pm' === $a && $h < 12 ) {
				$h += 12;
			} elseif ( 'am' === $a && 12 === $h ) {
				$h = 0;
			}
			$p = remove_accents( mb_strtolower( (string) $part ) );
			if ( ( false !== strpos( $p, 'wiecz' ) || false !== strpos( $p, 'poludn' ) || false !== strpos( $p, 'afternoon' ) || false !== strpos( $p, 'evening' ) || false !== strpos( $p, 'night' ) ) && $h < 12 ) {
				$h += 12;
			}
			return ( $h <= 23 && $m <= 59 ) ? sprintf( '%02d:%02d', $h, $m ) : null;
		};
		$zone_of = function ( $z ) {
			$z = preg_replace( '/^czasu\s+/iu', '', trim( (string) $z ) );
			return self::zone_alias( $z );
		};

		// Zakres godzin: „14-16”, „14:00–16:30 PL”, „od 14 do 16”.
		$s = preg_replace_callback(
			'/' . $b1 . '(?:od\s+)?(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm)?\s*(?:-|–|—|do)\s*(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm)?(?:\s*(' . $zc . '))?' . $b2 . '/iu',
			function ( $m ) use ( &$out, $hm, $zone_of ) {
				if ( $out['time'] ) {
					return $m[0];
				}
				$t1 = $hm( $m[1], $m[2], ! empty( $m[3] ) ? $m[3] : ( isset( $m[6] ) ? $m[6] : '' ), '' );
				$t2 = $hm( $m[4], isset( $m[5] ) ? $m[5] : '', isset( $m[6] ) ? $m[6] : '', '' );
				if ( ! $t1 || ! $t2 ) {
					return $m[0];
				}
				$out['time']  = $t1;
				$out['time2'] = $t2;
				if ( ! empty( $m[7] ) ) {
					$out['zone'] = $zone_of( $m[7] );
				}
				return ' ';
			},
			$s
		);

		// Godzina z minutami, am/pm albo strefą: „15:00”, „15.30”, „3pm”, „9 ET”, „10 rano”, „7 wieczorem”, „15:00pl”.
		$s = preg_replace_callback(
			'/' . $b1 . '(?:o\s+|godz\.?\s+|at\s+)?(\d{1,2})(?:[:.](\d{2})(?![.\/]\d))?(?:\s*o[\'’]?\s?clock)?\s*(a\.?m\.?|p\.?m\.?)?(?:\s*(rano|wieczorem|po\s+po[lł]udniu|w\s+nocy|in\s+the\s+morning|in\s+the\s+afternoon|in\s+the\s+evening|at\s+night|tonight))?(?:\s*(' . $zc . '))?' . $b2 . '/iu',
			function ( $m ) use ( &$out, $hm, $zone_of ) {
				$strong = ( isset( $m[2] ) && '' !== $m[2] ) || ! empty( $m[3] ) || ! empty( $m[4] ) || ! empty( $m[5] ) || false !== stripos( $m[0], 'clock' );
				if ( $out['time'] || ! $strong ) {
					return $m[0];
				}
				if ( isset( $m[2] ) && '' !== $m[2] && empty( $m[3] ) && empty( $m[4] ) && empty( $m[5] ) && (int) $m[2] <= 12 && (int) $m[2] >= 1 && false !== strpos( $m[0], '.' ) ) {
					return $m[0]; // „9.12” – to raczej data (dzień.miesiąc).
				}
				$t = $hm( $m[1], isset( $m[2] ) ? $m[2] : '', isset( $m[3] ) ? $m[3] : '', isset( $m[4] ) ? $m[4] : '' );
				if ( ! $t ) {
					return $m[0];
				}
				$out['time'] = $t;
				if ( ! empty( $m[5] ) ) {
					$out['zone'] = $zone_of( $m[5] );
				}
				return ' ';
			},
			$s
		);

		// Data liczbowa: „9.12”, „09.12.2026”, „9/12”.
		$s = preg_replace_callback(
			'/' . $b1 . '(\d{1,2})[.\/](\d{1,2})(?:[.\/](\d{2,4}))?\.?' . $b2 . '/u',
			function ( $m ) use ( &$out ) {
				$d = (int) $m[1];
				$mo = (int) $m[2];
				if ( $out['day'] || $d < 1 || $d > 31 || $mo < 1 || $mo > 12 ) {
					return $m[0];
				}
				$y = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;
				if ( $y && $y < 100 ) {
					$y += 2000;
				}
				$out['day'] = array( 'date', $d, $mo, $y );
				return ' ';
			},
			$s
		);

		// Data z nazwą miesiąca: „9 grudnia”, „dec 9”.
		$months = array(
			'sty' => 1,
			'jan' => 1,
			'lut' => 2,
			'feb' => 2,
			'mar' => 3,
			'kwi' => 4,
			'apr' => 4,
			'maj' => 5,
			'may' => 5,
			'cze' => 6,
			'jun' => 6,
			'lip' => 7,
			'jul' => 7,
			'sie' => 8,
			'aug' => 8,
			'wrz' => 9,
			'sep' => 9,
			'paz' => 10,
			'oct' => 10,
			'lis' => 11,
			'nov' => 11,
			'gru' => 12,
			'dec' => 12,
		);
		$mon_re = '(stycz\p{L}*|sty|lut\p{L}*|mar\p{L}*|kwie\p{L}*|kwi|maj\p{L}*|may|czerw\p{L}*|cze|lip\p{L}*|sierp\p{L}*|sie|wrze\p{L}*|wrz|pa[zź]dz\p{L}*|pa[zź]|listop\p{L}*|lis|grud\p{L}*|gru|jan\p{L}*|feb\p{L}*|apr\p{L}*|jun\p{L}*|jul\p{L}*|aug\p{L}*|sep\p{L}*|oct\p{L}*|nov\p{L}*|dec\p{L}*)';
		$month_of = function ( $word ) use ( $months ) {
			$k = substr( remove_accents( mb_strtolower( $word ) ), 0, 3 );
			return isset( $months[ $k ] ) ? $months[ $k ] : 0;
		};
		foreach ( array( '/' . $b1 . '(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?' . $mon_re . $b2 . '/iu', '/' . $b1 . $mon_re . '\s+(?:the\s+)?(\d{1,2})(?:st|nd|rd|th)?' . $b2 . '/iu' ) as $i => $re ) {
			$s = preg_replace_callback(
				$re,
				function ( $m ) use ( &$out, $i, $month_of ) {
					$d  = (int) ( 0 === $i ? $m[1] : $m[2] );
					$mo = $month_of( 0 === $i ? $m[2] : $m[1] );
					if ( $out['day'] || ! $mo || $d < 1 || $d > 31 ) {
						return $m[0];
					}
					$out['day'] = array( 'date', $d, $mo, 0 );
					return ' ';
				},
				$s
			);
		}

		// Dziś, jutro, pojutrze.
		$s = preg_replace_callback(
			'/' . $b1 . '(dzi[sś]|dzisiaj|today|jutro|tomorrow|pojutrze)' . $b2 . '/iu',
			function ( $m ) use ( &$out ) {
				if ( $out['day'] ) {
					return $m[0];
				}
				$w          = remove_accents( mb_strtolower( $m[1] ) );
				$n          = 'pojutrze' === $w ? 2 : ( in_array( $w, array( 'jutro', 'tomorrow' ), true ) ? 1 : 0 );
				$out['day'] = array( 'rel', $n );
				return ' ';
			},
			$s
		);

		// Dni tygodnia (po polsku i po angielsku), także „w przyszły czwartek”.
		$wd = array(
			'poniedzia[lł]e?k\p{L}*|pon'                 => 1,
			'wtor\p{L}*|wt'                              => 2,
			'[sś]rod\p{L}*|[sś]r'                        => 3,
			'czwart\p{L}*|czw'                           => 4,
			'pi[aą]t\p{L}*|pi[aą]|pt'                    => 5,
			'sobot\p{L}*|sob'                            => 6,
			'niedziel\p{L}*|niedz|ndz|nd'                => 7,
			'monday|mon'                                 => 1,
			'tuesday|tues|tue'                           => 2,
			'wednesday|wed'                              => 3,
			'thursday|thurs|thur|thu'                    => 4,
			'friday|fri'                                 => 5,
			'saturday|sat'                               => 6,
			'sunday|sun'                                 => 7,
		);
		foreach ( $wd as $re => $n ) {
			$s = preg_replace_callback(
				'/' . $b1 . '(?:(?:w|we|na|on|next|przysz\p{L}*|nast[eę]pn\p{L}*)\s+)*(?:' . $re . ')\.?' . $b2 . '/iu',
				function ( $m ) use ( &$out, $n ) {
					if ( $out['day'] ) {
						return $m[0];
					}
					$out['day'] = array( 'wd', $n );
					return ' ';
				},
				$s
			);
		}

		// Sama liczba jako godzina: „o 15”, „na 9”, a gdy nic innego – „jutro 15”.
		if ( ! $out['time'] ) {
			$s = preg_replace_callback(
				'/' . $b1 . '(o|godz\.?|na|at)?\s*(\d{1,2})' . $b2 . '(?![.:\/]\d)/iu',
				function ( $m ) use ( &$out, $hm ) {
					if ( $out['time'] ) {
						return $m[0];
					}
					$t = $hm( $m[2], '', '', '' );
					if ( ! $t ) {
						return $m[0];
					}
					$out['time'] = $t;
					return ' ';
				},
				$s
			);
		}

		// Strefa podana osobno („… czasu polskiego”, „… Eastern”). „PT”, „LA”, „NY”, „AZ” tylko przy godzinie.
		if ( ! $out['zone'] ) {
			$s = preg_replace_callback(
				'/' . $b1 . '(?:czasu\s+|time\s+)?(polskiego|polskim|pl|cet|cest|et|est|edt|eastern|ct|cst|cdt|central|mt|mst|mdt|mountain|pst|pdt|pacific|uk|gmt|bst|utc)' . $b2 . '/iu',
				function ( $m ) use ( &$out ) {
					if ( $out['zone'] ) {
						return $m[0];
					}
					$out['zone'] = self::zone_alias( $m[1] );
					return ' ';
				},
				$s
			);
		}

		// Reszta (imię, nazwisko, notatka) bez słów pomocniczych.
		$rest        = preg_replace( '/' . $b1 . '(o|na|w|we|godz\.?|godzin[eęa]|at|on|dnia|czasu|time)' . $b2 . '/iu', ' ', $s );
		$out['rest'] = trim( preg_replace( '/\s+/u', ' ', $rest ), " \t,.;:-–—" );
		return $out;
	}

	/** Dzień z rozbioru jako początek dnia w strefie (DateTimeImmutable) albo null. */
	public static function resolve_day( array $p, $tz_name, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$tz    = new DateTimeZone( $tz_name );
		$today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );
		$day   = $p['day'];
		if ( ! $day ) {
			return null;
		}
		if ( 'rel' === $day[0] ) {
			return $today->modify( '+' . (int) $day[1] . ' day' );
		}
		if ( 'wd' === $day[0] ) {
			$diff = ( (int) $day[1] - (int) $today->format( 'N' ) + 7 ) % 7;
			return $today->modify( '+' . $diff . ' day' );
		}
		$y = $day[3] ? (int) $day[3] : (int) $today->format( 'Y' );
		if ( ! checkdate( (int) $day[2], (int) $day[1], $y ) ) {
			return null;
		}
		$d = new DateTimeImmutable( sprintf( '%04d-%02d-%02d 00:00', $y, $day[2], $day[1] ), $tz );
		if ( ! $day[3] && $d < $today->modify( '-1 day' ) ) {
			$d = $d->modify( '+1 year' );
		}
		return $d;
	}

	/**
	 * Termin (znacznik czasu) z rozbioru i strefy. Bez dnia: najbliższa taka godzina (dziś albo jutro).
	 * Dzień tygodnia bez godziny w przyszłości: za tydzień.
	 *
	 * @return int|null
	 */
	public static function resolve( array $p, $tz_name, $now = null, $time_key = 'time' ) {
		$now = null === $now ? time() : (int) $now;
		if ( empty( $p[ $time_key ] ) ) {
			return null;
		}
		list( $h, $m ) = array_map( 'intval', explode( ':', $p[ $time_key ] ) );
		$tz            = new DateTimeZone( $tz_name );
		if ( ! $p['day'] ) {
			$c = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( $h, $m );
			if ( $c->getTimestamp() < $now - 5 * MINUTE_IN_SECONDS ) {
				$c = $c->modify( '+1 day' )->setTime( $h, $m );
			}
			return $c->getTimestamp();
		}
		$d = self::resolve_day( $p, $tz_name, $now );
		if ( ! $d ) {
			return null;
		}
		$c = $d->setTime( $h, $m );
		if ( 'wd' === $p['day'][0] && $c->getTimestamp() < $now - 5 * MINUTE_IN_SECONDS ) {
			$c = $c->modify( '+7 day' )->setTime( $h, $m );
		}
		return $c->getTimestamp();
	}

	/* ---------- Spotkania i wolne miejsca ---------- */

	public static function duration() {
		$s = Lejek_Calendar::settings();
		return max( 15, (int) $s['duration'] ) * MINUTE_IN_SECONDS;
	}

	/** Zajęte miejsca (start, lead) z tabeli rezerwacji w zakresie. */
	public static function seats( $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slot_start, lead_id FROM ' . Lejek_DB::bookings() . ' WHERE slot_start >= %s AND slot_start <= %s', gmdate( 'Y-m-d H:i:s', (int) $from ), gmdate( 'Y-m-d H:i:s', (int) $to ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( strtotime( $r->slot_start . ' UTC' ), (int) $r->lead_id );
		}
		return $out;
	}

	/** Ile spotkań nachodzi na rozmowę zaczynającą się o $ts (bez spotkania leada $exclude). */
	public static function taken( $ts, $exclude = 0, $seats = null ) {
		$dur = self::duration();
		if ( null === $seats ) {
			$seats = self::seats( $ts - $dur + 1, $ts + $dur - 1 );
		}
		$n = 0;
		foreach ( $seats as $s ) {
			if ( $s[1] !== (int) $exclude && $s[0] < $ts + $dur && $s[0] + $dur > $ts ) {
				$n++;
			}
		}
		return $n;
	}

	/** Zablokowany czas, który nachodzi na rozmowę o $ts, albo null. */
	public static function block_at( $ts, $blocks = null ) {
		$end = $ts + self::duration();
		foreach ( null === $blocks ? Lejek_Calendar::blocks() : $blocks as $b ) {
			if ( (int) $b['from'] < $end && (int) $b['to'] > $ts ) {
				return $b;
			}
		}
		return null;
	}

	/** Czy termin jest w godzinach pracy z ustawień kalendarza (dni i godziny). */
	public static function in_hours( $ts ) {
		$s = Lejek_Calendar::settings();
		$z = self::dt( $ts, self::cal_tz() );
		return in_array( (int) $z->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ) && $z->format( 'H:i' ) >= $s['first'] && $z->format( 'H:i' ) <= $s['last'];
	}

	/**
	 * Czy Michał może wpisać spotkanie na ten termin.
	 *
	 * @return true|WP_Error kod: past, far, blocked, full
	 */
	public static function check( $ts, $exclude = 0 ) {
		$s = Lejek_Calendar::settings();
		if ( $ts < time() - 5 * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'past', 'Ten termin już minął.' );
		}
		if ( $ts > time() + 366 * DAY_IN_SECONDS ) {
			return new WP_Error( 'far', 'Ten termin jest dalej niż rok do przodu.' );
		}
		$b = self::block_at( $ts );
		if ( $b ) {
			return new WP_Error( 'blocked', 'W tym czasie kalendarz jest zablokowany' . ( '' !== (string) $b['note'] ? ' (' . $b['note'] . ')' : '' ) . '.' );
		}
		$n = self::taken( $ts, $exclude );
		if ( $n >= (int) $s['capacity'] ) {
			return new WP_Error( 'full', sprintf( 'Brak miejsc – zajęte %d z %d.', $n, (int) $s['capacity'] ) );
		}
		return true;
	}

	/** Najbliższe wolne godziny (w godzinach pracy): najpierw ten sam dzień, potem kolejne. */
	public static function suggest( $ts, $exclude = 0, $limit = 6 ) {
		$s     = Lejek_Calendar::settings();
		$tz    = Lejek_Calendar::tz();
		$cap   = (int) $s['capacity'];
		$step  = max( 15, (int) $s['step'] );
		$f     = array_map( 'intval', explode( ':', $s['first'] ) );
		$l     = array_map( 'intval', explode( ':', $s['last'] ) );
		$min   = time() + 15 * MINUTE_IN_SECONDS;
		$day0  = ( new DateTimeImmutable( '@' . max( (int) $ts, $min ) ) )->setTimezone( $tz )->setTime( 0, 0 );
		$seats = self::seats( $day0->getTimestamp() - DAY_IN_SECONDS, $day0->modify( '+16 day' )->getTimestamp() );
		$blk   = Lejek_Calendar::blocks();
		$same  = array();
		$later = array();
		for ( $i = 0; $i < 14 && count( $later ) < $limit; $i++ ) {
			$d = $day0->modify( '+' . $i . ' day' );
			if ( ! in_array( (int) $d->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ) ) {
				continue;
			}
			for ( $t = $d->setTime( $f[0], $f[1] ); $t <= $d->setTime( $l[0], $l[1] ); $t = $t->modify( '+' . $step . ' minutes' ) ) {
				$x = $t->getTimestamp();
				if ( $x < $min || $x === (int) $ts || self::block_at( $x, $blk ) || self::taken( $x, $exclude, $seats ) >= $cap ) {
					continue;
				}
				if ( 0 === $i ) {
					$same[] = $x;
				} else {
					$later[] = $x;
				}
			}
		}
		usort(
			$same,
			function ( $a, $b ) use ( $ts ) {
				return abs( $a - $ts ) - abs( $b - $ts );
			}
		);
		$out = array_slice( $same, 0, min( 4, $limit ) );
		sort( $out );
		foreach ( $later as $x ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			$out[] = $x;
		}
		return $out;
	}

	/** Wolne godziny jednego dnia (start dnia w strefie kalendarza). */
	public static function free_on( DateTimeImmutable $day ) {
		$s     = Lejek_Calendar::settings();
		$cap   = (int) $s['capacity'];
		$step  = max( 15, (int) $s['step'] );
		$f     = array_map( 'intval', explode( ':', $s['first'] ) );
		$l     = array_map( 'intval', explode( ':', $s['last'] ) );
		$day   = $day->setTimezone( Lejek_Calendar::tz() )->setTime( 0, 0 );
		$out   = array();
		if ( ! in_array( (int) $day->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ) ) {
			return $out;
		}
		$seats = self::seats( $day->getTimestamp() - DAY_IN_SECONDS, $day->modify( '+2 day' )->getTimestamp() );
		$blk   = Lejek_Calendar::blocks();
		for ( $t = $day->setTime( $f[0], $f[1] ); $t <= $day->setTime( $l[0], $l[1] ); $t = $t->modify( '+' . $step . ' minutes' ) ) {
			$x = $t->getTimestamp();
			if ( $x > time() + 10 * MINUTE_IN_SECONDS && ! self::block_at( $x, $blk ) && self::taken( $x, 0, $seats ) < $cap ) {
				$out[] = $x;
			}
		}
		return $out;
	}

	/** Spotkania w zakresie (z ankiety i ręczne), bez botów. */
	public static function meetings( $from, $to ) {
		global $wpdb;
		$t = Lejek_DB::leads();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND booking_start IS NOT NULL AND booking_start >= %s AND booking_start < %s ORDER BY booking_start, id", gmdate( 'Y-m-d H:i:s', (int) $from ), gmdate( 'Y-m-d H:i:s', (int) $to ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function start_of( $lead ) {
		return $lead && $lead->booking_start ? strtotime( $lead->booking_start . ' UTC' ) : 0;
	}

	public static function is_manual( $lead ) {
		return 'manual' === $lead->status;
	}

	/** Lead z rozmowy z Klarą (Tavus). */
	public static function is_klara( $lead ) {
		return 'klara' === $lead->utm_source;
	}

	/** Follow-up po ofercie (zielony w kalendarzu). */
	public static function is_followup( $lead ) {
		return isset( $lead->kind ) && 'followup' === $lead->kind;
	}

	/**
	 * Prośby „Call me as soon as possible” z ostatnich dni: bez umówionego potem terminu i nieoznaczone jako załatwione.
	 * „Nie odebrał” trzyma prośbę na liście, dopóki ostatnia próba jest z ostatnich dni.
	 *
	 * @return object[]
	 */
	public static function asap_open( $days = 7 ) {
		global $wpdb;
		$t     = Lejek_DB::leads();
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND asap_at IS NOT NULL AND ( asap_at >= %s OR call_tried_at >= %s ) AND asap_done_at IS NULL AND ( booking_start IS NULL OR booking_start < asap_at ) ORDER BY asap_at DESC", $since, $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Wynik telefonu do osoby z prośbą o telefon.
	 * won = kupił (znika z listy), noanswer = nie odebrał (zostaje, licznik prób), remove = usuń z listy.
	 *
	 * @return object|WP_Error Lead po zmianie.
	 */
	public static function asap_result( $lead, $what, $who = 'Michał' ) {
		if ( ! $lead || ! $lead->asap_at ) {
			return new WP_Error( 'lead', 'Nie ma takiej prośby o telefon.' );
		}
		$now  = current_time( 'mysql', true );
		$name = Lejek_Leads::full_name( $lead );
		if ( 'won' === $what ) {
			Lejek_Leads::update( $lead->id, array( 'outcome' => 'won', 'asap_done_at' => $now ) );
			Lejek_Agent::log( 'Kupił (prośba o telefon)', $name, $who );
		} elseif ( 'noanswer' === $what ) {
			Lejek_Leads::update(
				$lead->id,
				array(
					'call_tries'    => min( 250, (int) ( isset( $lead->call_tries ) ? $lead->call_tries : 0 ) + 1 ),
					'call_tried_at' => $now,
				)
			);
			Lejek_Agent::log( 'Nie odebrał (prośba o telefon)', $name, $who );
		} elseif ( 'remove' === $what ) {
			Lejek_Leads::update( $lead->id, array( 'asap_done_at' => $now ) );
			Lejek_Agent::log( 'Usunięto prośbę o telefon', $name, $who );
		} else {
			return new WP_Error( 'what', 'Nieznany wynik.' );
		}
		return Lejek_Leads::get( $lead->id );
	}

	/** Michał zadzwonił do osoby z prośbą o telefon – znika z listy. */
	public static function asap_done( $lead, $who = 'Michał' ) {
		if ( ! $lead || ! $lead->asap_at ) {
			return new WP_Error( 'lead', 'Nie ma takiej prośby o telefon.' );
		}
		Lejek_Leads::update( $lead->id, array( 'asap_done_at' => current_time( 'mysql', true ) ) );
		Lejek_Agent::log( 'Prośba o telefon załatwiona', Lejek_Leads::full_name( $lead ), $who );
		return true;
	}

	/**
	 * Follow-up po ofercie z istniejącą osobą: nowy termin tej samej osoby, oznaczony na zielono.
	 *
	 * @return object|WP_Error Lead.
	 */
	public static function followup( $lead, $ts, $force = false, $who = 'Michał' ) {
		if ( ! $lead || $lead->spam ) {
			return new WP_Error( 'lead', 'Nie ma takiej osoby.' );
		}
		$prev = isset( $lead->kind ) ? (string) $lead->kind : '';
		Lejek_Leads::update( $lead->id, array( 'kind' => 'followup' ) );
		$r = self::move( Lejek_Leads::get( $lead->id ), $ts, $force, $who );
		if ( is_wp_error( $r ) ) {
			Lejek_Leads::update( $lead->id, array( 'kind' => $prev ) );
			return $r;
		}
		Lejek_Agent::log( 'Follow-up po ofercie', Lejek_Leads::full_name( $r ) . ' – ' . self::label( (int) $ts ), $who );
		return $r;
	}

	/** Odpowiedzi z ankiety (bez imienia, telefonu, e-maila) jako „Pytanie: odpowiedź”. */
	public static function answer_lines( $lead ) {
		$def = Lejek_Forms::def( $lead->form_id );
		$a   = Lejek_Leads::answers( $lead );
		$out = array();
		foreach ( $def ? $def['questions'] : array() as $q ) {
			if ( ! $q['field'] && isset( $a[ $q['id'] ] ) && '' !== (string) $a[ $q['id'] ] ) {
				$out[] = $q['label'] . ': ' . $a[ $q['id'] ];
			}
		}
		return $out;
	}

	private static function norm( $s ) {
		return trim( preg_replace( '/\s+/', ' ', remove_accents( mb_strtolower( (string) $s ) ) ) );
	}

	/**
	 * Szuka osoby po imieniu, nazwisku, telefonie lub e-mailu: najpierw wśród spotkań (od wczoraj do 60 dni),
	 * potem wśród leadów z ostatnich 30 dni bez terminu (np. klient nie wybrał godziny – Michał umawia).
	 */
	public static function find( $query ) {
		global $wpdb;
		$q = self::norm( $query );
		if ( '' === $q ) {
			return array();
		}
		$words  = array_filter( explode( ' ', $q ) );
		$digits = preg_replace( '/\D/', '', $query );
		$t      = Lejek_DB::leads();
		$pool   = self::meetings( time() - DAY_IN_SECONDS, time() + 60 * DAY_IN_SECONDS );
		$recent = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND booking_start IS NULL AND status IN ('complete','manual') AND created_at >= %s ORDER BY id DESC LIMIT 200", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// Po rozmowie (follow-up, dopinanie): także osoby ze spotkaniami z ostatnich 45 dni.
		$older  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE spam = 0 AND booking_start IS NOT NULL AND booking_start >= %s AND booking_start < %s ORDER BY booking_start DESC LIMIT 200", gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hits   = array();
		foreach ( array_merge( $pool, $recent, $older ) as $l ) {
			$hay = self::norm( Lejek_Leads::full_name( $l ) . ' ' . $l->email );
			$ok  = true;
			foreach ( $words as $w ) {
				if ( false === strpos( $hay, $w ) && ! ( strlen( $digits ) >= 4 && false !== strpos( preg_replace( '/\D/', '', $l->phone ), $digits ) ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok && ! isset( $hits[ $l->id ] ) ) {
				$hits[ $l->id ] = $l;
			}
		}
		return array_slice( array_values( $hits ), 0, 8 );
	}

	/** Telefon z tekstu w formacie +… (10 cyfr bez kierunkowego = USA). */
	public static function phone( $raw ) {
		$raw    = trim( (string) $raw );
		$digits = preg_replace( '/\D/', '', $raw );
		if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return '';
		}
		if ( 0 === strpos( $raw, '+' ) ) {
			return '+' . $digits;
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			return '+' . substr( $digits, 2 );
		}
		if ( 10 === strlen( $digits ) ) {
			return '+1' . $digits;
		}
		if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
			return '+' . $digits;
		}
		if ( 9 === strlen( $digits ) ) {
			return '+48' . $digits;
		}
		return '+' . $digits;
	}

	/* ---------- Zmiany: nowe spotkanie, przełożenie, odwołanie ---------- */

	/**
	 * Wpisuje termin leada do tabeli rezerwacji (miejsce na godzinę), bez powiadomień dla klienta.
	 *
	 * @return true|WP_Error
	 */
	private static function place( $lead, $ts, $force ) {
		global $wpdb;
		$t      = Lejek_DB::bookings();
		$cap    = max( 1, (int) Lejek_Calendar::settings()['capacity'] );
		$slot   = gmdate( 'Y-m-d H:i:s', (int) $ts );
		$new_id = 0;
		for ( $seat = 1; $seat <= ( $force ? $cap + 30 : $cap ); $seat++ ) {
			$ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (created_at, slot_start, seat, lead_id) VALUES (%s, %s, %d, %d)", current_time( 'mysql', true ), $slot, $seat, $lead->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $ok ) {
				$new_id = (int) $wpdb->insert_id;
				break;
			}
		}
		if ( ! $new_id ) {
			return new WP_Error( 'full', 'Ktoś przed chwilą zajął ten termin.' );
		}
		if ( ! $force && self::taken( (int) $ts, (int) $lead->id ) >= $cap ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id = %d", $new_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return new WP_Error( 'full', 'Ktoś przed chwilą zajął ten termin.' );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE lead_id = %d AND id <> %d", $lead->id, $new_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		Lejek_Leads::update( $lead->id, array( 'booking_start' => $slot ) );
		return true;
	}

	/**
	 * Nowe spotkanie dodane przez Michała (osoba spoza ankiety).
	 *
	 * @param array $p first_name, last_name, phone, email, note.
	 * @return object|WP_Error Lead.
	 */
	public static function create( array $p, $ts, $force = false, $who = 'Michał' ) {
		global $wpdb;
		$first = mb_substr( sanitize_text_field( isset( $p['first_name'] ) ? $p['first_name'] : '' ), 0, 100 );
		if ( '' === $first ) {
			return new WP_Error( 'name', 'Podaj imię osoby.' );
		}
		if ( null !== $ts ) {
			$check = self::check( (int) $ts );
			if ( is_wp_error( $check ) && ( ! $force || in_array( $check->get_error_code(), array( 'past', 'far' ), true ) ) ) {
				return $check;
			}
		}
		$klara = isset( $p['source'] ) && 'klara' === $p['source'];
		$email = isset( $p['email'] ) && is_email( trim( $p['email'] ) ) ? sanitize_email( $p['email'] ) : '';
		$now   = current_time( 'mysql', true );
		$ok    = $wpdb->insert(
			Lejek_DB::leads(),
			array(
				'created_at'   => $now,
				'updated_at'   => $now,
				'submitted_at' => $now,
				'form_id'      => 0,
				'token'        => bin2hex( random_bytes( 16 ) ),
				'status'       => 'manual',
				'first_name'   => $first,
				'last_name'    => mb_substr( sanitize_text_field( isset( $p['last_name'] ) ? $p['last_name'] : '' ), 0, 100 ),
				'email'        => $email,
				'phone'        => self::phone( isset( $p['phone'] ) ? $p['phone'] : '' ),
				'note'         => mb_substr( sanitize_text_field( isset( $p['note'] ) ? $p['note'] : '' ), 0, 250 ),
				'utm_source'   => $klara ? 'klara' : '',
				'utm_medium'   => $klara ? 'tavus' : '',
				'kind'         => isset( $p['kind'] ) && 'followup' === $p['kind'] ? 'followup' : '',
				'tag'          => isset( $p['tag'] ) ? Lejek_Leads::clean_tag( $p['tag'] ) : '',
				'answers'      => '{}',
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'db', 'Baza nie zapisała spotkania. Spróbuj ponownie.' );
		}
		$lead = Lejek_Leads::get( (int) $wpdb->insert_id );
		if ( null === $ts ) {
			Lejek_Agent::log( 'Nowa osoba bez terminu', Lejek_Leads::full_name( $lead ), $who );
			return $lead;
		}
		$r = self::place( $lead, (int) $ts, $force );
		if ( is_wp_error( $r ) ) {
			$wpdb->delete( Lejek_DB::leads(), array( 'id' => $lead->id ) );
			return $r;
		}
		$lead = Lejek_Leads::get( $lead->id );
		Lejek_Agent::log( 'Nowe spotkanie', Lejek_Leads::full_name( $lead ) . ' – ' . self::label( (int) $ts ), $who );
		self::zoom_sync( $lead->id );
		self::emit( $lead->id, 'meeting' );
		return Lejek_Leads::get( $lead->id );
	}

	/**
	 * Michał przekłada spotkanie albo umawia leada, który nie wybrał godziny. Klient nie dostaje SMS ani e-maila.
	 *
	 * @return object|WP_Error Lead.
	 */
	public static function move( $lead, $ts, $force = false, $who = 'Michał' ) {
		if ( ! $lead || $lead->spam ) {
			return new WP_Error( 'lead', 'Nie ma takiego spotkania.' );
		}
		$check = self::check( (int) $ts, (int) $lead->id );
		if ( is_wp_error( $check ) && ( ! $force || in_array( $check->get_error_code(), array( 'past', 'far' ), true ) ) ) {
			return $check;
		}
		$had = self::start_of( $lead );
		$r   = self::place( $lead, (int) $ts, $force );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		Lejek_Agent::log( $had ? 'Przełożono spotkanie' : 'Umówiono spotkanie', Lejek_Leads::full_name( $lead ) . ' – ' . self::label( (int) $ts ), $who );
		self::zoom_sync( $lead->id );
		self::emit( $lead->id, $had ? 'reschedule' : 'meeting' );
		return Lejek_Leads::get( $lead->id );
	}

	/** Odwołanie spotkania przez Michała (także link Zoom). */
	public static function cancel( $lead, $who = 'Michał' ) {
		if ( ! $lead || ! $lead->booking_start ) {
			return new WP_Error( 'lead', 'To spotkanie jest już odwołane.' );
		}
		$label = self::label( self::start_of( $lead ) );
		Lejek_Calendar::cancel( $lead->id );
		if ( ! empty( $lead->zoom_id ) && self::zoom_ready() ) {
			self::zoom_call(
				array(
					'action'     => 'delete',
					'meeting_id' => (string) $lead->zoom_id,
				)
			);
		}
		Lejek_Leads::update(
			$lead->id,
			array(
				'zoom_id'  => '',
				'zoom_url' => '',
			)
		);
		Lejek_Agent::log( 'Odwołano spotkanie', Lejek_Leads::full_name( $lead ) . ' – ' . $label, $who );
		self::emit( $lead->id, 'cancel' );
		return true;
	}

	/** Zdarzenie dla Make (np. aktualizacja CRM) – bez SMS do klienta. */
	private static function emit( $lead_id, $event ) {
		$urls = self::cfg()['hooks'];
		$lead = Lejek_Leads::get( $lead_id );
		if ( ! $urls || ! $lead ) {
			return;
		}
		foreach ( $urls as $u ) {
			Lejek_Leads::post( $lead, $event, $u );
		}
	}

	/* ---------- Leady od Klary (Tavus → Make → Lejek) ---------- */

	public static function routes() {
		register_rest_route(
			'lejek/v1',
			'/inbound/klara',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_klara' ),
				'permission_callback' => array( __CLASS__, 'inbound_ok' ),
			)
		);
		register_rest_route(
			'lejek/v1',
			'/inbound/call',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_call' ),
				'permission_callback' => array( __CLASS__, 'inbound_ok' ),
			)
		);
	}

	/**
	 * Zakończona rozmowa telefoniczna (Quo → Make → Lejek): jeśli to znany lead i rozmowa trwała co najmniej 90 s,
	 * Michał dostaje na Telegramie pytanie o następny krok (follow-up / dopinanie). Bez powtórzeń w ciągu 2 godzin.
	 */
	public static function rest_call( WP_REST_Request $req ) {
		$p    = (array) $req->get_json_params();
		$sec  = isset( $p['duration'] ) ? (int) $p['duration'] : 0;
		$lead = self::find_by_phone( isset( $p['phone'] ) && is_scalar( $p['phone'] ) ? (string) $p['phone'] : '' );
		if ( $sec < 90 ) {
			return new WP_REST_Response( array( 'ok' => true, 'skipped' => 'short' ), 200 );
		}
		if ( ! $lead ) {
			return new WP_REST_Response( array( 'ok' => true, 'skipped' => 'unknown' ), 200 );
		}
		if ( $lead->fu_asked_at && time() - strtotime( $lead->fu_asked_at . ' UTC' ) < 2 * HOUR_IN_SECONDS ) {
			return new WP_REST_Response( array( 'ok' => true, 'skipped' => 'recent' ), 200 );
		}
		Lejek_Leads::update( $lead->id, array( 'fu_asked_at' => current_time( 'mysql', true ) ) );
		Lejek_Telegram::ask_next_step( Lejek_Leads::get( $lead->id ), 'call', (int) round( $sec / 60 ) );
		return new WP_REST_Response( array( 'ok' => true, 'asked' => (int) $lead->id ), 200 );
	}

	/** Tylko scenariusz Make z kluczem (nagłówek X-Lejek-Key). */
	public static function inbound_ok( WP_REST_Request $req ) {
		$key = Lejek_Crypto::decrypt( self::cfg()['inbound_key'] );
		$got = (string) $req->get_header( 'X-Lejek-Key' );
		$ok  = '' !== $key && '' !== $got && hash_equals( $key, $got );
		if ( ! $ok && Lejek_Security::over_limit( 'inbound_fail', 30, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'lejek_limit', 'Too many requests.', array( 'status' => 429 ) );
		}
		return $ok;
	}

	private static function clean_in( $v, $max = 190 ) {
		$v = trim( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ) );
		return in_array( strtolower( $v ), array( '', 'brak', 'notfound', 'unknown', 'none', 'null', 'n/a', 'undefined' ), true ) ? '' : mb_substr( $v, 0, $max );
	}

	/** Strefa z osobnego pola: „Eastern”, „EST”, „Pacific Time”, „America/Chicago”, „PL”. */
	private static function zone_from_text( $t ) {
		$t = trim( (string) $t );
		if ( '' === $t ) {
			return null;
		}
		if ( in_array( $t, timezone_identifiers_list(), true ) ) {
			return $t;
		}
		foreach ( preg_split( '/[\s,()\/]+/', $t ) as $w ) {
			$c = self::zone_alias( $w );
			if ( $c ) {
				return self::zone_tz( $c );
			}
		}
		return null;
	}

	/** Ta sama osoba od Klary w ostatnich 14 dniach (Klara czasem wysyła dane dwa razy). */
	private static function klara_lead( $phone, $email ) {
		global $wpdb;
		if ( '' === $phone && '' === $email ) {
			return null;
		}
		$t = Lejek_DB::leads();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = 'manual' AND utm_source = 'klara' AND created_at >= %s AND ( ( phone <> '' AND phone = %s ) OR ( email <> '' AND email = %s ) ) ORDER BY id DESC LIMIT 1", gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ), $phone, $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Lead od Klary: termin z tekstu („Sunday at 10am Eastern”) trafia do kalendarza Michała na dokładnie tę godzinę
	 * (także poza godzinami pracy i ponad limit miejsc), z linkiem Zoom i wiadomością na Telegram.
	 * Bez rozpoznanego terminu – osoba w kalendarzu bez godziny i prośba do Michała o umówienie.
	 */
	public static function rest_klara( WP_REST_Request $req ) {
		$p     = (array) $req->get_json_params();
		$get   = function ( $keys, $max = 190 ) use ( $p ) {
			foreach ( (array) $keys as $k ) {
				if ( isset( $p[ $k ] ) && '' !== self::clean_in( $p[ $k ], $max ) ) {
					return self::clean_in( $p[ $k ], $max );
				}
			}
			return '';
		};
		$name  = $get( array( 'full_name', 'first_name', 'name' ), 120 );
		$phone = self::phone( $get( array( 'phone', 'phone_number' ), 40 ) );
		$email = $get( array( 'email' ) );
		$email = is_email( $email ) ? sanitize_email( $email ) : '';
		if ( '' === $phone && '' === $email ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'brak telefonu i e-maila' ), 400 );
		}
		$when   = trim( $get( array( 'preferred_date' ), 80 ) . ' ' . $get( array( 'preferred_time' ), 120 ) );
		$hint   = self::zone_from_text( $get( array( 'timezone' ), 60 ) );
		$parsed = self::parse( $when );
		$zone   = $parsed['zone'] ? self::zone_tz( $parsed['zone'] ) : ( $hint ? $hint : self::cal_tz() );
		$ts     = $parsed['time'] ? self::resolve( $parsed, $zone ) : null;
		if ( $ts && ( $ts < time() || $ts > time() + 180 * DAY_IN_SECONDS ) ) {
			$ts = null;
		}
		$budget = $get( array( 'investment_budget', 'budget' ), 60 );
		$tag    = Lejek_Leads::clean_tag( $get( array( 'tag' ), 40 ) );
		$note   = 'Klara (Tavus): „' . ( '' !== $when ? $when : 'bez terminu' ) . '”' . ( '' !== $budget ? ', budżet: ' . $budget : '' );
		$words  = '' !== $name ? preg_split( '/\s+/u', $name ) : array( 'Klient', 'Klary' );
		$lead   = self::klara_lead( $phone, $email );
		$news   = true;
		if ( $lead ) {
			$upd = array( 'note' => mb_substr( $note, 0, 250 ) );
			if ( '' !== $tag ) {
				$upd['tag'] = $tag;
			}
			if ( '' !== $name ) {
				$upd['first_name'] = mb_substr( array_shift( $words ), 0, 100 );
				$upd['last_name']  = mb_substr( implode( ' ', $words ), 0, 100 );
			}
			if ( '' !== $email ) {
				$upd['email'] = $email;
			}
			Lejek_Leads::update( $lead->id, $upd );
			$same = $ts && self::start_of( $lead ) === $ts;
			$news = $ts && ! $same;
			$r    = $news ? self::move( Lejek_Leads::get( $lead->id ), $ts, true, 'Klara' ) : Lejek_Leads::get( $lead->id );
		} else {
			$r = self::create(
				array(
					'first_name' => array_shift( $words ),
					'last_name'  => implode( ' ', $words ),
					'phone'      => $phone,
					'email'      => $email,
					'note'       => $note,
					'source'     => 'klara',
					'tag'        => $tag,
				),
				$ts,
				true,
				'Klara'
			);
		}
		if ( is_wp_error( $r ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => $r->get_error_message() ), 200 );
		}
		if ( $news ) {
			Lejek_Telegram::notify_klara( $r, $when );
		}
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'booked' => ! empty( $r->booking_start ),
				'when'   => $r->booking_start ? self::label( self::start_of( $r ) ) : '',
				'zoom'   => ! empty( $r->zoom_url ),
			),
			200
		);
	}

	/* ---------- Zoom (scenariusz Make z odpowiedzią) ---------- */

	/**
	 * @return array|WP_Error Odpowiedź scenariusza (ok, id, join_url).
	 */
	public static function zoom_call( array $payload, $timeout = 25 ) {
		$c = self::cfg();
		if ( ! self::zoom_ready() ) {
			return new WP_Error( 'zoom_off', 'Zoom nie jest podłączony.' );
		}
		$payload['key'] = Lejek_Crypto::decrypt( $c['zoom_key'] );
		$res            = wp_safe_remote_post(
			$c['zoom_hook'],
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'zoom', 'Brak połączenia ze scenariuszem Zoom w Make.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) || empty( $data['ok'] ) ) {
			$why = is_array( $data ) && ! empty( $data['error'] ) ? mb_substr( (string) $data['error'], 0, 160 ) : 'HTTP ' . $code;
			return new WP_Error( 'zoom', 'Zoom nie odpowiedział poprawnie (' . $why . ').' );
		}
		return $data;
	}

	/**
	 * Tworzy albo przesuwa spotkanie Zoom dla terminu leada i zapisuje link.
	 *
	 * @return string|WP_Error Link do spotkania.
	 */
	public static function zoom_sync( $lead_id, $timeout = 25 ) {
		$lead = Lejek_Leads::get( $lead_id );
		if ( ! $lead || ! self::zoom_ready() ) {
			return new WP_Error( 'zoom_off', 'Zoom nie jest podłączony.' );
		}
		$b = Lejek_Calendar::describe( $lead );
		if ( ! $b ) {
			return new WP_Error( 'zoom', 'Spotkanie nie ma terminu.' );
		}
		$s    = Lejek_Calendar::settings();
		$base = array(
			'topic'      => mb_substr( 'Rozmowa: ' . Lejek_Leads::full_name( $lead ) . ' – ' . $s['company'], 0, 190 ),
			'start_time' => $b['start_utc'],
			'duration'   => (int) round( self::duration() / MINUTE_IN_SECONDS ),
			'agenda'     => mb_substr( trim( 'Telefon: ' . $lead->phone . ( $lead->email ? "\nE-mail: " . $lead->email : '' ) . ( ! empty( $lead->note ) ? "\n" . $lead->note : '' ) ), 0, 1900 ),
		);
		$r    = null;
		if ( ! empty( $lead->zoom_id ) ) {
			$r = self::zoom_call( $base + array( 'action' => 'update', 'meeting_id' => (string) $lead->zoom_id ), $timeout );
			if ( ! is_wp_error( $r ) ) {
				return (string) $lead->zoom_url;
			}
		}
		$r = self::zoom_call( $base + array( 'action' => 'create' ), $timeout );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$url = isset( $r['join_url'] ) ? esc_url_raw( (string) $r['join_url'] ) : '';
		$id  = isset( $r['id'] ) ? preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $r['id'] ) : '';
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return new WP_Error( 'zoom', 'Scenariusz Zoom nie zwrócił linku.' );
		}
		Lejek_Leads::update(
			$lead->id,
			array(
				'zoom_id'  => $id,
				'zoom_url' => $url,
			)
		);
		return $url;
	}

	/**
	 * Klient wybrał lub zmienił godzinę w kalendarzu na stronie: Zoom i wiadomość na Telegram dla Michała.
	 * Po wysłaniu odpowiedzi do klienta (żeby nie czekał).
	 */
	public static function after_client_booking( $lead_id, $changed ) {
		if ( ! self::zoom_ready() && ! Lejek_Telegram::ready() ) {
			return;
		}
		add_action(
			'shutdown',
			function () use ( $lead_id, $changed ) {
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				} elseif ( function_exists( 'litespeed_finish_request' ) ) {
					litespeed_finish_request();
				}
				self::client_booked( $lead_id, $changed );
			},
			100
		);
	}

	public static function client_booked( $lead_id, $changed ) {
		$zoom = self::zoom_ready() ? self::zoom_sync( $lead_id, 15 ) : null;
		if ( is_wp_error( $zoom ) && self::zoom_ready() ) {
			wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, 'lejek_zoom_retry', array( (int) $lead_id, 1 ) );
		}
		Lejek_Telegram::notify_booking( Lejek_Leads::get( $lead_id ), $changed ? 'changed' : 'new' );
	}

	/** Ponowna próba Zoom (po 3, 10 i 30 minutach), potem informacja dla Michała. */
	public static function zoom_retry( $lead_id, $try ) {
		$lead = Lejek_Leads::get( (int) $lead_id );
		if ( ! $lead || ! $lead->booking_start || ! empty( $lead->zoom_url ) ) {
			return;
		}
		$r = self::zoom_sync( $lead->id );
		if ( ! is_wp_error( $r ) ) {
			Lejek_Telegram::notify_all( '🎥 Link Zoom do rozmowy z <b>' . Lejek_Telegram::esc( Lejek_Leads::full_name( $lead ) ) . '</b> (' . Lejek_Telegram::esc( self::label( self::start_of( $lead ) ) ) . '):' . "\n" . Lejek_Telegram::esc( $r ) );
			return;
		}
		$next = array(
			1 => 10,
			2 => 30,
		);
		if ( isset( $next[ $try ] ) ) {
			wp_schedule_single_event( time() + $next[ $try ] * MINUTE_IN_SECONDS, 'lejek_zoom_retry', array( (int) $lead->id, $try + 1 ) );
			return;
		}
		Lejek_Telegram::notify_all( '⚠️ Nie udało się utworzyć linku Zoom do rozmowy z <b>' . Lejek_Telegram::esc( Lejek_Leads::full_name( $lead ) ) . '</b>. Napisz „zoom ' . Lejek_Telegram::esc( $lead->first_name ) . '”, żeby spróbować jeszcze raz.' );
	}

	/* ---------- Kalendarz w telefonie (ICS) ---------- */

	public static function ics_feed() {
		$s    = Lejek_Calendar::settings();
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$esc  = function ( $v ) {
			return str_replace( array( '\\', ';', ',', "\r", "\n" ), array( '\\\\', '\\;', '\\,', '', '\\n' ), (string) $v );
		};
		$fold = function ( $line ) {
			$out = '';
			while ( strlen( $line ) > 74 ) {
				$cut  = 74;
				while ( $cut > 1 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
					$cut--;
				}
				$out .= substr( $line, 0, $cut ) . "\r\n ";
				$line = substr( $line, $cut );
			}
			return $out . $line;
		};
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Lejek//Team//PL',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . $esc( 'Rozmowy – ' . $s['company'] ),
			'REFRESH-INTERVAL;VALUE=DURATION:PT15M',
			'X-PUBLISHED-TTL:PT15M',
		);
		foreach ( self::meetings( time() - 14 * DAY_IN_SECONDS, time() + 120 * DAY_IN_SECONDS ) as $l ) {
			$ts   = self::start_of( $l );
			$desc = array( 'Telefon: ' . $l->phone );
			if ( $l->email ) {
				$desc[] = 'E-mail: ' . $l->email;
			}
			if ( ! empty( $l->zoom_url ) ) {
				$desc[] = 'Zoom: ' . $l->zoom_url;
			}
			if ( ! empty( $l->note ) ) {
				$desc[] = 'Notatka: ' . $l->note;
			}
			$desc    = array_merge( $desc, self::answer_lines( $l ) );
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:lejek-lead-' . (int) $l->id . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z', strtotime( $l->updated_at . ' UTC' ) );
			$lines[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', $ts );
			$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', $ts + self::duration() );
			$lines[] = 'SUMMARY:' . $esc( '📞 ' . Lejek_Leads::full_name( $l ) . ( self::is_klara( $l ) ? ' (Klara)' : ( self::is_manual( $l ) ? '' : ' (ankieta)' ) ) );
			$lines[] = 'LOCATION:' . $esc( ! empty( $l->zoom_url ) ? $l->zoom_url : $l->phone );
			$lines[] = 'DESCRIPTION:' . $esc( implode( "\n", $desc ) );
			if ( ! empty( $l->zoom_url ) ) {
				$lines[] = 'URL:' . $esc( $l->zoom_url );
			}
			$lines[] = 'BEGIN:VALARM';
			$lines[] = 'TRIGGER:-PT10M';
			$lines[] = 'ACTION:DISPLAY';
			$lines[] = 'DESCRIPTION:' . $esc( 'Rozmowa: ' . Lejek_Leads::full_name( $l ) );
			$lines[] = 'END:VALARM';
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="rozmowy.ics"' );
		echo implode( "\r\n", array_map( $fold, $lines ) ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}
