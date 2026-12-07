<?php
defined( 'ABSPATH' ) || exit;

/**
 * Menu „Lejek” w panelu, komunikaty, lista kontrolna konfiguracji i ekran statystyk.
 */
class Lejek_Admin {

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'menu_settings' ), 11 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'db_notice' ) );
		add_action( 'admin_post_lejek_fix_postmeta', array( __CLASS__, 'fix_postmeta' ) );
	}

	/**
	 * Ostrzeżenie, gdy licznik tabeli wp_postmeta jest za największym numerem wiersza (baza odrzuca część zapisów
	 * ustawień stron, produktów i ankiet – także innych wtyczek). Naprawa jednym przyciskiem.
	 */
	public static function db_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_lejek_screen() ) {
			return;
		}
		$c = Lejek_DB::postmeta_counter();
		if ( ! $c['behind'] ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p><strong>Lejek:</strong> licznik w tabeli bazy <code>wp_postmeta</code> (ustawienia stron, produktów, ankiet) jest przestawiony:
				następny numer <?php echo (int) $c['auto_increment']; ?>, a największy istniejący <?php echo (int) $c['max_id']; ?>.
				Przez to baza po cichu odrzuca część zapisów – także w edytorze i innych wtyczkach. Zdarza się to po przeniesieniu strony między serwerami.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lejek_fix_postmeta">
				<?php wp_nonce_field( 'lejek_fix_postmeta' ); ?>
				<p><button type="submit" class="button button-primary">Napraw licznik</button>
					<span class="description">Ustawia licznik za największym numerem. Nie zmienia ani nie usuwa żadnych danych.</span></p>
			</form>
		</div>
		<?php
	}

	public static function fix_postmeta() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lejek_fix_postmeta' );
		$c = Lejek_DB::repair_postmeta_counter();
		Lejek_Agent::log( 'Naprawiono licznik wp_postmeta', 'następny numer: ' . (int) $c['auto_increment'] . ', największy: ' . (int) $c['max_id'], wp_get_current_user()->user_login );
		self::flash( $c['behind'] ? 'Nie udało się naprawić licznika – napisz do hostingu, że tabela wp_postmeta ma AUTO_INCREMENT mniejszy niż MAX(meta_id).' : 'Licznik naprawiony. Zapisy ustawień powinny teraz działać za każdym razem.', $c['behind'] ? 'error' : 'success' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=lejek-settings' ) );
		exit;
	}

	public static function menu() {
		add_menu_page( 'Lejek', 'Lejek', 'manage_options', 'lejek', array( __CLASS__, 'render_stats' ), 'dashicons-filter', 56 );
		add_submenu_page( 'lejek', 'Statystyki', 'Statystyki', 'manage_options', 'lejek', array( __CLASS__, 'render_stats' ) );
		$new    = Lejek_Orders::count_new();
		$bubble = $new ? ' <span class="awaiting-mod">' . (int) $new . '</span>' : '';
		add_submenu_page( 'lejek', 'Zamówienia', 'Zamówienia' . $bubble, 'manage_options', 'lejek-orders', array( 'Lejek_Orders', 'render_page' ) );
		add_submenu_page( 'lejek', 'Leady', 'Leady', 'manage_options', 'lejek-leads', array( 'Lejek_Leads', 'render_page' ) );
	}

	public static function menu_settings() {
		add_submenu_page( 'lejek', 'Kalendarz rozmów', 'Kalendarz', 'manage_options', 'lejek-calendar', array( 'Lejek_Calendar', 'render_admin' ) );
		add_submenu_page( 'lejek', 'Przekierowania', 'Przekierowania', 'manage_options', 'lejek-redirects', array( 'Lejek_Redirects', 'render_page' ) );
		add_submenu_page( 'lejek', 'Ustawienia', 'Ustawienia', 'manage_options', 'lejek-settings', array( 'Lejek_Settings', 'render' ) );
	}

	private static function is_lejek_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return false !== strpos( $screen->id, 'lejek' ) || in_array( $screen->post_type, array( Lejek_Products::CPT, Lejek_Forms::CPT ), true );
	}

	public static function assets() {
		if ( ! self::is_lejek_screen() ) {
			return;
		}
		wp_enqueue_style( 'lejek-admin', LEJEK_URL . 'assets/admin.css', array(), LEJEK_VERSION );
		wp_enqueue_script( 'lejek-admin', LEJEK_URL . 'assets/admin.js', array(), LEJEK_VERSION, true );
		wp_localize_script(
			'lejek-admin',
			'LejekAdmin',
			array(
				'rest'  => esc_url_raw( rest_url() ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/* ---------- Komunikaty po przekierowaniu ---------- */

	public static function flash( $message, $type = 'success' ) {
		$key   = 'lejek_flash_' . get_current_user_id();
		$queue = get_transient( $key );
		$queue = is_array( $queue ) ? $queue : array();
		$queue[] = array(
			'm' => $message,
			't' => $type,
		);
		set_transient( $key, $queue, 120 );
	}

	public static function render_flash() {
		$key   = 'lejek_flash_' . get_current_user_id();
		$queue = get_transient( $key );
		if ( ! is_array( $queue ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $queue as $item ) {
			$type = in_array( $item['t'], array( 'success', 'error', 'warning', 'info' ), true ) ? $item['t'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $item['m'] ) . '</p></div>';
		}
	}

	/* ---------- Lista kontrolna ---------- */

	private static function checklist() {
		$mode  = Lejek_Settings::mode();
		$items = array(
			array( '' !== Lejek_Settings::secret_key(), 'Klucz tajny Stripe (' . $mode . ')', admin_url( 'admin.php?page=lejek-settings' ) ),
			array( '' !== Lejek_Settings::webhook_secret( $mode ), 'Webhook Stripe (' . $mode . ')', admin_url( 'admin.php?page=lejek-settings' ) ),
			array( (bool) Lejek_Settings::get( 'thankyou_page' ), 'Strona podziękowania z kodem [lejek_thankyou]', admin_url( 'admin.php?page=lejek-settings' ) ),
			array( (bool) wp_count_posts( Lejek_Products::CPT )->publish, 'Co najmniej jeden opublikowany produkt', admin_url( 'post-new.php?post_type=' . Lejek_Products::CPT ) ),
		);
		$missing = array_filter(
			$items,
			function ( $i ) {
				return ! $i[0];
			}
		);
		if ( ! $missing ) {
			return;
		}
		echo '<div class="lejek-card lejek-setup"><h2>Do skonfigurowania</h2><ul>';
		foreach ( $items as $i ) {
			echo '<li>' . ( $i[0] ? '<span class="lejek-ok">✓</span> ' . esc_html( $i[1] ) : '<span class="lejek-err">✗</span> <a href="' . esc_url( $i[2] ) . '">' . esc_html( $i[1] ) . '</a>' ) . '</li>';
		}
		echo '</ul></div>';
	}

	/* ---------- Statystyki ---------- */

	/**
	 * Liczby do ekranu statystyk i dla Claude: przychód, zamówienia, odwiedzający, lejek, dni, źródła, miejsca.
	 */
	public static function stats_data( $days ) {
		global $wpdb;
		$ev    = Lejek_DB::events();
		$ot    = Lejek_DB::orders();
		$mode  = Lejek_Settings::mode();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$tz    = wp_timezone();
		$off   = (int) $tz->getOffset( new DateTime( 'now', $tz ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$visitors = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT visitor) FROM {$ev} WHERE type = 'view' AND created_at >= %s", $since ) );
		$starts   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev} WHERE type = 'checkout_start' AND created_at >= %s", $since ) );
		$orders   = $wpdb->get_results( $wpdb->prepare( "SELECT amount, currency, status, utm_source, created_at FROM {$ot} WHERE mode = %s AND created_at >= %s", $mode, $since ) );
		$daily_v  = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) d, COUNT(DISTINCT visitor) c FROM {$ev} WHERE type = 'view' AND created_at >= %s GROUP BY d", $off, $since ), OBJECT_K );
		$src_v    = $wpdb->get_results( $wpdb->prepare( "SELECT utm_source s, COUNT(DISTINCT visitor) c FROM {$ev} WHERE type = 'view' AND created_at >= %s GROUP BY utm_source ORDER BY c DESC LIMIT 20", $since ) );
		$renewals = $wpdb->get_results( $wpdb->prepare( 'SELECT amount, refunded, currency, created_at FROM ' . Lejek_DB::payments() . ' WHERE mode = %s AND created_at >= %s', $mode, $since ) );
		$subs     = $wpdb->get_results( $wpdb->prepare( "SELECT recurring_amount, currency, sub_interval, sub_status FROM {$ot} WHERE mode = %s AND kind = 'subscription' AND status <> 'refunded'", $mode ) );
		// phpcs:enable

		$paid    = 0;
		$refunds = 0;
		$revenue = array();
		$daily_r = array();
		$src_o   = array();
		foreach ( $orders as $o ) {
			if ( 'refunded' === $o->status ) {
				++$refunds;
				continue;
			}
			++$paid;
			$revenue[ $o->currency ] = ( isset( $revenue[ $o->currency ] ) ? $revenue[ $o->currency ] : 0 ) + (int) $o->amount;
			$d                       = get_date_from_gmt( $o->created_at, 'Y-m-d' );
			$daily_r[ $d ]           = ( isset( $daily_r[ $d ] ) ? $daily_r[ $d ] : 0 ) + (int) $o->amount;
			$s                       = $o->utm_source ? $o->utm_source : '';
			if ( ! isset( $src_o[ $s ] ) ) {
				$src_o[ $s ] = array(
					'n' => 0,
					'r' => 0,
				);
			}
			++$src_o[ $s ]['n'];
			$src_o[ $s ]['r'] += (int) $o->amount;
		}
		// Odnowienia subskrypcji (pierwsza płatność jest już w zamówieniu).
		$ren_n = 0;
		$ren_r = 0;
		foreach ( $renewals as $p ) {
			$net = max( 0, (int) $p->amount - (int) $p->refunded );
			if ( ! $net ) {
				continue;
			}
			++$ren_n;
			$ren_r                  += $net;
			$revenue[ $p->currency ] = ( isset( $revenue[ $p->currency ] ) ? $revenue[ $p->currency ] : 0 ) + $net;
			$d                       = get_date_from_gmt( $p->created_at, 'Y-m-d' );
			$daily_r[ $d ]           = ( isset( $daily_r[ $d ] ) ? $daily_r[ $d ] : 0 ) + $net;
		}

		arsort( $revenue );
		$cur = $revenue ? array_key_first( $revenue ) : 'usd';

		// Subskrypcje: aktywne i miesięczny przychód cykliczny (MRR) w głównej walucie.
		$sub_active = 0;
		$sub_trial  = 0;
		$mrr        = 0;
		foreach ( $subs as $sb ) {
			if ( 'trialing' === $sb->sub_status ) {
				++$sub_trial;
				continue;
			}
			if ( ! in_array( $sb->sub_status, array( 'active', 'past_due', 'canceling' ), true ) ) {
				continue;
			}
			++$sub_active;
			$parts = explode( ':', (string) $sb->sub_interval );
			$count = isset( $parts[1] ) ? max( 1, (int) $parts[1] ) : 1;
			$per   = array(
				'week'  => 52 / 12,
				'month' => 1,
				'year'  => 1 / 12,
			);
			if ( $sb->currency === $cur ) {
				$mrr += (int) $sb->recurring_amount * ( isset( $per[ $parts[0] ] ) ? $per[ $parts[0] ] : 1 ) / $count;
			}
		}
		if ( ! $revenue && $subs ) {
			$cur = $subs[0]->currency;
		}

		$series = array();
		$now    = new DateTimeImmutable( 'now', $tz );
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d        = $now->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
			$series[] = array(
				'date'     => $d,
				'visitors' => isset( $daily_v[ $d ] ) ? (int) $daily_v[ $d ]->c : 0,
				'revenue'  => isset( $daily_r[ $d ] ) ? $daily_r[ $d ] : 0,
			);
		}

		$sources = array();
		foreach ( $src_v as $r ) {
			$sources[ (string) $r->s ] = array(
				'source'   => (string) $r->s,
				'visitors' => (int) $r->c,
				'orders'   => 0,
				'revenue'  => 0,
			);
		}
		foreach ( $src_o as $s => $v ) {
			if ( ! isset( $sources[ $s ] ) ) {
				$sources[ $s ] = array(
					'source'   => (string) $s,
					'visitors' => 0,
					'orders'   => 0,
					'revenue'  => 0,
				);
			}
			$sources[ $s ]['orders']  = $v['n'];
			$sources[ $s ]['revenue'] = $v['r'];
		}

		$spots    = array();
		$products = get_posts(
			array(
				'post_type'   => Lejek_Products::CPT,
				'post_status' => 'publish',
				'numberposts' => 50,
			)
		);
		foreach ( $products as $p ) {
			$av = Lejek_Products::availability( $p->ID );
			if ( ! $av['capacity'] || ! empty( $av['single_use'] ) ) {
				continue;
			}
			$spots[] = array(
				'product_id'    => (int) $p->ID,
				'title'         => get_the_title( $p ),
				'month'         => $av['month'],
				'sold'          => $av['sold'],
				'capacity'      => $av['capacity'],
				'left'          => (int) $av['left'],
				'next_month'    => $av['next_month'],
				'reserved_next' => Lejek_Orders::count_slot( $p->ID, $av['next_month'], $mode ),
			);
		}

		return array(
			'days'          => $days,
			'mode'          => $mode,
			'currency'      => $cur,
			'revenue'       => $revenue ? reset( $revenue ) : 0,
			'revenue_label' => Lejek_Products::money( $revenue ? reset( $revenue ) : 0, $cur ),
			'by_currency'   => $revenue,
			'orders'        => $paid,
			'refunds'       => $refunds,
			'visitors'      => $visitors,
			'checkouts'     => $starts,
			'conversion'    => $visitors > 0 ? round( $paid / $visitors * 100, 2 ) : null,
			'daily'         => $series,
			'sources'       => array_values( $sources ),
			'spots'         => $spots,
			'subscriptions' => array(
				'total'            => count( $subs ),
				'active'           => $sub_active,
				'trialing'         => $sub_trial,
				'mrr'              => (int) round( $mrr ),
				'mrr_label'        => Lejek_Products::money( (int) round( $mrr ), $cur ),
				'renewals'         => $ren_n,
				'renewals_revenue' => $ren_r,
			),
		);
	}

	public static function render_stats() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$days = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$st   = self::stats_data( $days );

		$mode     = $st['mode'];
		$cur      = $st['currency'];
		$rev_main = $st['revenue'];
		$paid     = $st['orders'];
		$refunds  = $st['refunds'];
		$visitors = $st['visitors'];
		$starts   = $st['checkouts'];
		$series   = $st['daily'];
		$max_r    = max( 1, max( array_column( $series, 'revenue' ) ) );

		$pct = function ( $a, $b ) {
			return $b > 0 ? number_format_i18n( $a / $b * 100, 1 ) . '%' : '—';
		};
		$base = admin_url( 'admin.php?page=lejek' );
		?>
		<div class="wrap lejek-wrap">
			<h1 class="wp-heading-inline">Statystyki</h1>
			<?php if ( 'test' === $mode ) : ?><span class="lejek-badge-test">tryb testowy – liczymy zamówienia testowe</span><?php endif; ?>
			<hr class="wp-header-end">
			<?php self::render_flash(); ?>
			<?php self::checklist(); ?>

			<p class="lejek-range">
				<?php foreach ( array( 7, 30, 90 ) as $r ) : ?>
					<a class="button <?php echo $r === $days ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'range', $r, $base ) ); ?>"><?php echo (int) $r; ?> dni</a>
				<?php endforeach; ?>
			</p>

			<div class="lejek-kpis">
				<div class="lejek-kpi"><span>Przychód</span><strong><?php echo esc_html( Lejek_Products::money( $rev_main, $cur ) ); ?></strong></div>
				<div class="lejek-kpi"><span>Zamówienia</span><strong><?php echo (int) $paid; ?></strong><?php echo $refunds ? '<em>zwroty: ' . (int) $refunds . '</em>' : ''; ?></div>
				<div class="lejek-kpi"><span>Odwiedzający</span><strong><?php echo esc_html( number_format_i18n( $visitors ) ); ?></strong></div>
				<div class="lejek-kpi"><span>Konwersja (odwiedzający → zakup)</span><strong><?php echo esc_html( $pct( $paid, $visitors ) ); ?></strong></div>
			</div>

			<?php $sb = $st['subscriptions']; ?>
			<?php if ( $sb['total'] ) : ?>
				<div class="lejek-kpis">
					<div class="lejek-kpi"><span>Aktywne subskrypcje</span><strong><?php echo (int) $sb['active']; ?></strong><?php echo $sb['trialing'] ? '<em>przed pierwszą płatnością: ' . (int) $sb['trialing'] . '</em>' : ''; ?></div>
					<div class="lejek-kpi"><span>Przychód miesięczny z subskrypcji (MRR)</span><strong><?php echo esc_html( $sb['mrr_label'] ); ?></strong></div>
					<div class="lejek-kpi"><span>Odnowienia w okresie</span><strong><?php echo (int) $sb['renewals']; ?></strong><em><?php echo esc_html( Lejek_Products::money( $sb['renewals_revenue'], $cur ) ); ?> (wliczone w przychód)</em></div>
				</div>
			<?php endif; ?>

			<div class="lejek-card">
				<h2>Przychód dziennie</h2>
				<div class="lejek-bars" role="img" aria-label="Przychód dziennie z ostatnich <?php echo (int) $days; ?> dni">
					<?php foreach ( $series as $p ) : ?>
						<span class="lejek-bar" title="<?php echo esc_attr( wp_date( 'j M', strtotime( $p['date'] . ' 12:00:00' ) ) . ': ' . Lejek_Products::money( $p['revenue'], $cur ) . ' · ' . $p['visitors'] . ' odw.' ); ?>"><i style="height:<?php echo esc_attr( round( $p['revenue'] / $max_r * 100, 1 ) ); ?>%"></i></span>
					<?php endforeach; ?>
				</div>
				<p class="lejek-muted">Najedź na słupek, żeby zobaczyć dzień.</p>
			</div>

			<div class="lejek-cols">
				<div class="lejek-card">
					<h2>Lejek – gdzie odpadają klienci</h2>
					<?php
					$steps = array(
						array( 'Odwiedzający', $visitors ),
						array( 'Rozpoczęli płatność', $starts ),
						array( 'Zapłacili', $paid ),
					);
					$top   = max( 1, $visitors, $starts, $paid );
					foreach ( $steps as $i => $step ) :
						?>
						<?php if ( $i > 0 && $steps[ $i - 1 ][1] > 0 ) : ?>
							<p class="lejek-drop">↓ <?php echo esc_html( $pct( max( 0, $steps[ $i - 1 ][1] - $step[1] ), $steps[ $i - 1 ][1] ) ); ?> odpada</p>
						<?php endif; ?>
						<div class="lejek-step"><span><?php echo esc_html( $step[0] ); ?></span><strong><?php echo esc_html( number_format_i18n( $step[1] ) ); ?></strong></div>
						<div class="lejek-meter"><i style="width:<?php echo esc_attr( max( 0.5, round( $step[1] / $top * 100, 1 ) ) ); ?>%"></i></div>
					<?php endforeach; ?>
				</div>

				<div class="lejek-card">
					<h2>Miejsca w miesiącu</h2>
					<?php foreach ( $st['spots'] as $sp ) : ?>
						<div class="lejek-step"><span><?php echo esc_html( $sp['title'] ); ?></span><strong><?php echo esc_html( $sp['sold'] . ' z ' . $sp['capacity'] ); ?></strong></div>
						<div class="lejek-meter"><i style="width:<?php echo esc_attr( round( min( 1, $sp['sold'] / $sp['capacity'] ) * 100, 1 ) ); ?>%"></i></div>
						<p class="lejek-muted"><?php echo esc_html( $sp['month'] ); ?> · zostało <?php echo (int) $sp['left']; ?><?php echo $sp['reserved_next'] ? ' · rezerwacje na ' . esc_html( $sp['next_month'] ) . ': ' . (int) $sp['reserved_next'] : ''; ?></p>
					<?php endforeach; ?>
					<?php if ( ! $st['spots'] ) : ?>
						<p class="lejek-muted">Żaden produkt nie ma limitu miejsc.</p>
					<?php endif; ?>
				</div>
			</div>

			<div class="lejek-card">
				<h2>Źródła ruchu</h2>
				<table class="widefat striped">
					<thead><tr><th>Źródło</th><th>Odwiedzający</th><th>Zakupy</th><th>Konwersja</th><th>Przychód</th></tr></thead>
					<tbody>
					<?php if ( ! $st['sources'] ) : ?>
						<tr><td colspan="5">Brak danych w tym okresie.</td></tr>
					<?php endif; ?>
					<?php foreach ( $st['sources'] as $v ) : ?>
						<tr>
							<td><?php echo esc_html( '' === $v['source'] ? 'bezpośrednie' : $v['source'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $v['visitors'] ) ); ?></td>
							<td><?php echo (int) $v['orders']; ?></td>
							<td><?php echo esc_html( $pct( $v['orders'], $v['visitors'] ) ); ?></td>
							<td><?php echo esc_html( Lejek_Products::money( $v['revenue'], $cur ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="lejek-muted">Źródło bierzemy z parametru utm_source w linku (np. link w bio: <code>?utm_source=instagram</code>), a gdy go nie ma – ze strony, z której ktoś przyszedł.</p>
			</div>
		</div>
		<?php
	}
}
