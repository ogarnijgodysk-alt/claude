<?php
/**
 * Panel obsługi (po polsku): klienci, filmy, akceptacje i uwagi, materiały, ustawienia, dziennik zdarzeń.
 * Każda zmiana: uprawnienie + nonce, potem przekierowanie z komunikatem.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampcp_admin_menu() {
	add_menu_page( 'Portal klienta', 'Portal klienta', ampcp_capability(), 'ampcp', 'ampcp_admin_clients_page', 'dashicons-format-video', 58 );
	add_submenu_page( 'ampcp', 'Klienci', 'Klienci', ampcp_capability(), 'ampcp', 'ampcp_admin_clients_page' );
	add_submenu_page( 'ampcp', 'Ustawienia', 'Ustawienia', ampcp_capability(), 'ampcp-settings', 'ampcp_admin_settings_page' );
}
add_action( 'admin_menu', 'ampcp_admin_menu' );

function ampcp_admin_assets( $hook ) {
	if ( false === strpos( (string) $hook, 'ampcp' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'ampcp-admin', plugins_url( 'assets/admin.css', AMPCP_FILE ), array(), AMPCP_VERSION );
	wp_enqueue_script( 'ampcp-admin', plugins_url( 'assets/admin.js', AMPCP_FILE ), array( 'jquery' ), AMPCP_VERSION, true );
}
add_action( 'admin_enqueue_scripts', 'ampcp_admin_assets' );

function ampcp_admin_url( $args = array(), $page = 'ampcp' ) {
	return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Początek każdej akcji: uprawnienie i nonce. Kończy żądanie, gdy coś się nie zgadza.
 */
function ampcp_admin_guard( $action ) {
	if ( ! current_user_can( ampcp_capability() ) ) {
		wp_die( 'Brak uprawnień.', 403 );
	}
	check_admin_referer( $action );
}

function ampcp_admin_back( $msg, $args = array(), $page = 'ampcp' ) {
	wp_safe_redirect( ampcp_admin_url( array_merge( $args, array( 'ampcp_msg' => $msg ) ), $page ) );
	exit;
}

function ampcp_post( $key ) {
	return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
}

function ampcp_admin_messages() {
	return array(
		'client_added'   => array( 'Klient dodany. Skopiuj jego linki poniżej.', 'success' ),
		'client_saved'   => array( 'Dane klienta zapisane.', 'success' ),
		'client_off'     => array( 'Klient wyłączony: jego linki przestały działać.', 'warning' ),
		'client_on'      => array( 'Klient włączony: linki znowu działają.', 'success' ),
		'token_new'      => array( 'Nowe linki wygenerowane. Stare przestały działać, wyślij klientowi nowe.', 'warning' ),
		'video_added'    => array( 'Film dodany. Klient zobaczy go pod swoim linkiem.', 'success' ),
		'video_saved'    => array( 'Film zapisany.', 'success' ),
		'video_version'  => array( 'Nowa wersja filmu zapisana. Film znowu czeka na decyzję klienta.', 'success' ),
		'video_reopened' => array( 'Decyzja cofnięta. Film znowu czeka na decyzję klienta.', 'warning' ),
		'video_deleted'  => array( 'Film usunięty z listy klienta.', 'warning' ),
		'settings_saved' => array( 'Ustawienia zapisane.', 'success' ),
		'event_sent'     => array( 'Zdarzenie wysłane.', 'success' ),
		'event_failed'   => array( 'Nie udało się wysłać zdarzenia. Szczegóły w dzienniku poniżej.', 'error' ),
		'test_sent'      => array( 'Zdarzenie testowe wysłane na webhook.', 'success' ),
		'err_name'       => array( 'Podaj imię klienta.', 'error' ),
		'err_youtube'    => array( 'Nie rozpoznaję tego linku YouTube\'a. Wklej link do filmu w jednej z form: youtube.com/watch?v=…, youtu.be/…, youtube.com/shorts/… albo youtube.com/embed/…', 'error' ),
		'err_video'      => array( 'Podaj tytuł i wybierz plik wideo albo wklej link zaczynający się od https://.', 'error' ),
		'scripts_added'  => array( 'Scenariusze dodane. Czekają na decyzję klienta.', 'success' ),
		'script_saved'   => array( 'Scenariusz zapisany.', 'success' ),
		'script_version' => array( 'Nowa wersja scenariusza zapisana. Scenariusz znowu czeka na decyzję klienta.', 'success' ),
		'script_reopened' => array( 'Decyzja cofnięta. Scenariusz znowu czeka na decyzję klienta.', 'warning' ),
		'script_deleted' => array( 'Scenariusz usunięty.', 'warning' ),
		'api_key_new'    => array( 'Nowy klucz wygenerowany. Stary przestał działać: wpisz nowy w automacie.', 'warning' ),
		'err_scripts'    => array( 'Nie dodano scenariuszy. Każdy scenariusz musi mieć tytuł (pierwsza linia) i treść; najwyżej 50 naraz.', 'error' ),
		'err_webhook'    => array( 'Najpierw wpisz adres webhooka.', 'error' ),
	);
}

