<?php
defined( 'ABSPATH' ) || exit;

/**
 * Leady z ankiet: zapis, wysyłka do Make (w formacie Fillout), ponawianie, lista w panelu i eksport.
 */
class Lejek_Leads {

	const SECRET = 'lejek_hook_secret';

	/** Po ilu dniach usuwamy ankiety zaczęte bez żadnej odpowiedzi i niedokończone. */
	const KEEP_STARTED = 30;
	const KEEP_PARTIAL = 180;

	public static function init() {
		add_action( 'lejek_hook_retry', array( __CLASS__, 'retry' ), 10, 4 );
		add_action( 'lejek_nobooking_check', array( __CLASS__, 'nobooking_check' ) );
		add_action( 'lejek_cleanup', array( __CLASS__, 'cleanup' ) );
		add_action( 'admin_post_lejek_leads_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_lejek_lead_resend', array( __CLASS__, 'handle_resend' ) );
	}

	/* ---------- Zapis ---------- */

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Lejek_DB::leads() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function get_by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Lejek_DB::leads() . ' WHERE token = %s', $token ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return string|false Token nowego leada. */
	public static function create( array $data ) {
		global $wpdb;
		$token = bin2hex( random_bytes( 16 ) );
		$now   = current_time( 'mysql', true );
		$ok    = $wpdb->insert(
			Lejek_DB::leads(),
			array(
				'created_at'   => $now,
				'updated_at'   => $now,
				'form_id'      => (int) $data['form_id'],
				'token'        => $token,
				'status'       => 'started',
				'visitor'      => isset( $data['visitor'] ) ? (string) $data['visitor'] : '',
				'utm_source'   => isset( $data['utm_source'] ) ? (string) $data['utm_source'] : '',
				'utm_medium'   => isset( $data['utm_medium'] ) ? (string) $data['utm_medium'] : '',
				'utm_campaign' => isset( $data['utm_campaign'] ) ? (string) $data['utm_campaign'] : '',
				'page_url'     => isset( $data['page_url'] ) ? (string) $data['page_url'] : '',
				'tag'          => isset( $data['tag'] ) ? self::clean_tag( $data['tag'] ) : '',
				'answers'      => '{}',
			)
		);
		return $ok ? $token : false;
	}

	public static function answers( $lead ) {
		$a = json_decode( (string) $lead->answers, true );
		return is_array( $a ) ? $a : array();
	}

	/** Imię, nazwisko, e-mail i telefon z odpowiedzi (pytania z polem „field”). */
	private static function fields( array $def, array $answers ) {
		$out = array();
		foreach ( $def['questions'] as $q ) {
			if ( $q['field'] && isset( $answers[ $q['id'] ] ) ) {
				$out[ $q['field'] ] = $answers[ $q['id'] ];
			}
		}
		$lim = array(
			'first_name' => 100,
			'last_name'  => 100,
			'email'      => 190,
			'phone'      => 40,
		);
		foreach ( $out as $k => $v ) {
			$out[ $k ] = mb_substr( $v, 0, $lim[ $k ] );
		}
		return $out;
	}

	public static function save_progress( $lead, array $def, array $answers, $step ) {
		global $wpdb;
		$merged = array_merge( self::answers( $lead ), $answers );
		$data   = array(
			'updated_at' => current_time( 'mysql', true ),
			'answers'    => wp_json_encode( $merged, JSON_UNESCAPED_UNICODE ),
			'last_step'  => max( (int) $lead->last_step, (int) $step ),
			'status'     => $merged ? 'partial' : 'started',
		) + self::fields( $def, $merged );
		// Warunek na status: zapis kroku, który dotrze już po wysłaniu ankiety, nie cofa jej do „niedokończonej”.
		$wpdb->update(
			Lejek_DB::leads(),
			$data,
			array(
				'id'     => $lead->id,
				'status' => $lead->status,
			)
		);
	}

