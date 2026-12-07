<?php
defined( 'ABSPATH' ) || exit;

/**
 * Zabezpieczenia: adres klienta, limity prób, ostrzeżenia w panelu i jeden e-mail z alarmem
 * („Stripe odrzuca zapytania wtyczki”, np. po zmianie IP serwera przy kluczu ograniczonym do IP).
 */
class Lejek_Security {

	const ALERTS     = 'lejek_alerts';
	const MAIL_EVERY = 6 * HOUR_IN_SECONDS;

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_lejek_dismiss_alert', array( __CLASS__, 'dismiss' ) );
	}

	/** Adresy Cloudflare (https://www.cloudflare.com/ips/). Tylko od nich przyjmujemy nagłówek CF-Connecting-IP. */
	const CLOUDFLARE = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** Czy adres IP mieści się w zakresie CIDR (IPv4 i IPv6). */
	public static function in_cidr( $ip, $cidr ) {
		list( $net, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, null );
		$a = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$b = @inet_pton( $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bits  = null === $bits ? strlen( $a ) * 8 : (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( ! $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $a[ $bytes ] & $mask ) === ( $b[ $bytes ] & $mask );
	}

	private static function header_ip( $key, $last = false ) {
		if ( empty( $_SERVER[ $key ] ) ) {
			return '';
		}
		$list = array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) );
		$ip   = $last ? end( $list ) : reset( $list );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Adres klienta do limitów. Nagłówkom pośredników ufamy tylko wtedy, gdy zapytanie naprawdę przyszło
	 * od pośrednika: od Cloudflare (CF-Connecting-IP) albo z sieci wewnętrznej hostingu (ostatni wpis
	 * X-Forwarded-For, który dopisał serwer pośredniczący). Inaczej ktoś mógłby podawać w nagłówku
	 * za każdym razem inny adres i omijać limity.
	 */
	public static function client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( 0 === stripos( $remote, '::ffff:' ) && filter_var( substr( $remote, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$remote = substr( $remote, 7 ); // Adres IPv4 zapisany jako IPv6.
		}
		$ip = $remote;
		$is_cf  = false;
		foreach ( self::CLOUDFLARE as $range ) {
			if ( self::in_cidr( $remote, $range ) ) {
				$is_cf = true;
				break;
			}
		}
		if ( $is_cf && self::header_ip( 'HTTP_CF_CONNECTING_IP' ) ) {
			$ip = self::header_ip( 'HTTP_CF_CONNECTING_IP' );
		} elseif ( $remote && ! filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			// Serwer pośredniczący hostingu: X-Real-IP ustawia on sam (nadpisuje), a do X-Forwarded-For dopisuje
			// adres na końcu – dlatego najpierw X-Real-IP, potem ostatni wpis X-Forwarded-For.
			$real      = self::header_ip( 'HTTP_X_REAL_IP' );
			$forwarded = self::header_ip( 'HTTP_X_FORWARDED_FOR', true );
			$ip        = $real ? $real : ( $forwarded ? $forwarded : $remote );
		}
		return (string) apply_filters( 'lejek_client_ip', $ip, $remote );
	}

	/**
	 * Liczy próbę i mówi, czy limit został przekroczony.
	 *
	 * @param string $bucket  Nazwa limitu, np. 'checkout'.
	 * @param int    $limit   Ile prób w oknie z jednego adresu klienta.
	 * @param int    $window  Długość okna w sekundach.
	 * @param int    $ceiling Twardy limit na adres połączenia (REMOTE_ADDR) – na wypadek, gdyby pośrednik
	 *                        przepuszczał nagłówki od klienta. 0 = bez.
	 */
	public static function over_limit( $bucket, $limit, $window = HOUR_IN_SECONDS, $ceiling = 0 ) {
		$slot = (int) floor( time() / $window );
		$over = self::count( 'lejek_rl_' . $bucket . '_' . md5( self::client_ip() . '|' . $slot ), $window ) > $limit;
		if ( $ceiling ) {
			$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$over   = self::count( 'lejek_rlc_' . $bucket . '_' . md5( $remote . '|' . $slot ), $window ) > $ceiling || $over;
		}
		return $over;
	}

	/** Czy limit jest już przekroczony (bez liczenia tej próby). */
	public static function blocked( $bucket, $limit, $window = HOUR_IN_SECONDS ) {
		$slot = (int) floor( time() / $window );
		return (int) get_transient( 'lejek_rl_' . $bucket . '_' . md5( self::client_ip() . '|' . $slot ) ) > $limit;
	}

	private static function count( $key, $window ) {
		$n = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, $window );
		return $n;
	}

	/** Limit dla całej strony (np. zapis wejść z wszystkich adresów razem). */
	public static function over_global( $bucket, $limit, $window = MINUTE_IN_SECONDS ) {
		return self::count( 'lejek_rlg_' . $bucket . '_' . (int) floor( time() / $window ), $window ) > $limit;
	}

	/* ---------- Ostrzeżenia ---------- */

	public static function alerts() {
		$a = get_option( self::ALERTS, array() );
		return is_array( $a ) ? $a : array();
	}

	public static function raise( $type, $message, $mail = false ) {
		$alerts          = self::alerts();
		$alerts[ $type ] = array(
			't' => time(),
			'm' => mb_substr( (string) $message, 0, 500 ),
		);
		update_option( self::ALERTS, $alerts, true );

		if ( $mail && ! get_transient( 'lejek_alert_mail_' . $type ) ) {
			set_transient( 'lejek_alert_mail_' . $type, 1, self::MAIL_EVERY );
			$to = Lejek_Settings::get( 'notify_email' );
			if ( $to ) {
				wp_mail(
					$to,
					'[' . wp_parse_url( home_url(), PHP_URL_HOST ) . '] Kasa Stripe może nie działać',
					$message . "\n\nSzczegóły i ustawienia: " . admin_url( 'admin.php?page=lejek-settings' ) . "\n\nKolejny taki e-mail przyjdzie najwcześniej za 6 godzin."
				);
			}
		}
	}

	public static function clear( $type ) {
		$alerts = self::alerts();
		if ( isset( $alerts[ $type ] ) ) {
			unset( $alerts[ $type ] );
			update_option( self::ALERTS, $alerts, true );
		}
	}

	/** Stripe odrzucił klucz (401) albo uprawnienie / adres IP (403). */
	public static function stripe_rejected( $code, $message, $mode ) {
		self::raise(
			'stripe',
			sprintf(
				"Stripe odrzucił zapytanie wtyczki Lejek (tryb %s, HTTP %d): %s\n\nNajczęstsze przyczyny: hosting zmienił adres IP serwera, a klucz Stripe jest ograniczony do starego IP; klucz został usunięty albo nie ma potrzebnego uprawnienia. Dopóki tego nie poprawisz, klienci mogą nie móc zapłacić.",
				$mode,
				(int) $code,
				$message
			),
			true
		);
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( false === strpos( $screen->id, 'lejek' ) && 'dashboard' !== $screen->id && Lejek_Products::CPT !== $screen->post_type ) ) {
			return;
		}
		foreach ( self::alerts() as $type => $a ) {
			?>
			<div class="notice notice-error">
				<p><strong>Lejek:</strong> <?php echo nl2br( esc_html( $a['m'] ) ); ?> <span class="lejek-muted">(<?php echo esc_html( wp_date( 'j M Y, H:i', (int) $a['t'] ) ); ?>)</span></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="lejek_dismiss_alert">
					<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
					<?php wp_nonce_field( 'lejek_dismiss_alert' ); ?>
					<p><button type="submit" class="button">Poprawione, ukryj</button></p>
				</form>
			</div>
			<?php
		}
	}

	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lejek_dismiss_alert' );
		self::clear( isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=lejek' ) );
		exit;
	}
}