function ampcp_admin_notice() {
	$key  = isset( $_GET['ampcp_msg'] ) ? sanitize_key( wp_unslash( $_GET['ampcp_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$msgs = ampcp_admin_messages();
	if ( isset( $msgs[ $key ] ) ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $msgs[ $key ][1] ), esc_html( $msgs[ $key ][0] ) );
	}
}

function ampcp_local_time( $mysql_gmt ) {
	return $mysql_gmt ? get_date_from_gmt( $mysql_gmt, 'j.m.Y H:i' ) : '';
}

function ampcp_status_label( $status ) {
	$labels = array(
		'review'   => 'Czeka na klienta',
		'approved' => 'Zaakceptowany',
		'changes'  => 'Uwagi klienta',
	);
	return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
}

function ampcp_copy_field( $label, $url ) {
	printf(
		'<p class="ampcp-copy"><label>%s<br><input type="text" readonly value="%s" class="large-text code" onfocus="this.select()"></label> <button type="button" class="button ampcp-copy-btn">Kopiuj</button> <a class="button" href="%s" target="_blank" rel="noopener">Otwórz</a></p>',
		esc_html( $label ),
		esc_attr( $url ),
		esc_url( $url )
	);
}

/* ---------- lista klientów ---------- */

function ampcp_admin_clients_page() {
	global $wpdb;
	if ( ! current_user_can( ampcp_capability() ) ) {
		return;
	}
	$client_id = isset( $_GET['client'] ) ? (int) $_GET['client'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $client_id ) {
		$client = ampcp_client( $client_id );
		if ( $client ) {
			ampcp_admin_client_page( $client );
			return;
		}
	}
	$videos = ampcp_table( 'videos' );
	$counts = array();
	foreach ( (array) $wpdb->get_results( "SELECT client_id, status, COUNT(*) AS n FROM {$videos} GROUP BY client_id, status" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts[ $row->client_id ][ $row->status ] = (int) $row->n;
	}
	$uploads = ampcp_table( 'uploads' );
	$last_up = array();
	foreach ( (array) $wpdb->get_results( "SELECT client_id, MAX(created_at) AS t FROM {$uploads} WHERE status <> 'open' OR files <> '[]' GROUP BY client_id" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$last_up[ $row->client_id ] = $row->t;
	}
	$clients = ampcp_clients();
	$scounts = ampcp_admin_script_counts();
	?>
	<div class="wrap ampcp">
		<h1>Portal klienta</h1>
		<?php ampcp_admin_notice(); ?>
		<?php if ( ! ampcp_script_url() ) : ?>
			<div class="notice notice-warning"><p>Wysyłka materiałów jest wyłączona: brak adresu skryptu Google. <a href="<?php echo esc_url( ampcp_admin_url( array(), 'ampcp-settings' ) ); ?>">Ustawienia</a></p></div>
		<?php endif; ?>
		<table class="widefat striped">
			<thead><tr><th>Klient</th><th>Identyfikator</th><th>Folder na Dysku</th><th>Scenariusze</th><th>Filmy</th><th>Ostatnie materiały</th><th>Linki</th></tr></thead>
			<tbody>
			<?php if ( ! $clients ) : ?>
				<tr><td colspan="7">Nie ma jeszcze klientów. Dodaj pierwszego poniżej.</td></tr>
			<?php endif; ?>
			<?php foreach ( $clients as $c ) : ?>
				<?php $cc = isset( $counts[ $c->id ] ) ? $counts[ $c->id ] : array(); ?>
				<tr class="<?php echo $c->active ? '' : 'ampcp-off'; ?>">
					<td><strong><a href="<?php echo esc_url( ampcp_admin_url( array( 'client' => $c->id ) ) ); ?>"><?php echo esc_html( ampcp_client_name( $c ) ); ?></a></strong><?php echo $c->active ? '' : ' <span class="ampcp-tag">wyłączony</span>'; ?></td>
					<td><?php echo esc_html( $c->ref ); ?></td>
					<td><?php echo '' !== $c->folder ? esc_html( $c->folder ) : '<span class="description">brak (materiały wyłączone)</span>'; ?></td>
					<td>
						<?php
						$sc    = isset( $scounts[ $c->id ] ) ? $scounts[ $c->id ] : array();
						$parts = array();
						foreach ( array( 'review', 'changes', 'approved' ) as $st ) {
							if ( ! empty( $sc[ $st ] ) ) {
								$parts[] = '<span class="ampcp-st ampcp-st-' . esc_attr( $st ) . '">' . esc_html( ampcp_status_label( $st ) ) . ': ' . (int) $sc[ $st ] . '</span>';
							}
						}
						echo $parts ? wp_kses_post( implode( ' ', $parts ) ) : '<span class="description">brak</span>';
						?>
					</td>
					<td>
						<?php
						$parts = array();
						foreach ( array( 'review', 'changes', 'approved' ) as $st ) {
							if ( ! empty( $cc[ $st ] ) ) {
								$parts[] = '<span class="ampcp-st ampcp-st-' . esc_attr( $st ) . '">' . esc_html( ampcp_status_label( $st ) ) . ': ' . (int) $cc[ $st ] . '</span>';
							}
						}
						echo $parts ? wp_kses_post( implode( ' ', $parts ) ) : '<span class="description">brak</span>';
						?>
					</td>
					<td><?php echo isset( $last_up[ $c->id ] ) ? esc_html( ampcp_local_time( $last_up[ $c->id ] ) ) : '<span class="description">brak</span>'; ?></td>
					<td>
						<button type="button" class="button button-small ampcp-copy-btn" data-copy="<?php echo esc_attr( ampcp_client_url( $c, 'scripts' ) ); ?>">Kopiuj: scenariusze</button>
						<button type="button" class="button button-small ampcp-copy-btn" data-copy="<?php echo esc_attr( ampcp_client_url( $c, 'videos' ) ); ?>">Kopiuj: filmy</button>
						<button type="button" class="button button-small ampcp-copy-btn" data-copy="<?php echo esc_attr( ampcp_client_url( $c, 'footage' ) ); ?>">Kopiuj: materiały</button>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2>Dodaj klienta</h2>
		<?php ampcp_admin_client_form( null ); ?>
	</div>
	<?php
}

function ampcp_admin_client_form( $client ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ampcp-form">
		<input type="hidden" name="action" value="ampcp_save_client">
		<input type="hidden" name="client_id" value="<?php echo $client ? (int) $client->id : 0; ?>">
		<?php wp_nonce_field( 'ampcp_save_client' ); ?>
		<table class="form-table" role="presentation">
			<tr><th><label for="ampcp-first">Imię</label></th><td><input id="ampcp-first" name="first_name" type="text" class="regular-text" required maxlength="100" value="<?php echo esc_attr( $client ? $client->first_name : '' ); ?>"><p class="description">Tak, jak zwracamy się do klienta. Widoczne na jego stronach („Hi Jane”).</p></td></tr>
			<tr><th><label for="ampcp-last">Nazwisko</label></th><td><input id="ampcp-last" name="last_name" type="text" class="regular-text" maxlength="100" value="<?php echo esc_attr( $client ? $client->last_name : '' ); ?>"></td></tr>
			<tr><th><label for="ampcp-ref">Identyfikator</label></th><td><input id="ampcp-ref" name="ref" type="text" class="regular-text" maxlength="100" value="<?php echo esc_attr( $client ? $client->ref : '' ); ?>"><p class="description">Identyfikator klienta z CRM (np. numer wiersza w zakładce „Klienci”). Trafia do zdarzeń na webhooku.</p></td></tr>
			<tr><th><label for="ampcp-folder">Folder na Dysku</label></th><td><input id="ampcp-folder" name="folder" type="text" class="regular-text" maxlength="120" value="<?php echo esc_attr( $client ? $client->folder : '' ); ?>" placeholder="Imię Nazwisko"><p class="description">Nazwa folderu klienta w „Client Uploads”, dokładnie taka jak na Dysku. Przy dodawaniu puste = „Imię Nazwisko”. U istniejącego klienta puste = strona „Send footage” jest wyłączona (uprzejmy komunikat, zakładka ukryta). Materiały trafiają do podfolderu 04_Materials.</p></td></tr>
		</table>
		<?php submit_button( $client ? 'Zapisz dane klienta' : 'Dodaj klienta' ); ?>
	</form>
	<?php
}

function ampcp_handle_save_client() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_save_client' );
	$id    = (int) ampcp_post( 'client_id' );
	$first = ampcp_post( 'first_name' );
	$last  = ampcp_post( 'last_name' );
	if ( '' === $first ) {
		ampcp_admin_back( 'err_name', $id ? array( 'client' => $id ) : array() );
	}
	$folder = ampcp_clean_folder( ampcp_post( 'folder' ) );
	// Nowy klient z pustym polem dostaje folder „Imię Nazwisko”. Przy edycji puste zostaje puste (= bez wysyłki materiałów).
	if ( '' === $folder && ! ( $id && ampcp_client( $id ) ) ) {
		$folder = ampcp_clean_folder( $first . ' ' . $last );
	}
	$data = array(
		'first_name' => substr( $first, 0, 100 ),
		'last_name'  => substr( $last, 0, 100 ),
		'ref'        => substr( ampcp_post( 'ref' ), 0, 100 ),
		'folder'     => $folder,
	);
	if ( $id && ampcp_client( $id ) ) {
		$wpdb->update( ampcp_table( 'clients' ), $data, array( 'id' => $id ) );
		ampcp_admin_back( 'client_saved', array( 'client' => $id ) );
	}
	$data['created_at'] = ampcp_now();
	$data['token']      = ampcp_new_token();
	$data['active']     = 1;
	$wpdb->insert( ampcp_table( 'clients' ), $data );
	ampcp_admin_back( 'client_added', array( 'client' => (int) $wpdb->insert_id ) );
}
add_action( 'admin_post_ampcp_save_client', 'ampcp_handle_save_client' );

/**
 * Nazwa folderu czyszczona tak samo jak w skrypcie Google (cleanName_), żeby obie strony widziały ten sam folder.
 */
function ampcp_clean_folder( $name ) {
	$name = preg_replace( '/[\x00-\x1f\\\\\/:*?"<>|]+/u', ' ', (string) $name );
	$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 );
}

function ampcp_handle_client_state() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_client_state' );
	$client = ampcp_client( (int) ampcp_post( 'client_id' ) );
	if ( ! $client ) {
		ampcp_admin_back( 'client_saved' );
	}
	if ( 'token' === ampcp_post( 'do' ) ) {
		$wpdb->update( ampcp_table( 'clients' ), array( 'token' => ampcp_new_token() ), array( 'id' => $client->id ) );
		ampcp_admin_back( 'token_new', array( 'client' => $client->id ) );
	}
	$wpdb->update( ampcp_table( 'clients' ), array( 'active' => $client->active ? 0 : 1 ), array( 'id' => $client->id ) );
	ampcp_admin_back( $client->active ? 'client_off' : 'client_on', array( 'client' => $client->id ) );
}
add_action( 'admin_post_ampcp_client_state', 'ampcp_handle_client_state' );