	public static function complete( $lead, array $def, array $answers, $spam ) {
		global $wpdb;
		$qualified = false;
		if ( $def['qualify'] && isset( $answers[ $def['qualify']['question'] ] ) ) {
			$qualified = in_array( $answers[ $def['qualify']['question'] ], $def['qualify']['options'], true );
		}
		// 0.6.8: lead z innej ścieżki (routes) dostaje tag ankiety docelowej, np. „home-services”.
		$route = Lejek_Forms::route_form( $def, $answers );
		$rdef  = $route ? Lejek_Forms::def( $route ) : null;
		$tag   = $rdef && '' !== $rdef['tag'] ? $rdef['tag'] : $def['tag'];
		$now  = current_time( 'mysql', true );
		$data = array(
			'updated_at'   => $now,
			'submitted_at' => $now,
			'answers'      => wp_json_encode( $answers, JSON_UNESCAPED_UNICODE ),
			'last_step'    => count( $def['questions'] ),
			'status'       => 'complete',
			'qualified'    => $qualified ? 1 : 0,
			'spam'         => $spam ? 1 : 0,
			'tag'          => self::clean_tag( $tag ),
		) + self::fields( $def, $answers );
		$wpdb->update( Lejek_DB::leads(), $data, array( 'id' => $lead->id ) );
		if ( ! $spam ) {
			do_action( 'lejek_lead_completed', (int) $lead->id );
		}
	}

