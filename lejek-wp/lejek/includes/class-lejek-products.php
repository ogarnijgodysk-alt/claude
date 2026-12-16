<?php
defined( 'ABSPATH' ) || exit;

/**
 * Produkty: cena, waluta, limit miejsc w miesiącu, synchronizacja ze Stripe, link do kasy.
 */
class Lejek_Products {

	const CPT        = 'lejek_product';
	const CURRENCIES = array( 'usd', 'eur', 'pln', 'gbp' );
	/** Okres subskrypcji => największa liczba okresów (Stripe pozwala na maks. 3 lata). */
	const INTERVALS = array(
		'week'  => 156,
		'month' => 36,
		'year'  => 3,
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::CPT, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	public static function register() {
		$cap = 'manage_options';
		register_post_type(
			self::CPT,
			array(
				'labels'       => array(
					'name'          => 'Produkty',
					'singular_name' => 'Produkt',
					'add_new'       => 'Dodaj produkt',
					'add_new_item'  => 'Nowy produkt',
					'edit_item'     => 'Edytuj produkt',
					'all_items'     => 'Produkty',
					'search_items'  => 'Szukaj produktów',
					'not_found'     => 'Brak produktów',
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'lejek',
				'show_in_rest' => false,
				'supports'     => array( 'title' ),
				'map_meta_cap' => false,
				'capabilities' => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_published_posts' => $cap,
					'edit_published_posts'   => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'create_posts'           => $cap,
				),
			)
		);
	}

	/* ---------- Dane produktu ---------- */

	public static function price( $id ) {
		return (int) get_post_meta( $id, '_lejek_price', true );
	}

	public static function currency( $id ) {
		$c = get_post_meta( $id, '_lejek_currency', true );
		return in_array( $c, self::CURRENCIES, true ) ? $c : 'usd';
	}

	public static function limit( $id ) {
		return max( 0, (int) get_post_meta( $id, '_lejek_limit', true ) );
	}

	public static function reservations( $id ) {
		return '0' !== (string) get_post_meta( $id, '_lejek_reservations', true );
	}

	public static function slug( $id ) {
		$slug = get_post_meta( $id, '_lejek_slug', true );
		return $slug ? $slug : sanitize_title( get_the_title( $id ) );
	}

	public static function type( $id ) {
		return 'subscription' === get_post_meta( $id, '_lejek_type', true ) ? 'subscription' : 'one_time';
	}

	public static function is_subscription( $id ) {
		return 'subscription' === self::type( $id );
	}

	public static function interval( $id ) {
		$i = get_post_meta( $id, '_lejek_interval', true );
		return isset( self::INTERVALS[ $i ] ) ? $i : 'month';
	}

	public static function interval_count( $id ) {
		$n = (int) get_post_meta( $id, '_lejek_interval_count', true );
		return max( 1, min( self::INTERVALS[ self::interval( $id ) ], $n ? $n : 1 ) );
	}

	/** Opłata startowa w centach (tylko subskrypcje). */
	public static function setup_fee( $id ) {
		return self::is_subscription( $id ) ? max( 0, (int) get_post_meta( $id, '_lejek_setup_fee', true ) ) : 0;
	}

	/** Po ilu dniach od zakupu rusza płatność cykliczna (0 = od razu). */
	public static function trial_days( $id ) {
		return self::is_subscription( $id ) ? max( 0, min( 730, (int) get_post_meta( $id, '_lejek_trial_days', true ) ) ) : 0;
	}

	/** Link jednorazowy: działa do pierwszej opłaconej płatności. */
	public static function single_use( $id ) {
		return (bool) get_post_meta( $id, '_lejek_single_use', true );
	}

	/** „co miesiąc”, „co 3 miesiące”, „co 5 tygodni”. */
	public static function interval_label( $interval, $count ) {
		$count = max( 1, (int) $count );
		$forms = array(
			'week'  => array( 'tydzień', 'tygodnie', 'tygodni' ),
			'month' => array( 'miesiąc', 'miesiące', 'miesięcy' ),
			'year'  => array( 'rok', 'lata', 'lat' ),
		);
		$f = isset( $forms[ $interval ] ) ? $forms[ $interval ] : $forms['month'];
		if ( 1 === $count ) {
			return 'co ' . $f[0];
		}
		$few = $count % 10 >= 2 && $count % 10 <= 4 && ( $count % 100 < 12 || $count % 100 > 14 );
		return 'co ' . $count . ' ' . ( $few ? $f[1] : $f[2] );
	}

	/** Pełny opis ceny, np. „$99.00 co miesiąc + opłata startowa $500.00, pierwsza płatność cykliczna po 30 dniach”. */
	public static function price_label( $id ) {
		$cur   = self::currency( $id );
		$label = self::money( self::price( $id ), $cur );
		if ( ! self::is_subscription( $id ) ) {
			return $label;
		}
		$label .= ' ' . self::interval_label( self::interval( $id ), self::interval_count( $id ) );
		if ( self::setup_fee( $id ) ) {
			$label .= ' + opłata startowa ' . self::money( self::setup_fee( $id ), $cur );
		}
		if ( self::trial_days( $id ) ) {
			$label .= ', pierwsza płatność cykliczna po ' . self::trial_days( $id ) . ' dniach';
		}
		return $label;
	}

	public static function get_by_slug( $slug ) {
		$posts = get_posts(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'numberposts' => 1,
				'meta_key'    => '_lejek_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $posts ? $posts[0] : null;
	}

	public static function buy_url( $id ) {
		return add_query_arg( 'lejek_checkout', self::slug( $id ), home_url( '/' ) );
	}

	/**
	 * 0.6.9: strony z ofertą tego produktu (link do kasy ?lejek_checkout=… albo [lejek_buy_url product="…"]
	 * w treści, albo strona o tym samym adresie co produkt). Każda osoba ma własny produkt, więc to jej strona.
	 *
	 * @return int[]
	 */
	public static function offer_pages( $id ) {
		global $wpdb;
		$slug = self::slug( $id );
		if ( '' === $slug ) {
			return array();
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID, post_name, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','private') AND ( post_name = %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 30",
				$slug,
				'%' . $wpdb->esc_like( 'lejek_checkout=' . $slug ) . '%',
				'%' . $wpdb->esc_like( 'lejek_buy_url' ) . '%'
			)
		);
		$q   = preg_quote( $slug, '/' );
		$ids = array();
		foreach ( (array) $rows as $r ) {
			if ( $r->post_name === $slug
				|| preg_match( '/lejek_checkout=' . $q . '(?![a-z0-9-])/', $r->post_content )
				|| preg_match( '/\[lejek_buy_url[^\]]*product\s*=\s*["\']?' . $q . '(?![a-z0-9-])/', $r->post_content ) ) {
				$ids[] = (int) $r->ID;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * 0.6.9: czy klient otworzył stronę z ofertą, zaczął płatność (kliknął przycisk kasy) i zapłacił.
	 * Otwarcia liczymy z przeglądarki (bez zalogowanych redaktorów, jedno na osobę na 30 minut).
	 */
	public static function funnel( $id ) {
		global $wpdb;
		$t     = Lejek_DB::events();
		$iso   = function ( $v ) {
			return $v ? gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $v . ' UTC' ) ) : null;
		};
		$pages = self::offer_pages( $id );
		$out   = array(
			'pages'           => $pages,
			'views'           => 0,
			'visitors'        => 0,
			'first_view'      => null,
			'last_view'       => null,
			'checkout_starts' => 0,
			'first_checkout'  => null,
			'last_checkout'   => null,
			'purchases'       => 0,
			'last_purchase'   => null,
		);
		if ( $pages ) {
			$in = implode( ',', array_map( 'intval', $pages ) );
			$v  = $wpdb->get_row( "SELECT COUNT(*) n, COUNT(DISTINCT visitor) u, MIN(created_at) a, MAX(created_at) b FROM {$t} WHERE type = 'view' AND page_id IN ({$in})" ); // phpcs:ignore WordPress.DB
			if ( $v ) {
				$out['views']      = (int) $v->n;
				$out['visitors']   = (int) $v->u;
				$out['first_view'] = $iso( $v->a );
				$out['last_view']  = $iso( $v->b );
			}
		}
		$c = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, MIN(created_at) a, MAX(created_at) b FROM {$t} WHERE type = 'checkout_start' AND product_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( $c ) {
			$out['checkout_starts'] = (int) $c->n;
			$out['first_checkout']  = $iso( $c->a );
			$out['last_checkout']   = $iso( $c->b );
		}
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, MAX(created_at) b FROM {$t} WHERE type = 'purchase' AND product_id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( $p ) {
			$out['purchases']     = (int) $p->n;
			$out['last_purchase'] = $iso( $p->b );
		}
		return $out;
	}

	public static function thankyou_url( $id ) {
		$page = (int) get_post_meta( $id, '_lejek_thankyou', true );
		if ( ! $page ) {
			$page = (int) Lejek_Settings::get( 'thankyou_page' );
		}
		$url = $page ? get_permalink( $page ) : '';
		return $url ? $url : home_url( '/' );
	}

	public static function money( $cents, $currency ) {
		$symbols = array(
			'usd' => '$',
			'eur' => '€',
			'gbp' => '£',
		);
		$amount = number_format( $cents / 100, 2, '.', ',' );
		return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $amount : $amount . ' ' . strtoupper( $currency );
	}

	/* ---------- Limit miejsc ---------- */

	/** Klucze miesięcy w strefie czasowej strony: [bieżący, następny], np. ['2026-11', '2026-12']. */
	public static function month_keys() {
		$now = new DateTimeImmutable( 'now', wp_timezone() );
		return array( $now->format( 'Y-m' ), $now->modify( 'first day of next month' )->format( 'Y-m' ) );
	}

	/**
	 * Ile miejsc zostało i do którego miesiąca trafi kolejne zamówienie.
	 * slot = bieżący miesiąc, następny (rezerwacja) albo null (wyprzedane).
	 */
	public static function availability( $id ) {
		list( $month, $next ) = self::month_keys();
		$limit = self::limit( $id );
		$mode  = Lejek_Settings::mode();

		if ( self::single_use( $id ) ) {
			$used = Lejek_Orders::count_product( $id, $mode );
			return array(
				'capacity'   => 1,
				'sold'       => $used,
				'left'       => $used ? 0 : 1,
				'slot'       => $used ? null : $month,
				'month'      => $month,
				'next_month' => $next,
				'single_use' => true,
			);
		}

		$sold = Lejek_Orders::count_slot( $id, $month, $mode );

		if ( 0 === $limit ) {
			return array(
				'capacity'   => 0,
				'sold'       => $sold,
				'left'       => null,
				'slot'       => $month,
				'month'      => $month,
				'next_month' => $next,
			);
		}

		$left = max( 0, $limit - $sold );
		$slot = null;
		if ( $left > 0 ) {
			$slot = $month;
		} elseif ( self::reservations( $id ) && Lejek_Orders::count_slot( $id, $next, $mode ) < $limit ) {
			$slot = $next;
		}

		return array(
			'capacity'   => $limit,
			'sold'       => $sold,
			'left'       => $left,
			'slot'       => $slot,
			'month'      => $month,
			'next_month' => $next,
		);
	}

	/* ---------- Stripe ---------- */

	public static function reset_stripe( $id, $mode = null ) {
		$mode = $mode ? $mode : Lejek_Settings::mode();
		$map  = get_post_meta( $id, '_lejek_stripe', true );
		if ( is_array( $map ) && isset( $map[ $mode ] ) ) {
			unset( $map[ $mode ] );
			update_post_meta( $id, '_lejek_stripe', $map );
		}
	}

	/**
	 * Zakłada produkt i cenę w Stripe (osobno dla trybu testowego i na żywo) albo aktualizuje je po zmianie.
	 *
	 * @return string|WP_Error ID ceny w Stripe.
	 */
	public static function ensure_stripe_price( $id, $mode = null, $retry = true ) {
		$mode   = $mode ? $mode : Lejek_Settings::mode();
		$amount = self::price( $id );
		$cur    = self::currency( $id );
		$name   = get_the_title( $id );
		if ( $amount <= 0 ) {
			return new WP_Error( 'lejek_price', 'Produkt nie ma ustawionej ceny.' );
		}

		$map = get_post_meta( $id, '_lejek_stripe', true );
		$map = is_array( $map ) ? $map : array();
		$m   = isset( $map[ $mode ] ) ? $map[ $mode ] : array();

		if ( empty( $m['product'] ) ) {
			$p = Lejek_Stripe::request(
				'POST',
				'products',
				array(
					'name'     => $name,
					'metadata' => array(
						'lejek_id'   => $id,
						'lejek_site' => Lejek_Orders::site_host(),
					),
				),
				$mode
			);
			if ( is_wp_error( $p ) ) {
				return $p;
			}
			$m = array(
				'product' => $p['id'],
				'name'    => $name,
			);
		} elseif ( ! isset( $m['name'] ) || $m['name'] !== $name ) {
			$r = Lejek_Stripe::request( 'POST', 'products/' . rawurlencode( $m['product'] ), array( 'name' => $name ), $mode );
			if ( is_wp_error( $r ) ) {
				if ( $retry && false !== stripos( $r->get_error_message(), 'No such product' ) ) {
					self::reset_stripe( $id, $mode );
					return self::ensure_stripe_price( $id, $mode, false );
				}
				return $r;
			}
			$m['name'] = $name;
		}

		$recurring = self::is_subscription( $id ) ? self::interval( $id ) . ':' . self::interval_count( $id ) : '';
		if ( empty( $m['price'] ) || (int) $m['amount'] !== $amount || $m['currency'] !== $cur || ( isset( $m['recurring'] ) ? $m['recurring'] : '' ) !== $recurring ) {
			$params = array(
				'product'     => $m['product'],
				'unit_amount' => $amount,
				'currency'    => $cur,
			);
			if ( $recurring ) {
				// Nowa cena dotyczy tylko nowych subskrybentów – obecni płacą dalej po starej.
				$params['recurring'] = array(
					'interval'       => self::interval( $id ),
					'interval_count' => self::interval_count( $id ),
				);
			}
			$pr = Lejek_Stripe::request( 'POST', 'prices', $params, $mode );
			if ( is_wp_error( $pr ) ) {
				if ( $retry && false !== stripos( $pr->get_error_message(), 'No such product' ) ) {
					self::reset_stripe( $id, $mode );
					return self::ensure_stripe_price( $id, $mode, false );
				}
				return $pr;
			}
			if ( ! empty( $m['price'] ) ) {
				Lejek_Stripe::request( 'POST', 'prices/' . rawurlencode( $m['price'] ), array( 'active' => false ), $mode );
			}
			$m['price']     = $pr['id'];
			$m['amount']    = $amount;
			$m['currency']  = $cur;
			$m['recurring'] = $recurring;
		}

		$map[ $mode ] = $m;
		update_post_meta( $id, '_lejek_stripe', $map );
		return $m['price'];
	}

	/**
	 * Cena opłaty startowej w Stripe (osobny produkt „… – Setup fee”, żeby klient widział w kasie dwie pozycje).
	 *
	 * @return string|WP_Error|null ID ceny albo null, gdy produkt nie ma opłaty startowej.
	 */
	public static function ensure_setup_price( $id, $mode = null, $retry = true ) {
		$mode = $mode ? $mode : Lejek_Settings::mode();
		$fee  = self::setup_fee( $id );
		if ( ! $fee ) {
			return null;
		}
		$cur  = self::currency( $id );
		$name = get_the_title( $id ) . ' – Setup fee';
		$map  = get_post_meta( $id, '_lejek_stripe', true );
		$map  = is_array( $map ) ? $map : array();
		$m    = isset( $map[ $mode ] ) ? $map[ $mode ] : array();

		if ( empty( $m['setup_product'] ) ) {
			$p = Lejek_Stripe::request(
				'POST',
				'products',
				array(
					'name'     => $name,
					'metadata' => array(
						'lejek_id'    => $id,
						'lejek_site'  => Lejek_Orders::site_host(),
						'lejek_setup' => 1,
					),
				),
				$mode
			);
			if ( is_wp_error( $p ) ) {
				return $p;
			}
			$m['setup_product'] = $p['id'];
			$m['setup_name']    = $name;
			unset( $m['setup_price'] );
		} elseif ( ! isset( $m['setup_name'] ) || $m['setup_name'] !== $name ) {
			$r = Lejek_Stripe::request( 'POST', 'products/' . rawurlencode( $m['setup_product'] ), array( 'name' => $name ), $mode );
			if ( is_wp_error( $r ) ) {
				if ( $retry && false !== stripos( $r->get_error_message(), 'No such product' ) ) {
					return self::reset_setup( $id, $mode );
				}
				return $r;
			}
			$m['setup_name'] = $name;
		}

		if ( empty( $m['setup_price'] ) || (int) $m['setup_amount'] !== $fee || $m['setup_currency'] !== $cur ) {
			$pr = Lejek_Stripe::request(
				'POST',
				'prices',
				array(
					'product'     => $m['setup_product'],
					'unit_amount' => $fee,
					'currency'    => $cur,
				),
				$mode
			);
			if ( is_wp_error( $pr ) ) {
				if ( $retry && false !== stripos( $pr->get_error_message(), 'No such product' ) ) {
					return self::reset_setup( $id, $mode );
				}
				return $pr;
			}
			if ( ! empty( $m['setup_price'] ) ) {
				Lejek_Stripe::request( 'POST', 'prices/' . rawurlencode( $m['setup_price'] ), array( 'active' => false ), $mode );
			}
			$m['setup_price']    = $pr['id'];
			$m['setup_amount']   = $fee;
			$m['setup_currency'] = $cur;
		}

		$map[ $mode ] = $m;
		update_post_meta( $id, '_lejek_stripe', $map );
		return $m['setup_price'];
	}

	/** Zapomina opłatę startową w Stripe (np. po usunięciu produktu w Stripe) i zakłada ją od nowa. */
	private static function reset_setup( $id, $mode ) {
		$map = get_post_meta( $id, '_lejek_stripe', true );
		if ( is_array( $map ) && isset( $map[ $mode ] ) ) {
			foreach ( array( 'setup_product', 'setup_name', 'setup_price', 'setup_amount', 'setup_currency' ) as $k ) {
				unset( $map[ $mode ][ $k ] );
			}
			update_post_meta( $id, '_lejek_stripe', $map );
		}
		return self::ensure_setup_price( $id, $mode, false );
	}

	/* ---------- Ekran edycji ---------- */

	public static function meta_boxes() {
		add_meta_box( 'lejek_product_data', 'Cena i sprzedaż', array( __CLASS__, 'render_meta' ), self::CPT, 'normal', 'high' );
	}

	public static function render_meta( $post ) {
		wp_nonce_field( 'lejek_product_meta', 'lejek_product_nonce' );
		$price  = self::price( $post->ID );
		$cur    = self::currency( $post->ID );
		$limit  = self::limit( $post->ID );
		$res    = self::reservations( $post->ID );
		$slug   = get_post_meta( $post->ID, '_lejek_slug', true );
		$thanks = (int) get_post_meta( $post->ID, '_lejek_thankyou', true );
		$type   = self::type( $post->ID );
		$setup  = (int) get_post_meta( $post->ID, '_lejek_setup_fee', true );
		$error  = get_post_meta( $post->ID, '_lejek_sync_error', true );
		$map    = get_post_meta( $post->ID, '_lejek_stripe', true );
		$mode   = Lejek_Settings::mode();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="lejek_price">Cena</label></th>
				<td>
					<input type="text" id="lejek_price" name="lejek_price" inputmode="decimal" class="lejek-money" value="<?php echo esc_attr( $price ? number_format( $price / 100, 2, '.', '' ) : '' ); ?>" placeholder="47.00">
					<select name="lejek_currency" aria-label="Waluta">
						<?php foreach ( self::CURRENCIES as $c ) : ?>
							<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $cur, $c ); ?>><?php echo esc_html( strtoupper( $c ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description">Kwota jednorazowa albo kwota każdej płatności cyklicznej.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Rodzaj płatności</th>
				<td>
					<label><input type="radio" name="lejek_type" value="one_time" <?php checked( 'one_time', $type ); ?>> Jednorazowa</label><br>
					<label><input type="radio" name="lejek_type" value="subscription" <?php checked( 'subscription', $type ); ?>> Subskrypcja (płatność cykliczna)</label>
					<div class="lejek-sub-fields lejek-box" <?php echo 'subscription' === $type ? '' : 'hidden'; ?>>
						<p><label>Pobieraj co
							<input type="number" min="1" max="156" name="lejek_interval_count" class="small-text" value="<?php echo esc_attr( self::interval_count( $post->ID ) ); ?>"></label>
							<select name="lejek_interval" aria-label="Okres">
								<?php foreach ( array( 'week' => 'tydz.', 'month' => 'mies.', 'year' => 'rok / lata' ) as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( self::interval( $post->ID ), $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p><label>Opłata startowa
							<input type="text" inputmode="decimal" name="lejek_setup_fee" class="lejek-money" value="<?php echo esc_attr( $setup ? number_format( $setup / 100, 2, '.', '' ) : '' ); ?>" placeholder="0.00"></label>
							<span class="description">pobierana od razu przy zakupie; puste = bez opłaty startowej</span></p>
						<p><label>Pierwsza płatność cykliczna po
							<input type="number" min="0" max="730" name="lejek_trial_days" class="small-text" value="<?php echo esc_attr( (int) get_post_meta( $post->ID, '_lejek_trial_days', true ) ); ?>"> dniach</label>
							<span class="description">0 = od razu przy zakupie</span></p>
						<p class="description">Zmiana ceny dotyczy tylko nowych subskrybentów – obecni płacą dalej po starej. Rezygnację klient zrobi sam w portalu klienta Stripe (link w Ustawieniach), a Ty w panelu Stripe.</p>
					</div>
				</td>
			</tr>
			<tr>
				<th scope="row">Link jednorazowy</th>
				<td>
					<label><input type="checkbox" name="lejek_single_use" value="1" <?php checked( self::single_use( $post->ID ) ); ?>> Link działa tylko do pierwszej opłaconej płatności</label>
					<p class="description">Np. indywidualna oferta dla jednego klienta. Pusty „Adres w linku” dostanie losową końcówkę, żeby nikt go nie zgadł.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lejek_slug">Adres w linku</label></th>
				<td>
					<input type="text" id="lejek_slug" name="lejek_slug" class="regular-text" value="<?php echo esc_attr( $slug ); ?>" placeholder="np. ai-creator">
					<p class="description">Krótka nazwa do linku kasy. Tylko małe litery, cyfry i myślniki.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lejek_limit">Limit sprzedaży na miesiąc</label></th>
				<td>
					<input type="number" min="0" id="lejek_limit" name="lejek_limit" class="small-text" value="<?php echo esc_attr( $limit ); ?>"> <span class="description">0 = bez limitu</span>
					<p><label><input type="radio" name="lejek_reservations" value="1" <?php checked( $res ); ?>> Po wyczerpaniu przyjmuj rezerwacje na następny miesiąc</label><br>
					<label><input type="radio" name="lejek_reservations" value="0" <?php checked( ! $res ); ?>> Po wyczerpaniu zablokuj kasę do końca miesiąca</label></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lejek_thankyou">Strona podziękowania</label></th>
				<td>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'lejek_thankyou',
							'id'                => 'lejek_thankyou',
							'selected'          => $thanks,
							'show_option_none'  => '— domyślna z Ustawień —',
							'option_none_value' => 0,
						)
					);
					?>
				</td>
			</tr>
		</table>

		<?php if ( 'publish' === $post->post_status && self::price( $post->ID ) > 0 ) : ?>
			<?php $av = self::availability( $post->ID ); ?>
			<div class="lejek-box">
				<p><strong>Link do kasy</strong> (wstaw go w przyciski na stronie):</p>
				<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( self::buy_url( $post->ID ) ); ?>" onclick="this.select()"></p>
				<?php if ( $av['capacity'] ) : ?>
					<p>Ten miesiąc: <strong><?php echo esc_html( $av['sold'] . ' z ' . $av['capacity'] ); ?></strong> miejsc zajętych (tryb <?php echo esc_html( $mode ); ?>).</p>
				<?php endif; ?>
				<p>Stripe (<?php echo esc_html( $mode ); ?>):
					<?php if ( $error ) : ?>
						<span class="lejek-err">błąd: <?php echo esc_html( $error ); ?></span>
					<?php elseif ( is_array( $map ) && ! empty( $map[ $mode ]['price'] ) ) : ?>
						<span class="lejek-ok">✓ zsynchronizowano (<?php echo esc_html( $map[ $mode ]['price'] ); ?>)</span>
					<?php else : ?>
						<span class="lejek-muted">zsynchronizuje się przy pierwszej płatności</span>
					<?php endif; ?>
				</p>
			</div>
		<?php endif; ?>
		<?php
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['lejek_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lejek_product_nonce'] ) ), 'lejek_product_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$in    = wp_unslash( $_POST );
		$price = self::parse_price( isset( $in['lejek_price'] ) ? $in['lejek_price'] : '' );
		$setup = self::parse_price( isset( $in['lejek_setup_fee'] ) ? $in['lejek_setup_fee'] : '' );
		self::apply_fields(
			$post_id,
			array(
				'type'           => isset( $in['lejek_type'] ) ? sanitize_key( $in['lejek_type'] ) : 'one_time',
				'interval'       => isset( $in['lejek_interval'] ) ? sanitize_key( $in['lejek_interval'] ) : 'month',
				'interval_count' => isset( $in['lejek_interval_count'] ) ? absint( $in['lejek_interval_count'] ) : 1,
				'setup_fee'      => null === $setup ? 0 : $setup,
				'trial_days'     => isset( $in['lejek_trial_days'] ) ? absint( $in['lejek_trial_days'] ) : 0,
				'single_use'     => ! empty( $in['lejek_single_use'] ),
				'price'        => null === $price ? 0 : $price,
				'currency'     => isset( $in['lejek_currency'] ) ? sanitize_key( $in['lejek_currency'] ) : 'usd',
				'limit'        => isset( $in['lejek_limit'] ) ? absint( $in['lejek_limit'] ) : 0,
				'reservations' => ! ( isset( $in['lejek_reservations'] ) && '0' === (string) $in['lejek_reservations'] ),
				'thankyou'     => isset( $in['lejek_thankyou'] ) ? absint( $in['lejek_thankyou'] ) : 0,
				'slug'         => isset( $in['lejek_slug'] ) ? (string) $in['lejek_slug'] : '',
			)
		);
		self::sync_stripe( $post_id );
	}

	/** „47”, „47.00”, „47,5” → grosze/centy. null, gdy to nie jest liczba. */
	public static function parse_price( $value ) {
		$v = str_replace( array( ',', ' ' ), array( '.', '' ), trim( (string) $value ) );
		return ( '' !== $v && is_numeric( $v ) && (float) $v >= 0 ) ? (int) round( (float) $v * 100 ) : null;
	}

	/**
	 * Zapisuje pola produktu. Używa go ekran edycji i połączenie z Claude.
	 * Klucze (każdy opcjonalny): price (centy), currency, limit, reservations (bool), thankyou (ID strony), slug.
	 */
	public static function apply_fields( $post_id, array $f ) {
		if ( isset( $f['price'] ) ) {
			update_post_meta( $post_id, '_lejek_price', max( 0, (int) $f['price'] ) );
		}
		if ( isset( $f['currency'] ) ) {
			update_post_meta( $post_id, '_lejek_currency', in_array( $f['currency'], self::CURRENCIES, true ) ? $f['currency'] : 'usd' );
		}
		if ( isset( $f['limit'] ) ) {
			update_post_meta( $post_id, '_lejek_limit', absint( $f['limit'] ) );
		}
		if ( isset( $f['reservations'] ) ) {
			update_post_meta( $post_id, '_lejek_reservations', $f['reservations'] ? '1' : '0' );
		}
		if ( isset( $f['thankyou'] ) ) {
			update_post_meta( $post_id, '_lejek_thankyou', absint( $f['thankyou'] ) );
		}
		if ( isset( $f['type'] ) ) {
			update_post_meta( $post_id, '_lejek_type', 'subscription' === $f['type'] ? 'subscription' : 'one_time' );
		}
		if ( isset( $f['interval'] ) ) {
			update_post_meta( $post_id, '_lejek_interval', isset( self::INTERVALS[ $f['interval'] ] ) ? $f['interval'] : 'month' );
		}
		if ( isset( $f['interval_count'] ) ) {
			update_post_meta( $post_id, '_lejek_interval_count', max( 1, min( self::INTERVALS[ self::interval( $post_id ) ], (int) $f['interval_count'] ) ) );
		}
		if ( isset( $f['setup_fee'] ) ) {
			update_post_meta( $post_id, '_lejek_setup_fee', max( 0, (int) $f['setup_fee'] ) );
		}
		if ( isset( $f['trial_days'] ) ) {
			update_post_meta( $post_id, '_lejek_trial_days', max( 0, min( 730, (int) $f['trial_days'] ) ) );
		}
		if ( isset( $f['single_use'] ) ) {
			if ( $f['single_use'] ) {
				update_post_meta( $post_id, '_lejek_single_use', 1 );
			} else {
				delete_post_meta( $post_id, '_lejek_single_use' );
			}
		}

		// Adres w linku: podany → podany; brak albo wyczyszczone pole → z nazwy produktu.
		// Link jednorazowy dostaje losową końcówkę i zachowuje ją, gdy pole zostanie puste.
		$wanted  = isset( $f['slug'] ) ? trim( (string) $f['slug'] ) : null;
		$current = (string) get_post_meta( $post_id, '_lejek_slug', true );
		if ( '' !== (string) $wanted ) {
			$slug = self::unique_slug( $post_id, $wanted );
		} elseif ( '' === $current || ( null !== $wanted && ! self::single_use( $post_id ) ) ) {
			$slug = self::unique_slug( $post_id, '' );
		} else {
			return;
		}
		update_post_meta( $post_id, '_lejek_slug', $slug );
	}

	private static function unique_slug( $post_id, $wanted ) {
		$slug = sanitize_title( '' !== trim( (string) $wanted ) ? $wanted : get_post_field( 'post_title', $post_id ) );
		if ( '' === $slug ) {
			$slug = 'produkt-' . $post_id;
		}
		if ( '' === trim( (string) $wanted ) && self::single_use( $post_id ) ) {
			$slug .= '-' . strtolower( wp_generate_password( 6, false ) ); // Nie do zgadnięcia.
		}
		$base = $slug;
		$n    = 2;
		while ( true ) {
			$taken = get_posts(
				array(
					'post_type'    => self::CPT,
					'post_status'  => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'numberposts'  => 1,
					'fields'       => 'ids',
					'post__not_in' => array( (int) $post_id ),
					'meta_key'     => '_lejek_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'   => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			if ( ! $taken ) {
				return $slug;
			}
			$slug = $base . '-' . $n++;
		}
	}

	/**
	 * Zakłada albo aktualizuje cenę w Stripe dla opublikowanego produktu. Błąd zapisuje przy produkcie.
	 *
	 * @return string|WP_Error|null ID ceny, błąd albo null, gdy nie ma czego synchronizować.
	 */
	public static function sync_stripe( $post_id ) {
		if ( 'publish' !== get_post_status( $post_id ) || self::price( $post_id ) <= 0 || '' === Lejek_Settings::secret_key() ) {
			return null;
		}
		$r = self::ensure_stripe_price( $post_id );
		if ( ! is_wp_error( $r ) ) {
			$setup = self::ensure_setup_price( $post_id );
			if ( is_wp_error( $setup ) ) {
				$r = $setup;
			}
		}
		if ( is_wp_error( $r ) ) {
			update_post_meta( $post_id, '_lejek_sync_error', $r->get_error_message() );
		} else {
			delete_post_meta( $post_id, '_lejek_sync_error' );
		}
		return $r;
	}

	/* ---------- Lista produktów ---------- */

	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['lejek_price'] = 'Cena';
				$out['lejek_spots'] = 'Miejsca w tym miesiącu';
				$out['lejek_link']  = 'Link do kasy';
				$out['lejek_funnel'] = 'Klient: otworzył → zaczął płatność → zapłacił';
			}
		}
		unset( $out['date'] );
		return $out;
	}