/* ---------- karta klienta ---------- */

function ampcp_pilot_labels() {
	return array(
		'sounds'       => array( 'Wygląda i brzmi jak klient', array( 'yes' => 'tak', 'mostly' => 'w większości', 'no' => 'nie bardzo' ) ),
		'content'      => array( 'Treść: tak by powiedział klientom', array( 'yes' => 'tak', 'mostly' => 'w większości', 'no' => 'nie bardzo' ) ),
		'style'        => array( 'Styl (tempo, napisy, muzyka)', array( 'love' => 'bardzo dobry', 'ok' => 'w porządku', 'change' => 'do zmiany' ) ),
		'always_never' => array( 'Zawsze / nigdy', array() ),
	);
}

function ampcp_admin_feedback( $fb ) {
	$notes = json_decode( $fb->notes, true ) ?: array();
	$pilot = json_decode( $fb->pilot, true ) ?: array();
	echo '<div class="ampcp-fb ampcp-fb-' . esc_attr( $fb->decision ) . '">';
	printf(
		'<p><strong>%s</strong> · wersja %d · %s</p>',
		'approved' === $fb->decision ? 'Akceptacja (zgoda na publikację)' : 'Prośba o zmiany',
		(int) $fb->version,
		esc_html( ampcp_local_time( $fb->created_at ) )
	);
	if ( '' !== $fb->comment ) {
		echo '<p class="ampcp-quote">' . nl2br( esc_html( $fb->comment ) ) . '</p>';
	}
	if ( $notes ) {
		echo '<ul class="ampcp-notes">';
		foreach ( $notes as $n ) {
			printf( '<li><code>%s</code> %s</li>', esc_html( $n['time'] ), esc_html( $n['text'] ) );
		}
		echo '</ul>';
	}
	if ( $pilot ) {
		echo '<ul class="ampcp-pilot">';
		foreach ( ampcp_pilot_labels() as $key => $def ) {
			if ( ! isset( $pilot[ $key ] ) || '' === $pilot[ $key ] ) {
				continue;
			}
			$value = isset( $def[1][ $pilot[ $key ] ] ) ? $def[1][ $pilot[ $key ] ] : $pilot[ $key ];
			printf( '<li>%s: <strong>%s</strong></li>', esc_html( $def[0] ), esc_html( $value ) );
		}
		echo '</ul>';
	}
	echo '</div>';
}

