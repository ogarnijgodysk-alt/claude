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

	/**
	 * Identyfikator klienta do limitów. Za Cloudflare wszyscy przychodzą z kilku adresów Cloudflare,
	 * więc dokładamy nagłówek CF-Connecting-IP – inaczej limit blokowałby prawdziwych klientów.
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$cf = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				$ip .= '|' . $cf;
			}
		}
		return (string) apply_filters( 'lejek_client_ip', $ip );
	}

	/**
	 * Liczy próbę i mówi, czy limit został przekroczony.
	 *
	 * @param string $bucket Nazwa limitu, np. 'checkout'.
	 * @param int    $limit  Ile prób w oknie.
	 * @param int    $window Długość okna w sekundach.
	 */
	public static function over_limit( $bucket, $limit, $window = HOUR_IN_SECONDS ) {
		$slot = (int) floor( time() / $window );
		$key  = 'lejek_rl_' . $bucket . '_' . md5( self::client_ip() . '|' . $slot );
		$n    = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, $window );
		return $n > $limit;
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