	public static function column( $col, $post_id ) {
		if ( 'lejek_price' === $col ) {
			echo self::price( $post_id ) ? esc_html( self::price_label( $post_id ) ) : '—';
		} elseif ( 'lejek_spots' === $col ) {
			$av = self::availability( $post_id );
			if ( ! empty( $av['single_use'] ) ) {
				echo $av['sold'] ? 'link jednorazowy – opłacony' : 'link jednorazowy – czeka na płatność';
			} else {
				echo $av['capacity'] ? esc_html( $av['sold'] . ' / ' . $av['capacity'] ) : 'bez limitu';
			}
		} elseif ( 'lejek_link' === $col ) {
			echo '<code>' . esc_html( self::buy_url( $post_id ) ) . '</code>';
		} elseif ( 'lejek_funnel' === $col ) {
			$f    = self::funnel( $post_id );
			$when = function ( $iso ) {
				return $iso ? wp_date( 'j.m H:i', strtotime( $iso ) ) : '';
			};
			$line = array(
				$f['pages'] ? '👀 ' . $f['views'] . ( $f['last_view'] ? ' (ost. ' . $when( $f['last_view'] ) . ')' : '' ) : '👀 brak strony z ofertą',
				'💳 ' . $f['checkout_starts'] . ( $f['last_checkout'] ? ' (ost. ' . $when( $f['last_checkout'] ) . ')' : '' ),
				'✅ ' . $f['purchases'],
			);
			echo esc_html( implode( ' → ', $line ) );
		}
	}
}