function ampcp_admin_video_form( $client, $video = null ) {
	$uid = $video ? (int) $video->id : 0;
	$att = $video ? (int) $video->attachment_id : 0;
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ampcp-form ampcp-video-form">
		<input type="hidden" name="action" value="ampcp_save_video">
		<input type="hidden" name="client_id" value="<?php echo (int) $client->id; ?>">
		<input type="hidden" name="video_id" value="<?php echo (int) $uid; ?>">
		<?php wp_nonce_field( 'ampcp_save_video' ); ?>
		<table class="form-table" role="presentation">
			<tr><th><label for="ampcp-title-<?php echo (int) $uid; ?>">Tytuł</label></th><td><input id="ampcp-title-<?php echo (int) $uid; ?>" name="title" type="text" class="regular-text" required maxlength="190" value="<?php echo esc_attr( $video ? $video->title : '' ); ?>"><p class="description">Po angielsku, klient go widzi.</p></td></tr>
			<tr><th>Plik wideo</th><td>
				<input type="hidden" name="attachment_id" class="ampcp-att-id" value="<?php echo (int) $att; ?>">
				<button type="button" class="button ampcp-pick">Wybierz albo wgraj plik MP4</button>
				<span class="ampcp-att-name"><?php echo $att ? esc_html( wp_basename( (string) get_attached_file( $att ) ) ) : ''; ?></span>
				<button type="button" class="button-link ampcp-att-clear" <?php echo $att ? '' : 'hidden'; ?>>usuń wybór</button>
				<p class="description">Zalecane: plik MP4 w bibliotece mediów. Odtwarza się pewnie na każdym telefonie i pozwala klientowi przypinać uwagi do momentu filmu. Największy plik, jaki przyjmie ten serwer: <strong><?php echo esc_html( size_format( wp_max_upload_size() ) ); ?></strong>.</p>
			</td></tr>
			<tr><th><label for="ampcp-url-<?php echo (int) $uid; ?>">albo link</label></th><td><input id="ampcp-url-<?php echo (int) $uid; ?>" name="source_url" type="url" class="large-text" maxlength="1000" placeholder="https://" value="<?php echo esc_attr( $video ? $video->source_url : '' ); ?>"><p class="description">Link do filmu na YouTubie (może być niepubliczny; nie prywatny): youtube.com/watch?v=…, youtu.be/…, youtube.com/shorts/…, youtube.com/embed/…<br>Albo bezpośredni adres pliku MP4, albo link do pliku na Dysku Google. Plik na Dysku musi mieć dostęp „Każda osoba mająca link”; odtwarzanie z Dysku bywa zawodne na telefonach i nie obsługuje uwag do momentu.</p></td></tr>
			<tr><th><label for="ampcp-aspect-<?php echo (int) $uid; ?>">Format (YouTube)</label></th><td>
				<?php $aspect = $video && isset( $video->aspect ) ? (string) $video->aspect : ''; ?>
				<select id="ampcp-aspect-<?php echo (int) $uid; ?>" name="aspect">
					<option value="" <?php selected( $aspect, '' ); ?>>Automatycznie (link do Shortsa = pionowy, inne = poziomy)</option>
					<option value="vertical" <?php selected( $aspect, 'vertical' ); ?>>Pionowy 9:16</option>
					<option value="horizontal" <?php selected( $aspect, 'horizontal' ); ?>>Poziomy 16:9</option>
				</select>
				<p class="description">Dotyczy tylko filmów z YouTube'a. Pionowy film wklejony jako zwykły link (watch?v=…) ustaw na „Pionowy”, inaczej będzie miał czarne pasy po bokach.</p>
			</td></tr>
			<tr><th>Rodzaj</th><td><label><input type="checkbox" name="is_pilot" value="1" <?php checked( $video && $video->is_pilot ); ?>> Film pilotażowy (klient dostaje dodatkowe pytania o treść i styl)</label></td></tr>
			<?php if ( $video ) : ?>
				<tr><th>Nowa wersja</th><td><label><input type="checkbox" name="new_version" value="1"> To jest poprawiona wersja: zwiększ numer wersji i poproś klienta o decyzję od nowa</label></td></tr>
			<?php endif; ?>
		</table>
		<?php submit_button( $video ? 'Zapisz film' : 'Dodaj film', $video ? 'secondary' : 'primary' ); ?>
	</form>
	<?php
}