	public static function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( Lejek_DB::leads(), $data, array( 'id' => (int) $id ) );
	}

	public static function full_name( $lead ) {
		return trim( $lead->first_name . ' ' . $lead->last_name );
	}

	/** Tag leada (np. „home-services”): z ankiety albo z leada od Klary. Małe litery, cyfry i myślniki, do 40 znaków. */
	public static function clean_tag( $tag ) {
		return is_scalar( $tag ) ? substr( sanitize_title( (string) $tag ), 0, 40 ) : '';
	}

	/** Etykieta tagu dla Michała, np. „🏠 Home services”. Pusty tag = pusty tekst. */
	public static function tag_label( $lead ) {
		$tag = isset( $lead->tag ) ? (string) $lead->tag : '';
		if ( '' === $tag ) {
			return '';
		}
		$known = array( 'home-services' => '🏠 Home services' );
		return isset( $known[ $tag ] ) ? $known[ $tag ] : '🏷️ ' . ucfirst( str_replace( '-', ' ', $tag ) );
	}

	/* ---------- Wysyłka do Make ---------- */

	public static function signing_secret() {
		$s = get_option( self::SECRET );
		if ( ! is_string( $s ) || strlen( $s ) < 32 ) {
			$s = bin2hex( random_bytes( 24 ) );
			update_option( self::SECRET, $s, false );
		}
		return $s;
	}

	private static function iso( $mysql ) {
		return $mysql ? gmdate( 'Y-m-d\TH:i:s.000\Z', strtotime( $mysql . ' UTC' ) ) : null;
	}

	/**
	 * Zgłoszenie w formacie Fillout (formId, formName, submission.questions[id, name, type, value]),
	 * więc obecne scenariusze Make działają bez zmian. Dodatkowe dane Lejka są w polu „lejek”.
	 */
	public static function payload( $lead, $event ) {
		// 0.6.8: lead z innej ścieżki idzie w formacie ankiety docelowej (te same pytania i kolejność),
		// więc jej scenariusze Make działają bez zmian. Dane kontaktowe dopasowujemy po polu (imię, e-mail, telefon).
		$path    = self::pipeline_form( $lead );
		$def     = Lejek_Forms::def( $path );
		$form    = get_post( $path );
		$answers = self::answers( $lead );
		$contact = array(
			'first_name' => $lead->first_name,
			'last_name'  => $lead->last_name,
			'email'      => $lead->email,
			'phone'      => $lead->phone,
		);
		$qs      = array();
		foreach ( $def ? $def['questions'] : array() as $q ) {
			$v = isset( $answers[ $q['id'] ] ) ? $answers[ $q['id'] ] : null;
			if ( null === $v && $q['field'] && '' !== (string) $contact[ $q['field'] ] ) {
				$v = $contact[ $q['field'] ];
			}
			$qs[] = array(
				'id'    => $q['id'],
				'name'  => $q['label'],
				'type'  => Lejek_Forms::FILLOUT_TYPES[ $q['type'] ],
				'value' => $v,
			);
		}
		$params = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $k ) {
			if ( '' !== $lead->$k ) {
				$params[] = array(
					'id'    => $k,
					'name'  => $k,
					'value' => $lead->$k,
				);
			}
		}
		$booking    = Lejek_Calendar::describe( $lead );
		$scheduling = array();
		if ( $booking ) {
			$scheduling[] = array(
				'id'    => 'lejek-call',
				'name'  => 'Call',
				'type'  => 'Scheduling',
				'value' => array(
					'eventStartTime' => $booking['start_utc'],
					'eventEndTime'   => $booking['end_utc'],
					'timezone'       => $booking['timezone'],
					'fullName'       => self::full_name( $lead ),
					'email'          => $lead->email,
				),
			);
		}
		return array(
			'formId'     => 'lejek-' . ( $form ? $form->post_name : $lead->form_id ),
			'formName'   => $form ? get_the_title( $form ) : '',
			'submission' => array(
				'submissionId'   => 'lejek-' . (int) $lead->id,
				'submissionTime' => self::iso( $lead->submitted_at ? $lead->submitted_at : $lead->created_at ),
				'lastUpdatedAt'  => self::iso( $lead->updated_at ),
				'questions'      => $qs,
				'calculations'   => array(),
				'urlParameters'  => $params,
				'quiz'           => new stdClass(),
				'documents'      => array(),
				'scheduling'     => $scheduling,
				'payments'       => array(),
			),
			'lejek'      => array(
				'event'      => $event,
				'lead_id'    => (int) $lead->id,
				'qualified'  => (bool) $lead->qualified,
				'first_name' => $lead->first_name,
				'last_name'  => $lead->last_name,
				'email'      => $lead->email,
				'phone'      => $lead->phone,
				'booking'    => $booking,
				'asap'       => (bool) $lead->asap_at,
				'manual'     => 'manual' === $lead->status,
				'note'       => isset( $lead->note ) ? (string) $lead->note : '',
				'asap_at'    => self::iso( $lead->asap_at ),
				'source'     => $lead->utm_source,
				'campaign'   => $lead->utm_campaign,
				'tag'        => isset( $lead->tag ) ? (string) $lead->tag : '',
				'form_id'    => (int) $lead->form_id,
				'path_form'  => (int) $path,
				'site'       => wp_parse_url( home_url(), PHP_URL_HOST ),
				'lead_url'   => admin_url( 'admin.php?page=lejek-leads&lead=' . (int) $lead->id ),
			),
		);
	}

	/** Po tylu minutach od ankiety bez wybranego terminu idzie zdarzenie „nobooking” (filtr lejek_nobooking_minutes, 0 = wyłączone). */
	const NOBOOKING_MINUTES = 30;

	public static function schedule_nobooking( $lead ) {
		$minutes = (int) apply_filters( 'lejek_nobooking_minutes', self::NOBOOKING_MINUTES );
		if ( $minutes > 0 ) {
			wp_schedule_single_event( time() + $minutes * MINUTE_IN_SECONDS, 'lejek_nobooking_check', array( (int) $lead->id ) );
		}
	}

	/**
	 * Klient wysłał ankietę, ale po 30 minutach nie wybrał terminu ani nie poprosił o telefon:
	 * zdarzenie „nobooking” idzie na adresy „po umówieniu spotkania” (np. przypomnienie dla osoby, która dzwoni).
	 */
	public static function nobooking_check( $lead_id ) {
		$lead = self::get( (int) $lead_id );
		if ( ! $lead || $lead->spam || 'complete' !== $lead->status || ! empty( $lead->booking_start ) || ! empty( $lead->asap_at ) ) {
			return;
		}
		$post = get_post( $lead->form_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return;
		}
		self::send( $lead, 'nobooking' );
	}

	/**
	 * Ankieta, której ścieżką idzie lead: jego własna albo docelowa z routes (0.6.8), jeśli odpowiedzi pasują.
	 * Od niej zależą webhooki Make, format zgłoszenia i strona z kalendarzem.
	 */
	public static function pipeline_form( $lead ) {
		$def = $lead && $lead->form_id ? Lejek_Forms::def( $lead->form_id ) : null;
		if ( ! $def || empty( $def['routes'] ) ) {
			return $lead ? (int) $lead->form_id : 0;
		}
		$route = Lejek_Forms::route_form( $def, self::answers( $lead ) );
		return $route ? $route : (int) $lead->form_id;
	}

	/** Definicja ankiety, której ścieżką idzie lead. */
	public static function pipeline_def( $lead ) {
		$id = self::pipeline_form( $lead );
		return $id ? Lejek_Forms::def( $id ) : null;
	}

	/** Adresy webhooków dla zdarzenia: „submit” (nowy lead) albo „booking”/„asap”/„nobooking” (spotkanie albo jego brak). */
	private static function urls_for( $lead, $event ) {
		$h = Lejek_Forms::hooks( self::pipeline_form( $lead ) );
		return 'submit' === $event ? $h['submit'] : $h['booking'];
	}

	/** Wysyła zdarzenie na wszystkie adresy. Nieudane ponawia w tle (po 2, 10 i 30 minutach). */
	public static function send( $lead, $event ) {
		$urls = self::urls_for( $lead, $event );
		if ( ! $urls ) {
			return;
		}
		$ok = true;
		foreach ( $urls as $url ) {
			if ( ! self::post( $lead, $event, $url ) ) {
				$ok = false;
				wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, 'lejek_hook_retry', array( (int) $lead->id, $event, $url, 1 ) );
			}
		}
		self::update( $lead->id, array( 'hook_status' => $ok ? 'ok' : 'retry' ) );
	}

	public static function post( $lead, $event, $url ) {
		$body = wp_json_encode( self::payload( $lead, $event ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$res  = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'      => 'application/json',
					'X-Lejek-Event'     => $event,
					'X-Lejek-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, self::signing_secret() ),
				),
				'body'        => $body,
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$ok   = $code >= 200 && $code < 300;
		self::log( $lead->id, sprintf( '%s %s → %s: %s', gmdate( 'Y-m-d H:i' ), $event, Lejek_Forms::mask_url( $url ), $ok ? 'OK' : ( is_wp_error( $res ) ? 'błąd połączenia' : 'HTTP ' . $code ) ) );
		return $ok;
	}

	private static function log( $id, $line ) {
		$lead = self::get( $id );
		if ( ! $lead ) {
			return;
		}
		$log = trim( (string) $lead->hook_log . "\n" . $line );
		if ( strlen( $log ) > 3000 ) {
			$log = substr( $log, -3000 );
		}
		self::update( $id, array( 'hook_log' => $log ) );
	}

	public static function retry( $lead_id, $event, $url, $try ) {
		$lead = self::get( (int) $lead_id );
		if ( ! $lead || ! in_array( $url, self::urls_for( $lead, $event ), true ) ) {
			return; // Adres usunięty w międzyczasie.
		}
		if ( self::post( $lead, $event, $url ) ) {
			self::update( $lead->id, array( 'hook_status' => 'ok' ) );
			return;
		}
		$delays = array(
			1 => 10 * MINUTE_IN_SECONDS,
			2 => 30 * MINUTE_IN_SECONDS,
		);
		if ( isset( $delays[ $try ] ) ) {
			wp_schedule_single_event( time() + $delays[ $try ], 'lejek_hook_retry', array( (int) $lead->id, $event, $url, $try + 1 ) );
			return;
		}
		self::update( $lead->id, array( 'hook_status' => 'failed' ) );
		Lejek_Security::raise( 'hook', sprintf( 'Lead #%d (%s) nie dotarł do Make po 4 próbach. Sprawdź, czy scenariusz w Make jest włączony, i wyślij go ponownie z listy leadów.', $lead->id, self::full_name( $lead ) ), false );
	}

	/* ---------- Statystyki ---------- */

	public static function form_stats( $form_id, $days ) {
		global $wpdb;
		$t     = Lejek_DB::leads();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) started,
					SUM(CASE WHEN status = 'complete' THEN 1 ELSE 0 END) complete,
					SUM(CASE WHEN status = 'complete' AND qualified = 1 THEN 1 ELSE 0 END) qualified,
					SUM(CASE WHEN booking_start IS NOT NULL THEN 1 ELSE 0 END) booked,
					SUM(CASE WHEN asap_at IS NOT NULL THEN 1 ELSE 0 END) asap
				FROM {$t} WHERE form_id = %d AND spam = 0 AND created_at >= %s",
				$form_id,
				$since
			)
		);
		$drop = $wpdb->get_results( $wpdb->prepare( "SELECT last_step s, COUNT(*) c FROM {$t} WHERE form_id = %d AND spam = 0 AND status <> 'complete' AND created_at >= %s GROUP BY last_step ORDER BY last_step", $form_id, $since ) );
		// phpcs:enable
		$dropoff = array();
		foreach ( $drop as $d ) {
			$dropoff[ (int) $d->s ] = (int) $d->c;
		}
		return array(
			'started'   => (int) $row->started,
			'complete'  => (int) $row->complete,
			'qualified' => (int) $row->qualified,
			'booked'    => (int) $row->booked,
			'asap'      => (int) $row->asap,
			'dropoff'   => $dropoff,
		);
	}

	public static function cleanup() {
		global $wpdb;
		$t = Lejek_DB::leads();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE status = 'started' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - self::KEEP_STARTED * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE status = 'partial' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - self::KEEP_PARTIAL * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/* ---------- Panel: lista leadów ---------- */

	public static function statuses() {
		return array(
			'complete' => 'Wysłane',
			'partial'  => 'Niedokończone',
			'started'  => 'Tylko zaczęte',
		);
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/** Odpowiedź na pytanie kwalifikujące (np. budżet) do kolumny w tabeli. */
	private static function qualify_answer( $lead, $def ) {
		if ( ! $def || ! $def['qualify'] ) {
			return '';
		}
		$a = self::answers( $lead );
		return isset( $a[ $def['qualify']['question'] ] ) ? $a[ $def['qualify']['question'] ] : '';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! empty( $_GET['lead'] ) ) {
			self::render_detail( absint( $_GET['lead'] ) );
			return;
		}
		global $wpdb;
		$t      = Lejek_DB::leads();
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'complete';
		$status = isset( self::statuses()[ $status ] ) || 'spam' === $status ? $status : 'complete';
		$form   = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		// phpcs:enable
		$per   = 50;
		$where = 'spam' === $status ? 'spam = 1' : $wpdb->prepare( 'spam = 0 AND status = %s', $status );
		if ( $form ) {
			$where .= $wpdb->prepare( ' AND form_id = %d', $form );
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) );
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE {$where}" );
		$counts = array();
		foreach ( $wpdb->get_results( "SELECT status, COUNT(*) c FROM {$t} WHERE spam = 0" . ( $form ? $wpdb->prepare( ' AND form_id = %d', $form ) : '' ) . ' GROUP BY status' ) as $r ) {
			$counts[ $r->status ] = (int) $r->c;
		}
		// phpcs:enable
		$base  = admin_url( 'admin.php?page=lejek-leads' . ( $form ? '&form=' . $form : '' ) );
		$forms = get_posts(
			array(
				'post_type'   => Lejek_Forms::CPT,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => 50,
			)
		);
		$defs  = array();
		?>
		<div class="wrap lejek-wrap">
			<h1 class="wp-heading-inline">Leady</h1>
			<hr class="wp-header-end">
			<?php Lejek_Admin::render_flash(); ?>
			<ul class="subsubsub">
				<?php foreach ( self::statuses() as $k => $label ) : ?>
					<li><a href="<?php echo esc_url( add_query_arg( 'status', $k, $base ) ); ?>" <?php echo $status === $k ? 'class="current"' : ''; ?>><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) ( isset( $counts[ $k ] ) ? $counts[ $k ] : 0 ); ?>)</span></a> |</li>
				<?php endforeach; ?>
				<li><a href="<?php echo esc_url( add_query_arg( 'status', 'spam', $base ) ); ?>" <?php echo 'spam' === $status ? 'class="current"' : ''; ?>>Boty</a></li>
			</ul>
			<form method="get" class="lejek-export">
				<input type="hidden" name="page" value="lejek-leads">
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
				<select name="form" onchange="this.form.submit()">
					<option value="0">Wszystkie ankiety</option>
					<?php foreach ( $forms as $f ) : ?>
						<option value="<?php echo (int) $f->ID; ?>" <?php selected( $form, $f->ID ); ?>><?php echo esc_html( get_the_title( $f ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lejek-export">
				<input type="hidden" name="action" value="lejek_leads_export">
				<input type="hidden" name="form" value="<?php echo (int) $form; ?>">
				<?php wp_nonce_field( 'lejek_leads_export' ); ?>
				<button type="submit" class="button">Eksport CSV (wysłane)</button>
			</form>
			<table class="widefat striped lejek-table">
				<thead><tr><th>Data</th><th>Osoba</th><th>Telefon</th><th>Ankieta</th><th>Kwalifikacja</th><th>Spotkanie</th><th>Make</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7">Brak leadów w tym widoku.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $rows as $l ) :
					if ( ! isset( $defs[ $l->form_id ] ) ) {
						$defs[ $l->form_id ] = Lejek_Forms::def( $l->form_id );
					}
					$b = Lejek_Calendar::describe( $l );
					?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'lead', $l->id, $base ) ); ?>"><?php echo esc_html( get_date_from_gmt( $l->created_at, 'd.m.Y H:i' ) ); ?></a></td>
						<td><?php echo esc_html( self::full_name( $l ) ? self::full_name( $l ) : '—' ); ?><br><span class="lejek-muted"><?php echo esc_html( $l->email ); ?></span></td>
						<td><?php echo $l->phone ? '<a href="tel:' . esc_attr( $l->phone ) . '">' . esc_html( $l->phone ) . '</a>' : '—'; ?></td>
						<td><?php echo esc_html( get_the_title( $l->form_id ) ); ?></td>
						<td><?php echo esc_html( self::qualify_answer( $l, $defs[ $l->form_id ] ) ); ?><?php echo $l->qualified ? ' <span class="lejek-ok">✓</span>' : ''; ?></td>
						<td><?php echo $b ? esc_html( $b['label_et'] ) . '<br><span class="lejek-muted">' . esc_html( $b['label_pl'] ) . '</span>' : ( $l->asap_at ? '<strong>Dzwoń jak najszybciej</strong>' : '—' ); ?></td>
						<td><?php echo esc_html( self::hook_label( $l->hook_status ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $total > $per ) : ?>
				<p class="lejek-pages">
					<?php if ( $paged > 1 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1 ) ); ?>">← Nowsze</a><?php endif; ?>
					<?php if ( $paged * $per < $total ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1 ) ); ?>">Starsze →</a><?php endif; ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function hook_label( $s ) {
		$labels = array(
			''       => '—',
			'ok'     => 'wysłany',
			'retry'  => 'ponawiam…',
			'failed' => 'BŁĄD',
		);
		return isset( $labels[ $s ] ) ? $labels[ $s ] : $s;
	}

	private static function render_detail( $id ) {
		$l = self::get( $id );
		if ( ! $l ) {
			echo '<div class="wrap"><p>Nie ma takiego leada.</p></div>';
			return;
		}
		$def     = Lejek_Forms::def( $l->form_id );
		$answers = self::answers( $l );
		$b       = Lejek_Calendar::describe( $l );
		$post    = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<div class="wrap lejek-wrap">
			<h1>Lead #<?php echo (int) $l->id; ?>: <?php echo esc_html( self::full_name( $l ) ? self::full_name( $l ) : '—' ); ?></h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=lejek-leads' ) ); ?>">← Wszystkie leady</a></p>
			<?php Lejek_Admin::render_flash(); ?>
			<div class="lejek-cols">
				<div class="lejek-card">
					<h2>Odpowiedzi</h2>
					<table class="widefat striped">
						<?php foreach ( $def ? $def['questions'] : array() as $q ) : ?>
							<tr><th><?php echo esc_html( $q['label'] ); ?></th><td><?php echo esc_html( isset( $answers[ $q['id'] ] ) ? $answers[ $q['id'] ] : '—' ); ?></td></tr>
						<?php endforeach; ?>
					</table>
				</div>
				<div class="lejek-card">
					<h2>Szczegóły</h2>
					<p>Ankieta: <strong><?php echo esc_html( get_the_title( $l->form_id ) ); ?></strong><br>
						Status: <?php echo esc_html( isset( self::statuses()[ $l->status ] ) ? self::statuses()[ $l->status ] : $l->status ); ?><?php echo $l->spam ? ' (bot)' : ''; ?><br>
						Zaczął: <?php echo esc_html( get_date_from_gmt( $l->created_at, 'd.m.Y H:i' ) ); ?><br>
						Wysłał: <?php echo esc_html( $l->submitted_at ? get_date_from_gmt( $l->submitted_at, 'd.m.Y H:i' ) : '—' ); ?><br>
						Kwalifikacja: <?php echo $l->qualified ? '<span class="lejek-ok">tak</span>' : 'nie'; ?><br>
						Spotkanie: <?php echo $b ? esc_html( $b['label_et'] . ' / ' . $b['label_pl'] ) : '—'; ?><br>
						Prośba o telefon od razu: <?php echo $l->asap_at ? esc_html( get_date_from_gmt( $l->asap_at, 'd.m.Y H:i' ) ) : '—'; ?><?php echo ! empty( $l->call_tries ) ? esc_html( ' · nie odebrał ×' . (int) $l->call_tries ) : ''; ?><?php echo ! empty( $l->asap_done_at ) ? esc_html( ' · załatwione ' . get_date_from_gmt( $l->asap_done_at, 'd.m H:i' ) ) : ''; ?><br>
						Wynik: <?php echo 'won' === ( isset( $l->outcome ) ? $l->outcome : '' ) ? '<span class="lejek-ok">💰 kupił</span>' : '—'; ?><br>
						Źródło: <?php echo esc_html( $l->utm_source ? $l->utm_source . ( $l->utm_campaign ? ' / ' . $l->utm_campaign : '' ) : 'bezpośrednie' ); ?><br>
						Tag: <?php echo esc_html( ! empty( $l->tag ) ? $l->tag : '—' ); ?></p>
					<h2>Make</h2>
					<pre class="lejek-box"><?php echo esc_html( $l->hook_log ? $l->hook_log : 'Jeszcze nic nie wysłano.' ); ?></pre>
					<?php if ( 'complete' === $l->status && ! $l->spam ) : ?>
						<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>" class="lejek-actions">
							<input type="hidden" name="action" value="lejek_lead_resend">
							<input type="hidden" name="lead" value="<?php echo (int) $l->id; ?>">
							<?php wp_nonce_field( 'lejek_lead_resend' ); ?>
							<button type="submit" name="event" value="submit" class="button">Wyślij ponownie jako nowy lead</button>
							<?php if ( $b || $l->asap_at ) : ?>
								<button type="submit" name="event" value="<?php echo $b ? 'booking' : 'asap'; ?>" class="button">Wyślij ponownie spotkanie</button>
							<?php endif; ?>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	public static function handle_resend() {
		self::guard( 'lejek_lead_resend' );
		$lead  = self::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
		$event = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( $_POST['event'] ) ) : '';
		if ( $lead && in_array( $event, array( 'submit', 'booking', 'asap' ), true ) ) {
			if ( self::urls_for( $lead, $event ) ) {
				self::send( $lead, $event );
				Lejek_Admin::flash( 'Wysłano ponownie. Wynik jest w sekcji Make.' );
			} else {
				Lejek_Admin::flash( 'Ta ankieta nie ma ustawionego adresu webhooka dla tego zdarzenia.', 'warning' );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-leads&lead=' . ( $lead ? (int) $lead->id : 0 ) ) );
		exit;
	}

	/** Komórka CSV odporna na formuły w Excelu/Arkuszach (=, +, -, @ na początku). */
	private static function cell( $v ) {
		$v = (string) $v;
		return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
	}

	public static function handle_export() {
		self::guard( 'lejek_leads_export' );
		global $wpdb;
		$form  = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		$where = "status = 'complete' AND spam = 0" . ( $form ? $wpdb->prepare( ' AND form_id = %d', $form ) : '' );
		$rows  = $wpdb->get_results( 'SELECT * FROM ' . Lejek_DB::leads() . " WHERE {$where} ORDER BY id DESC LIMIT 5000" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$labels = array();
		$defs   = array();
		foreach ( $rows as $l ) {
			if ( ! isset( $defs[ $l->form_id ] ) ) {
				$defs[ $l->form_id ] = Lejek_Forms::def( $l->form_id );
				foreach ( $defs[ $l->form_id ] ? $defs[ $l->form_id ]['questions'] : array() as $q ) {
					if ( ! $q['field'] ) {
						$labels[ $q['id'] ] = $q['label'];
					}
				}
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=lejek-leady-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array_map( array( __CLASS__, 'cell' ), array_merge( array( 'Nr', 'Data', 'Ankieta', 'Imię', 'Nazwisko', 'E-mail', 'Telefon', 'Kwalifikacja', 'Spotkanie (ET)', 'Telefon od razu', 'Źródło', 'Kampania' ), array_values( $labels ) ) ) );
		foreach ( $rows as $l ) {
			$a    = self::answers( $l );
			$b    = Lejek_Calendar::describe( $l );
			$line = array( $l->id, get_date_from_gmt( $l->submitted_at, 'Y-m-d H:i' ), get_the_title( $l->form_id ), $l->first_name, $l->last_name, $l->email, $l->phone, $l->qualified ? 'tak' : 'nie', $b ? $b['label_et'] : '', $l->asap_at ? 'tak' : '', $l->utm_source, $l->utm_campaign );
			foreach ( array_keys( $labels ) as $qid ) {
				$line[] = isset( $a[ $qid ] ) ? $a[ $qid ] : '';
			}
			fputcsv( $out, array_map( array( __CLASS__, 'cell' ), $line ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