function ampcp_admin_client_page( $client ) {
	$videos  = ampcp_videos( $client->id );
	$uploads = ampcp_uploads( $client->id );
	?>
	<div class="wrap ampcp">
		<p><a href="<?php echo esc_url( ampcp_admin_url() ); ?>">&larr; Wszyscy klienci</a></p>
		<h1><?php echo esc_html( ampcp_client_name( $client ) ); ?><?php echo $client->active ? '' : ' <span class="ampcp-tag">wyłączony</span>'; ?></h1>
		<?php ampcp_admin_notice(); ?>

		<div class="ampcp-box">
			<h2>Linki klienta</h2>
			<p class="description">Stałe, prywatne linki bez logowania. Kto ma link, widzi scenariusze i filmy tego klienta, więc wysyłamy je tylko klientowi.</p>
			<?php ampcp_copy_field( 'Your videos (akceptacja filmów)', ampcp_client_url( $client, 'videos' ) ); ?>
			<?php ampcp_copy_field( 'Send us your footage (materiały)', ampcp_client_url( $client, 'footage' ) ); ?>
			<?php ampcp_copy_field( 'Your scripts (akceptacja scenariuszy)', ampcp_client_url( $client, 'scripts' ) ); ?>
			<p class="description">Na stronie klienta są zakładki, więc każdy z tych linków prowadzi też do pozostałych dwóch stron.</p>
		</div>

		<?php ampcp_admin_scripts_section( $client ); ?>

		<h2>Filmy</h2>
		<?php if ( ! $videos ) : ?>
			<p>Brak filmów. Dodaj pierwszy poniżej.</p>
		<?php endif; ?>
		<?php foreach ( $videos as $v ) : ?>
			<?php
			$src = ampcp_video_source( $v );
			$fbs = ampcp_feedback_for( $v->id );
			?>
			<div class="ampcp-box ampcp-video">
				<h3>
					<?php echo esc_html( $v->title ); ?>
					<span class="ampcp-st ampcp-st-<?php echo esc_attr( $v->status ); ?>"><?php echo esc_html( ampcp_status_label( $v->status ) ); ?></span>
					<?php echo $v->is_pilot ? '<span class="ampcp-tag">pilotażowy</span>' : ''; ?>
					<span class="ampcp-tag">wersja <?php echo (int) $v->version; ?></span>
					<?php echo 'drive' === $src['kind'] ? '<span class="ampcp-tag">z Dysku Google</span>' : ''; ?>
					<?php echo 'youtube' === $src['kind'] ? '<span class="ampcp-tag">YouTube' . ( $src['vertical'] ? ' · pionowy' : ' · poziomy' ) . '</span>' : ''; ?>
				</h3>
				<p>
					<a href="<?php echo esc_url( $src['open'] ); ?>" target="_blank" rel="noopener">Otwórz film</a>
					· dodany <?php echo esc_html( ampcp_local_time( $v->created_at ) ); ?>
					<?php echo $v->decided_at ? ' · decyzja klienta ' . esc_html( ampcp_local_time( $v->decided_at ) ) : ''; ?>
				</p>
				<?php
				if ( $fbs ) {
					foreach ( $fbs as $fb ) {
						ampcp_admin_feedback( $fb );
					}
				} else {
					echo '<p class="description">Klient jeszcze się nie wypowiedział.</p>';
				}
				?>
				<details>
					<summary>Zmień film albo wgraj nową wersję</summary>
					<?php ampcp_admin_video_form( $client, $v ); ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ampcp-inline">
						<input type="hidden" name="action" value="ampcp_video_state">
						<input type="hidden" name="video_id" value="<?php echo (int) $v->id; ?>">
						<?php wp_nonce_field( 'ampcp_video_state' ); ?>
						<?php if ( 'review' !== $v->status ) : ?>
							<button type="submit" name="do" value="reopen" class="button" onclick="return confirm('Cofnąć decyzję klienta? Film znowu będzie czekał na akceptację. Historia opinii zostaje.');">Cofnij decyzję klienta</button>
						<?php endif; ?>
						<button type="submit" name="do" value="delete" class="button button-link-delete" onclick="return confirm('Usunąć ten film z listy klienta razem z jego opiniami? Pliku w bibliotece mediów to nie usuwa.');">Usuń film</button>
					</form>
				</details>
			</div>
		<?php endforeach; ?>

		<div class="ampcp-box">
			<h2>Dodaj film</h2>
			<?php ampcp_admin_video_form( $client ); ?>
		</div>

		<h2>Materiały od klienta</h2>
		<?php if ( ! $uploads ) : ?>
			<p>Klient nie przysłał jeszcze materiałów.</p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th>Kiedy</th><th>Pliki</th><th>Notka klienta</th><th>Stan</th></tr></thead>
				<tbody>
				<?php foreach ( $uploads as $u ) : ?>
					<?php
					$files = json_decode( $u->files, true ) ?: array();
					$state = array(
						'open'    => 'w trakcie wysyłki',
						'partial' => 'przerwane (część plików doszła)',
						'done'    => 'komplet',
					);
					?>
					<tr>
						<td><?php echo esc_html( ampcp_local_time( $u->created_at ) ); ?></td>
						<td>
							<?php if ( $files ) : ?>
								<ul class="ampcp-files">
								<?php foreach ( $files as $f ) : ?>
									<li><a href="<?php echo esc_url( $f['drive_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $f['name'] ); ?></a> <span class="description"><?php echo esc_html( size_format( $f['size'] ) . ( 'voice' === $f['kind'] ? ' · głosówka' : '' ) ); ?></span></li>
								<?php endforeach; ?>
								</ul>
							<?php else : ?>
								<span class="description">bez plików</span>
							<?php endif; ?>
							<?php if ( $u->folder_url ) : ?>
								<a href="<?php echo esc_url( $u->folder_url ); ?>" target="_blank" rel="noopener">Folder na Dysku</a>
							<?php endif; ?>
						</td>
						<td class="ampcp-quote"><?php echo nl2br( esc_html( $u->note ) ); ?></td>
						<td><?php echo esc_html( isset( $state[ $u->status ] ) ? $state[ $u->status ] : $u->status ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2>Dane klienta</h2>
		<?php ampcp_admin_client_form( $client ); ?>

		<div class="ampcp-box">
			<h2>Dostęp</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ampcp-inline">
				<input type="hidden" name="action" value="ampcp_client_state">
				<input type="hidden" name="client_id" value="<?php echo (int) $client->id; ?>">
				<?php wp_nonce_field( 'ampcp_client_state' ); ?>
				<button type="submit" name="do" value="toggle" class="button"><?php echo $client->active ? 'Wyłącz klienta (linki przestaną działać)' : 'Włącz klienta'; ?></button>
				<button type="submit" name="do" value="token" class="button" onclick="return confirm('Wygenerować nowe linki? Stare przestaną działać i trzeba będzie wysłać klientowi nowe.');">Wygeneruj nowe linki</button>
			</form>
			<p class="description">Nowe linki przydają się, gdy link trafił do kogoś, kto nie powinien go mieć.</p>
		</div>
	</div>
	<?php
}

function ampcp_handle_save_video() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_save_video' );
	$client = ampcp_client( (int) ampcp_post( 'client_id' ) );
	if ( ! $client ) {
		ampcp_admin_back( 'err_video' );
	}
	$back  = array( 'client' => $client->id );
	$video = ampcp_video( (int) ampcp_post( 'video_id' ) );
	if ( $video && (int) $video->client_id !== (int) $client->id ) {
		ampcp_admin_back( 'err_video', $back );
	}
	$title = substr( ampcp_post( 'title' ), 0, 190 );
	$att   = (int) ampcp_post( 'attachment_id' );
	if ( $att && 0 !== strpos( (string) get_post_mime_type( $att ), 'video/' ) ) {
		$att = 0;
	}
	$url = isset( $_POST['source_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['source_url'] ) ), array( 'https' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( '' === $title || ( ! $att && '' === $url ) ) {
		ampcp_admin_back( 'err_video', $back );
	}
	// Link do YouTube'a musi wskazywać konkretny film; kanał, playlista albo ucięty link są odrzucane.
	if ( ! $att && ampcp_is_youtube_url( $url ) && ! ampcp_youtube_parse( $url ) ) {
		ampcp_admin_back( 'err_youtube', $back );
	}
	$aspect = ampcp_post( 'aspect' );
	$now  = ampcp_now();
	$data = array(
		'title'         => $title,
		'attachment_id' => $att,
		'source_url'    => $att ? '' : $url,
		'is_pilot'      => empty( $_POST['is_pilot'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing
		'aspect'        => in_array( $aspect, array( 'vertical', 'horizontal' ), true ) ? $aspect : '',
		'updated_at'    => $now,
	);
	if ( $video ) {
		$msg = 'video_saved';
		if ( ! empty( $_POST['new_version'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$data['version']    = (int) $video->version + 1;
			$data['status']     = 'review';
			$data['decided_at'] = null;
			$msg                = 'video_version';
		}
		$wpdb->update( ampcp_table( 'videos' ), $data, array( 'id' => $video->id ) );
		ampcp_admin_back( $msg, $back );
	}
	$data['client_id']  = (int) $client->id;
	$data['created_at'] = $now;
	$data['status']     = 'review';
	$data['version']    = 1;
	$wpdb->insert( ampcp_table( 'videos' ), $data );
	ampcp_admin_back( 'video_added', $back );
}
add_action( 'admin_post_ampcp_save_video', 'ampcp_handle_save_video' );

function ampcp_handle_video_state() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_video_state' );
	$video = ampcp_video( (int) ampcp_post( 'video_id' ) );
	if ( ! $video ) {
		ampcp_admin_back( 'video_saved' );
	}
	$back = array( 'client' => (int) $video->client_id );
	if ( 'delete' === ampcp_post( 'do' ) ) {
		$wpdb->delete( ampcp_table( 'videos' ), array( 'id' => $video->id ) );
		$wpdb->delete( ampcp_table( 'feedback' ), array( 'video_id' => $video->id ) );
		ampcp_admin_back( 'video_deleted', $back );
	}
	// Cofnięcie decyzji: nowy numer wersji, żeby stara opinia nie pokazywała się klientowi jako bieżąca.
	$wpdb->update(
		ampcp_table( 'videos' ),
		array(
			'status'     => 'review',
			'decided_at' => null,
			'version'    => (int) $video->version + 1,
			'updated_at' => ampcp_now(),
		),
		array( 'id' => $video->id )
	);
	ampcp_admin_back( 'video_reopened', $back );
}
add_action( 'admin_post_ampcp_video_state', 'ampcp_handle_video_state' );

/* ---------- ustawienia i dziennik zdarzeń ---------- */

function ampcp_admin_settings_page() {
	global $wpdb;
	if ( ! current_user_can( ampcp_capability() ) ) {
		return;
	}
	ampcp_ensure_secret();
	$raw_script = trim( (string) get_option( 'ampcp_script_url', '' ) );
	$raw_hook   = trim( (string) get_option( 'ampcp_webhook_url', '' ) );
	$code       = str_replace( '__AMPCP_SECRET__', ampcp_secret(), (string) file_get_contents( AMPCP_DIR . 'apps-script/Code.gs' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$table      = ampcp_table( 'events' );
	$events     = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$check      = get_transient( 'ampcp_script_check' );
	$ev_status  = array(
		'sent'    => 'wysłane',
		'pending' => 'czeka na ponowienie',
		'failed'  => 'nieudane',
		'off'     => 'niewysłane (brak adresu webhooka)',
	);
	?>
	<div class="wrap ampcp">
		<h1>Portal klienta: ustawienia</h1>
		<?php ampcp_admin_notice(); ?>
		<?php if ( $check ) : ?>
			<div class="notice notice-<?php echo esc_attr( $check[0] ); ?>"><p><?php echo esc_html( $check[1] ); ?></p></div>
			<?php delete_transient( 'ampcp_script_check' ); ?>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ampcp_save_settings">
			<?php wp_nonce_field( 'ampcp_save_settings' ); ?>
			<h2>Wysyłka materiałów na Dysk Google</h2>
			<table class="form-table" role="presentation">
				<tr><th><label for="ampcp-script">Adres skryptu Google</label></th><td>
					<input id="ampcp-script" name="script_url" type="url" class="large-text code" value="<?php echo esc_attr( $raw_script ); ?>" placeholder="https://script.google.com/macros/s/…/exec">
					<?php if ( $raw_script && ! ampcp_script_url() ) : ?>
						<p class="ampcp-err">Ten adres nie wygląda jak adres aplikacji internetowej Apps Script (powinien kończyć się na /exec).</p>
					<?php endif; ?>
					<p class="description">Osobny skrypt dla tej wtyczki (nie ten z Avatar Capture). Kod do wklejenia jest niżej. Puste = strona „Send us your footage” pokazuje komunikat, że wysyłka jest chwilowo niedostępna.</p>
				</td></tr>
				<tr><th><label for="ampcp-max">Największy plik (MB)</label></th><td><input id="ampcp-max" name="max_mb" type="number" min="10" max="3072" class="small-text" value="<?php echo (int) ( ampcp_max_bytes() / 1048576 ); ?>"> <span class="description">Domyślnie 2048. Do <?php echo (int) AMPCP_MAX_FILES; ?> plików w jednej paczce.</span></td></tr>
			</table>
			<h2>Webhook (Make)</h2>
			<table class="form-table" role="presentation">
				<tr><th><label for="ampcp-hook">Adres webhooka</label></th><td>
					<input id="ampcp-hook" name="webhook_url" type="url" class="large-text code" value="<?php echo esc_attr( $raw_hook ); ?>" placeholder="https://hook.eu1.make.com/…">
					<?php if ( $raw_hook && ! ampcp_webhook_url() ) : ?>
						<p class="ampcp-err">Adres musi zaczynać się od https://.</p>
					<?php endif; ?>
					<p class="description">Puste = nic nie wysyłamy (zdarzenia i tak zapisują się w dzienniku poniżej). Zdarzenia: akceptacja filmu, uwagi do filmu, nowe materiały, akceptacja scenariusza, uwagi do scenariusza. Format: plik WEBHOOK.md we wtyczce.</p>
				</td></tr>
				<tr><th>Sekret podpisu</th><td><input type="text" readonly class="large-text code" value="<?php echo esc_attr( (string) get_option( 'ampcp_webhook_secret', '' ) ); ?>" onfocus="this.select()"><p class="description">Każde zdarzenie ma nagłówek X-AMPCP-Signature (HMAC SHA-256 treści tym sekretem). Odbiornik może go sprawdzać, ale nie musi.</p></td></tr>
			</table>
			<?php submit_button( 'Zapisz ustawienia' ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ampcp-inline">
			<input type="hidden" name="action" value="ampcp_tools">
			<?php wp_nonce_field( 'ampcp_tools' ); ?>
			<button type="submit" name="do" value="check_script" class="button">Sprawdź połączenie ze skryptem Google</button>
			<button type="submit" name="do" value="test_webhook" class="button">Wyślij zdarzenie testowe na webhook</button>
		</form>

		<h2 id="ampcp-api">Wejście dla automatu</h2>
		<p>Automat (np. Make) może bez klikania w panelu: założyć klienta, wstawić mu paczkę scenariuszy, dodać film z linku YouTube'a i odczytać statusy. Każde wywołanie musi mieć nagłówek <code>X-AMPCP-Key</code> z poniższym kluczem; bez niego albo z błędnym kluczem serwer odpowiada 401.</p>
		<table class="form-table" role="presentation">
			<tr><th>Adres</th><td><input type="text" readonly class="large-text code" value="<?php echo esc_attr( rest_url( 'ampcp/v1/scripts' ) ); ?>" onfocus="this.select()"><p class="description">Scenariusze: POST = dodaj paczkę, GET z <code>?client_ref=…</code> = statusy scenariuszy klienta, DELETE = wycofaj scenariusz.</p>
				<p><code><?php echo esc_html( rest_url( 'ampcp/v1/clients' ) ); ?></code><br><span class="description">Klienci: POST = załóż klienta albo zwróć istniejącego (po <code>client_ref</code>; <code>"active": false</code> wyłącza jego linki), GET = lista klientów z linkami i licznikami.</span></p>
				<p><code><?php echo esc_html( rest_url( 'ampcp/v1/videos' ) ); ?></code><br><span class="description">Filmy: POST = dodaj film z linku YouTube'a, GET z <code>?client_ref=…</code> = statusy i uwagi do filmów klienta.</span></p></td></tr>
			<tr><th>Klucz (X-AMPCP-Key)</th><td><input type="text" readonly class="large-text code" value="<?php echo esc_attr( (string) get_option( 'ampcp_api_key', '' ) ); ?>" onfocus="this.select()"><p class="description">Trzymaj go tylko w automacie. Kto ma klucz, może zakładać i wyłączać klientów, dodawać im scenariusze i filmy, usuwać scenariusze oraz czytać prywatne linki.</p></td></tr>
			<tr><th>Przykład treści (scenariusze)</th><td><pre class="ampcp-pre">{
  "client_ref": "identyfikator klienta z panelu",
  "batch": "Month 1",
  "scripts": [
    { "external_id": "m1-01", "number": 1, "title": "Script title", "hook": "First line that stops the scroll", "body": "Full script text…" }
  ]
}</pre><p class="description">Pełny opis pól i odpowiedzi: plik WEBHOOK.md we wtyczce, rozdziały „Wejście: …”.</p></td></tr>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ampcp-inline">
			<input type="hidden" name="action" value="ampcp_tools">
			<?php wp_nonce_field( 'ampcp_tools' ); ?>
			<button type="submit" name="do" value="new_api_key" class="button" onclick="return confirm('Wygenerować nowy klucz? Stary od razu przestanie działać i trzeba będzie wpisać nowy w automacie.');">Wygeneruj nowy klucz</button>
		</form>

		<h2>Kod skryptu Google</h2>
		<ol>
			<li>Otwórz <a href="https://script.google.com/" target="_blank" rel="noopener">script.google.com</a> na koncie, na którym jest folder „Client Uploads”, i utwórz nowy projekt.</li>
			<li>Skopiuj poniższy kod (ma już wpisany sekret tej strony) i wklej w miejsce zawartości pliku Code.gs.</li>
			<li>Wybierz funkcję „setup”, kliknij Uruchom i zezwól na uprawnienia.</li>
			<li>Wdróż → Nowe wdrożenie → Aplikacja internetowa. Wykonaj jako: Ja. Kto ma dostęp: Każdy.</li>
			<li>Adres aplikacji (kończy się na /exec) wklej powyżej, zapisz i kliknij „Sprawdź połączenie”.</li>
		</ol>
		<p><button type="button" class="button ampcp-copy-btn" data-copy-from="#ampcp-code">Kopiuj kod</button></p>
		<textarea id="ampcp-code" class="large-text code" rows="12" readonly><?php echo esc_textarea( $code ); ?></textarea>

		<h2>Dziennik zdarzeń (ostatnie 50)</h2>
		<table class="widefat striped">
			<thead><tr><th>Kiedy</th><th>Zdarzenie</th><th>Klient</th><th>Stan</th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $events ) : ?>
				<tr><td colspan="5">Brak zdarzeń.</td></tr>
			<?php endif; ?>
			<?php foreach ( $events as $e ) : ?>
				<?php $c = $e->client_id ? ampcp_client( $e->client_id ) : null; ?>
				<tr>
					<td><?php echo esc_html( ampcp_local_time( $e->created_at ) ); ?></td>
					<td><code><?php echo esc_html( $e->type ); ?></code><details><summary>treść</summary><pre class="ampcp-pre"><?php echo esc_html( (string) wp_json_encode( json_decode( $e->payload ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre></details></td>
					<td><?php echo $c ? esc_html( ampcp_client_name( $c ) ) : ''; ?></td>
					<td><?php echo esc_html( isset( $ev_status[ $e->status ] ) ? $ev_status[ $e->status ] : $e->status ); ?><?php echo $e->last_error ? '<br><span class="ampcp-err">' . esc_html( $e->last_error ) . '</span>' : ''; ?><?php echo $e->attempts ? ' <span class="description">(prób: ' . (int) $e->attempts . ')</span>' : ''; ?></td>
					<td>
						<?php if ( 'sent' !== $e->status ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="ampcp_tools">
								<input type="hidden" name="event_id" value="<?php echo (int) $e->id; ?>">
								<?php wp_nonce_field( 'ampcp_tools' ); ?>
								<button type="submit" name="do" value="resend" class="button button-small">Wyślij ponownie</button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

function ampcp_handle_save_settings() {
	ampcp_admin_guard( 'ampcp_save_settings' );
	foreach ( array( 'script_url', 'webhook_url' ) as $key ) {
		$value = isset( $_POST[ $key ] ) ? esc_url_raw( trim( wp_unslash( $_POST[ $key ] ) ), array( 'https' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_option( 'ampcp_' . $key, $value, false );
	}
	update_option( 'ampcp_max_mb', max( 10, min( 3072, (int) ampcp_post( 'max_mb' ) ) ), false );
	ampcp_admin_back( 'settings_saved', array(), 'ampcp-settings' );
}
add_action( 'admin_post_ampcp_save_settings', 'ampcp_handle_save_settings' );

function ampcp_handle_tools() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_tools' );
	$do = ampcp_post( 'do' );
	if ( 'resend' === $do ) {
		if ( ! ampcp_webhook_url() ) {
			ampcp_admin_back( 'err_webhook', array(), 'ampcp-settings' );
		}
		$ok = ampcp_send_event( (int) ampcp_post( 'event_id' ) );
		ampcp_admin_back( $ok ? 'event_sent' : 'event_failed', array(), 'ampcp-settings' );
	}
	if ( 'new_api_key' === $do ) {
		update_option( 'ampcp_api_key', wp_generate_password( 48, false, false ), false );
		ampcp_admin_back( 'api_key_new', array(), 'ampcp-settings' );
	}
	if ( 'test_webhook' === $do ) {
		$url = ampcp_webhook_url();
		if ( ! $url ) {
			ampcp_admin_back( 'err_webhook', array(), 'ampcp-settings' );
		}
		$body = wp_json_encode(
			array(
				'event'    => 'test',
				'event_id' => 'evt_' . wp_generate_password( 20, false, false ),
				'sent_at'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'site'     => home_url( '/' ),
			)
		);
		$wpdb->insert(
			ampcp_table( 'events' ),
			array(
				'created_at' => ampcp_now(),
				'type'       => 'test',
				'payload'    => $body,
				'status'     => 'pending',
			)
		);
		$ok = ampcp_send_event( (int) $wpdb->insert_id );
		ampcp_admin_back( $ok ? 'test_sent' : 'event_failed', array(), 'ampcp-settings' );
	}
	if ( 'check_script' === $do ) {
		set_transient( 'ampcp_script_check', ampcp_check_script(), 60 );
		ampcp_admin_back( '', array(), 'ampcp-settings' );
	}
	ampcp_admin_back( '', array(), 'ampcp-settings' );
}
add_action( 'admin_post_ampcp_tools', 'ampcp_handle_tools' );

/**
 * Sprawdza, czy skrypt Google odpowiada i czy ma ten sam sekret co wtyczka. Niczego nie zapisuje na Dysku.
 */
function ampcp_check_script() {
	$url = ampcp_script_url();
	if ( ! $url ) {
		return array( 'error', 'Najpierw wpisz i zapisz adres skryptu Google.' );
	}
	$resp = wp_remote_post(
		$url,
		array(
			'timeout'     => 25,
			'redirection' => 5,
			'headers'     => array( 'Content-Type' => 'text/plain;charset=utf-8' ),
			'body'        => wp_json_encode(
				array(
					'action' => 'check',
					'ticket' => ampcp_make_ticket( 'check', 'check', 'text/plain', 1, 'check' ),
				)
			),
		)
	);
	if ( is_wp_error( $resp ) ) {
		return array( 'error', 'Skrypt nie odpowiada: ' . $resp->get_error_message() );
	}
	$data = json_decode( wp_remote_retrieve_body( $resp ), true );
	if ( ! is_array( $data ) ) {
		return array( 'error', 'Skrypt odpowiedział czymś innym niż oczekiwano (kod ' . (int) wp_remote_retrieve_response_code( $resp ) . '). Sprawdź, czy wdrożenie ma dostęp „Każdy” i czy adres kończy się na /exec.' );
	}
	if ( ! empty( $data['ok'] ) && ! empty( $data['checked'] ) ) {
		return array( 'success', 'Skrypt Google odpowiada i ma ten sam sekret. Wysyłka materiałów jest gotowa.' );
	}
	return array( 'error', 'Skrypt odpowiada, ale odrzucił bilet (' . ( isset( $data['error'] ) ? $data['error'] : 'brak szczegółów' ) . '). Wklej do skryptu aktualny kod z tej strony i wdróż nową wersję.' );
}
