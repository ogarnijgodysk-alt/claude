<?php
/**
 * Scenariusze: strona klienta „Your scripts” (akceptacja albo uwagi), wejście dla automatu (REST z kluczem),
 * zdarzenia script_approved / script_feedback i sekcja w panelu obsługi.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMPCP_MAX_SCRIPTS', 50 ); // scenariuszy w jednej paczce

/* ---------- dane ---------- */

function ampcp_scripts( $client_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'scripts' ) . ' WHERE client_id = %d ORDER BY number ASC, id ASC', $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_script( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'scripts' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_script_feedback_for( $script_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'script_feedback' ) . ' WHERE script_id = %d ORDER BY id DESC', $script_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_next_script_number( $client_id ) {
	global $wpdb;
	return 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(number) FROM ' . ampcp_table( 'scripts' ) . ' WHERE client_id = %d', $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ampcp_cut( $text, $max ) {
	return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, $max ) : substr( (string) $text, 0, $max );
}

/**
 * Czyści jeden scenariusz z dowolnego wejścia (panel, REST). Zwraca tablicę pól albo tekst błędu.
 */
function ampcp_clean_script( $raw ) {
	$raw   = is_array( $raw ) ? $raw : array();
	$title = ampcp_cut( sanitize_text_field( (string) ( is_scalar( $raw['title'] ?? '' ) ? $raw['title'] ?? '' : '' ) ), 190 );
	$hook  = ampcp_cut( sanitize_textarea_field( (string) ( is_scalar( $raw['hook'] ?? '' ) ? $raw['hook'] ?? '' : '' ) ), 1000 );
	$body  = ampcp_cut( sanitize_textarea_field( (string) ( is_scalar( $raw['body'] ?? '' ) ? $raw['body'] ?? '' : '' ) ), 20000 );
	if ( '' === $title ) {
		return 'title is required';
	}
	if ( '' === $body ) {
		return 'body is required';
	}
	return array(
		'title'       => $title,
		'hook'        => $hook,
		'body'        => $body,
		'number'      => isset( $raw['number'] ) && is_numeric( $raw['number'] ) ? max( 0, min( 100000, (int) $raw['number'] ) ) : 0,
		'external_id' => ampcp_cut( sanitize_text_field( (string) ( is_scalar( $raw['external_id'] ?? '' ) ? $raw['external_id'] ?? '' : '' ) ), 100 ),
	);
}

/**
 * Zapisuje paczkę scenariuszy klienta. Scenariusz z external_id, który już istnieje, jest aktualizowany:
 * zmieniona treść = nowa wersja i ponowna prośba o decyzję; ta sama treść = bez zmian (bezpieczne ponowienie).
 * Zwraca array( 'created' => [...], 'updated' => [...], 'unchanged' => [...] ) z obiektami scenariuszy.
 */
function ampcp_save_scripts( $client, array $items, $batch ) {
	global $wpdb;
	$table = ampcp_table( 'scripts' );
	$now   = ampcp_now();
	$next  = ampcp_next_script_number( $client->id );
	$out   = array(
		'created'   => array(),
		'updated'   => array(),
		'unchanged' => array(),
	);
	foreach ( $items as $item ) {
		$existing = null;
		if ( '' !== $item['external_id'] ) {
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_id = %d AND external_id = %s", $client->id, $item['external_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( $existing ) {
			$same = $existing->title === $item['title'] && $existing->hook === $item['hook'] && $existing->body === $item['body'];
			if ( $same ) {
				$out['unchanged'][] = $existing;
				continue;
			}
			$wpdb->update(
				$table,
				array(
					'title'      => $item['title'],
					'hook'       => $item['hook'],
					'body'       => $item['body'],
					'number'     => $item['number'] ? $item['number'] : (int) $existing->number,
					'version'    => (int) $existing->version + 1,
					'status'     => 'review',
					'decided_at' => null,
					'updated_at' => $now,
				),
				array( 'id' => $existing->id )
			);
			$out['updated'][] = ampcp_script( $existing->id );
			continue;
		}
		$number = $item['number'] ? $item['number'] : $next;
		$next   = max( $next, $number ) + 1;
		$wpdb->insert(
			$table,
			array(
				'client_id'   => (int) $client->id,
				'created_at'  => $now,
				'updated_at'  => $now,
				'batch'       => $batch,
				'external_id' => $item['external_id'],
				'number'      => $number,
				'title'       => $item['title'],
				'hook'        => $item['hook'],
				'body'        => $item['body'],
				'version'     => 1,
				'status'      => 'review',
			)
		);
		$out['created'][] = ampcp_script( (int) $wpdb->insert_id );
	}
	return $out;
}

/* ---------- strona klienta ---------- */

function ampcp_script_view( $script ) {
	global $wpdb;
	$fb = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'script_feedback' ) . ' WHERE script_id = %d AND version = %d ORDER BY id DESC LIMIT 1', $script->id, $script->version ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return array(
		'id'      => (int) $script->id,
		'number'  => (int) $script->number,
		'title'   => $script->title,
		'hook'    => $script->hook,
		'body'    => $script->body,
		'version' => (int) $script->version,
		'status'  => $script->status,
		'decided' => $script->decided_at ? mysql2date( 'M j, Y', $script->decided_at ) : '',
		'comment' => $fb ? $fb->comment : '',
	);
}

function ampcp_script_payload( $script ) {
	return array(
		'id'          => (int) $script->id,
		'number'      => (int) $script->number,
		'title'       => $script->title,
		'batch'       => $script->batch,
		'external_id' => $script->external_id,
		'version'     => (int) $script->version,
		'status'      => $script->status,
	);
}

/**
 * Zapisuje decyzję klienta o jednym scenariuszu. Zwraca odświeżony scenariusz albo null, gdy ktoś był szybszy
 * (druga karta, podwójne kliknięcie, nowa wersja wstawiona w międzyczasie).
 */
function ampcp_decide_script( $client, $script, $decision, $comment, $all, WP_REST_Request $request ) {
	global $wpdb;
	$now     = ampcp_now();
	$table   = ampcp_table( 'scripts' );
	$status  = 'approved' === $decision ? 'approved' : 'changes';
	$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, decided_at = %s, updated_at = %s WHERE id = %d AND client_id = %d AND status = 'review' AND version = %d", $status, $now, $now, $script->id, $client->id, $script->version ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $claimed ) {
		return null;
	}
	$wpdb->insert(
		ampcp_table( 'script_feedback' ),
		array(
			'script_id'    => (int) $script->id,
			'client_id'    => (int) $client->id,
			'created_at'   => $now,
			'version'      => (int) $script->version,
			'decision'     => $decision,
			'comment'      => $comment,
			'approved_all' => $all ? 1 : 0,
			'ip'           => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			'user_agent'   => substr( sanitize_text_field( (string) $request->get_header( 'user_agent' ) ), 0, 250 ),
		)
	);
	$script = ampcp_script( $script->id );
	ampcp_emit(
		'approved' === $decision ? 'script_approved' : 'script_feedback',
		$client,
		array(
			'script'   => ampcp_script_payload( $script ),
			'feedback' => array(
				'decision'     => $decision,
				'comment'      => $comment,
				'approved_all' => (bool) $all,
				'decided_at'   => ampcp_iso( $now ),
			),
		),
		(bool) $all
	);
	return $script;
}

function ampcp_api_script_feedback( WP_REST_Request $request ) {
	$client = ampcp_api_client( $request );
	if ( ! $client ) {
		return ampcp_api_error( 'bad_link', 'This link is not valid.', 403 );
	}
	$script = ampcp_script( (int) $request->get_param( 'script_id' ) );
	// Scenariusz musi należeć do klienta z tokenu.
	if ( ! $script || (int) $script->client_id !== (int) $client->id ) {
		return ampcp_api_error( 'no_script', 'Script not found.', 404 );
	}
	$decision = (string) $request->get_param( 'decision' );
	if ( ! in_array( $decision, array( 'approved', 'changes' ), true ) ) {
		return ampcp_api_error( 'bad_decision', 'Please choose Approve or Request changes.' );
	}
	$comment = 'changes' === $decision ? ampcp_text( $request->get_param( 'comment' ), 4000 ) : '';
	if ( 'changes' === $decision && '' === $comment ) {
		return ampcp_api_error( 'empty', 'Please tell us what to change.' );
	}
	if ( 'review' !== $script->status || (int) $request->get_param( 'version' ) !== (int) $script->version ) {
		return ampcp_api_error( 'stale', 'This script was updated. Please reload the page.', 409 );
	}
	$script = ampcp_decide_script( $client, $script, $decision, $comment, false, $request );
	if ( ! $script ) {
		return ampcp_api_error( 'stale', 'This script was updated. Please reload the page.', 409 );
	}
	return ampcp_api_ok( array( 'script' => ampcp_script_view( $script ) ) );
}

/**
 * „Approve all”: akceptuje tylko te scenariusze, które klient miał na ekranie (identyfikator + wersja),
 * więc scenariusz dodany albo zmieniony po otwarciu strony nie zostanie zaakceptowany w ciemno.
 */
function ampcp_api_scripts_approve_all( WP_REST_Request $request ) {
	$client = ampcp_api_client( $request );
	if ( ! $client ) {
		return ampcp_api_error( 'bad_link', 'This link is not valid.', 403 );
	}
	$seen = $request->get_param( 'scripts' );
	$seen = is_array( $seen ) ? array_slice( $seen, 0, 200 ) : array();
	$done = 0;
	foreach ( $seen as $item ) {
		$script = is_array( $item ) && isset( $item['id'] ) ? ampcp_script( (int) $item['id'] ) : null;
		if ( ! $script || (int) $script->client_id !== (int) $client->id || 'review' !== $script->status || (int) ( $item['version'] ?? 0 ) !== (int) $script->version ) {
			continue;
		}
		if ( ampcp_decide_script( $client, $script, 'approved', '', true, $request ) ) {
			++$done;
		}
	}
	return ampcp_api_ok(
		array(
			'approved' => $done,
			'scripts'  => array_map( 'ampcp_script_view', ampcp_scripts( $client->id ) ),
		)
	);
}

/* ---------- wejście dla automatu (Make): klucz w nagłówku X-AMPCP-Key ---------- */

function ampcp_api_key_ok( WP_REST_Request $request ) {
	$key  = (string) get_option( 'ampcp_api_key', '' );
	$sent = (string) $request->get_header( 'x_ampcp_key' );
	if ( '' === $key || '' === $sent || ! hash_equals( $key, $sent ) ) {
		return new WP_Error( 'ampcp_unauthorized', 'Missing or wrong X-AMPCP-Key header.', array( 'status' => 401 ) );
	}
	return true;
}

/**
 * Klient wskazany przez automat: client_id albo client_ref (identyfikator z CRM). Zwraca klienta albo odpowiedź z błędem.
 */
function ampcp_api_find_client( WP_REST_Request $request ) {
	global $wpdb;
	$id  = (int) $request->get_param( 'client_id' );
	$ref = sanitize_text_field( (string) ( is_scalar( $request->get_param( 'client_ref' ) ) ? $request->get_param( 'client_ref' ) : '' ) );
	if ( $id ) {
		$client = ampcp_client( $id );
		if ( $client && '' !== $ref && $client->ref !== $ref ) {
			return ampcp_api_error( 'client_mismatch', 'client_id and client_ref point to different clients.', 409 );
		}
		return $client ? $client : ampcp_api_error( 'no_client', 'Client not found.', 404 );
	}
	if ( '' === $ref ) {
		return ampcp_api_error( 'no_client', 'Send client_ref or client_id.', 400 );
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'clients' ) . ' WHERE ref = %s', $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( ! $rows ) {
		return ampcp_api_error( 'no_client', 'Client not found.', 404 );
	}
	if ( count( $rows ) > 1 ) {
		return ampcp_api_error( 'ambiguous_client', 'More than one client has this client_ref. Use client_id.', 409 );
	}
	return $rows[0];
}

function ampcp_api_script_row( $script ) {
	$row               = ampcp_script_payload( $script );
	$row['decided_at'] = $script->decided_at ? ampcp_iso( $script->decided_at ) : null;
	return $row;
}

/**
 * Wiersz statusu z treścią ostatniej uwagi do bieżącej wersji: żeby nadzorca widział ją bez webhooka.
 */
function ampcp_api_script_status( $script ) {
	$row            = ampcp_api_script_row( $script );
	$view           = ampcp_script_view( $script );
	$row['comment'] = 'changes' === $script->status ? $view['comment'] : '';
	return $row;
}

function ampcp_api_scripts_in( WP_REST_Request $request ) {
	$client = ampcp_api_find_client( $request );
	if ( $client instanceof WP_REST_Response ) {
		return $client;
	}
	$raw = $request->get_param( 'scripts' );
	if ( ! is_array( $raw ) || ! $raw ) {
		return ampcp_api_error( 'no_scripts', 'Send a non-empty "scripts" array.', 400 );
	}
	if ( count( $raw ) > AMPCP_MAX_SCRIPTS ) {
		return ampcp_api_error( 'too_many', sprintf( 'Send up to %d scripts at a time.', AMPCP_MAX_SCRIPTS ), 400 );
	}
	// Najpierw sprawdzamy całą paczkę: albo wchodzi cała, albo nic.
	$items = array();
	$seen  = array();
	foreach ( array_values( $raw ) as $i => $one ) {
		$item = ampcp_clean_script( $one );
		if ( ! is_array( $item ) ) {
			return ampcp_api_error( 'bad_script', sprintf( 'scripts[%d]: %s', $i, $item ), 400, array( 'index' => $i ) );
		}
		if ( '' !== $item['external_id'] ) {
			if ( isset( $seen[ $item['external_id'] ] ) ) {
				return ampcp_api_error( 'bad_script', sprintf( 'scripts[%d]: external_id repeats inside this request', $i ), 400, array( 'index' => $i ) );
			}
			$seen[ $item['external_id'] ] = true;
		}
		$items[] = $item;
	}
	$batch  = ampcp_cut( sanitize_text_field( (string) ( is_scalar( $request->get_param( 'batch' ) ) ? $request->get_param( 'batch' ) : '' ) ), 100 );
	$result = ampcp_save_scripts( $client, $items, $batch );
	return ampcp_api_ok(
		array(
			'client'      => array(
				'id'  => (int) $client->id,
				'ref' => $client->ref,
			),
			'scripts_url' => ampcp_client_url( $client, 'scripts' ),
			'created'     => array_map( 'ampcp_api_script_row', $result['created'] ),
			'updated'     => array_map( 'ampcp_api_script_row', $result['updated'] ),
			'unchanged'   => array_map( 'ampcp_api_script_row', $result['unchanged'] ),
		)
	);
}

function ampcp_api_scripts_out( WP_REST_Request $request ) {
	$client = ampcp_api_find_client( $request );
	if ( $client instanceof WP_REST_Response ) {
		return $client;
	}
	return ampcp_api_ok(
		array(
			'client'      => array(
				'id'  => (int) $client->id,
				'ref' => $client->ref,
			),
			'scripts_url' => ampcp_client_url( $client, 'scripts' ),
			'scripts'     => array_map( 'ampcp_api_script_status', ampcp_scripts( $client->id ) ),
		)
	);
}

/**
 * Wycofanie scenariusza przez automat: usuwa scenariusz razem z opiniami klienta, tak jak „Usuń scenariusz” w panelu.
 * Scenariusz wskazuje external_id albo id; zawsze w obrębie klienta z client_ref / client_id.
 */
function ampcp_api_scripts_delete( WP_REST_Request $request ) {
	global $wpdb;
	$client = ampcp_api_find_client( $request );
	if ( $client instanceof WP_REST_Response ) {
		return $client;
	}
	$table    = ampcp_table( 'scripts' );
	$id       = (int) $request->get_param( 'id' );
	$external = $request->get_param( 'external_id' );
	$external = ampcp_cut( sanitize_text_field( is_scalar( $external ) ? (string) $external : '' ), 100 );
	if ( ! $id && '' === $external ) {
		return ampcp_api_error( 'no_script_id', 'Send external_id or id of the script.', 400 );
	}
	if ( $id ) {
		$script = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND client_id = %d", $id, $client->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $script && '' !== $external && $script->external_id !== $external ) {
			return ampcp_api_error( 'script_mismatch', 'id and external_id point to different scripts.', 409 );
		}
	} else {
		$script = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_id = %d AND external_id = %s ORDER BY id ASC LIMIT 1", $client->id, $external ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	if ( ! $script ) {
		return ampcp_api_error( 'no_script', 'Script not found for this client.', 404 );
	}
	$wpdb->delete( $table, array( 'id' => $script->id ) );
	$wpdb->delete( ampcp_table( 'script_feedback' ), array( 'script_id' => $script->id ) );
	return ampcp_api_ok(
		array(
			'client'  => array(
				'id'  => (int) $client->id,
				'ref' => $client->ref,
			),
			'deleted' => ampcp_api_script_row( $script ),
		)
	);
}

function ampcp_register_script_routes() {
	foreach ( array( 'script-feedback' => 'ampcp_api_script_feedback', 'scripts-approve-all' => 'ampcp_api_scripts_approve_all' ) as $path => $callback ) {
		register_rest_route(
			'ampcp/v1',
			'/' . $path,
			array(
				'methods'             => 'POST',
				'callback'            => $callback,
				'permission_callback' => '__return_true', // Autoryzacja = token klienta, sprawdzany w ampcp_api_client().
			)
		);
	}
	register_rest_route(
		'ampcp/v1',
		'/scripts',
		array(
			array(
				'methods'             => 'POST',
				'callback'            => 'ampcp_api_scripts_in',
				'permission_callback' => 'ampcp_api_key_ok',
			),
			array(
				'methods'             => 'GET',
				'callback'            => 'ampcp_api_scripts_out',
				'permission_callback' => 'ampcp_api_key_ok',
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => 'ampcp_api_scripts_delete',
				'permission_callback' => 'ampcp_api_key_ok',
			),
		)
	);
	// To samo co DELETE /scripts, dla serwerów i narzędzi, które nie przepuszczają metody DELETE.
	register_rest_route(
		'ampcp/v1',
		'/scripts/delete',
		array(
			'methods'             => 'POST',
			'callback'            => 'ampcp_api_scripts_delete',
			'permission_callback' => 'ampcp_api_key_ok',
		)
	);
}
add_action( 'rest_api_init', 'ampcp_register_script_routes' );

/* ---------- panel obsługi ---------- */

/**
 * Rozbija wklejony tekst na scenariusze. Scenariusze oddziela linia z samymi myślnikami (---).
 * W każdym: pierwsza linia = tytuł (opcjonalnie z numerem „3. Tytuł”), linia „Hook: …” = hook, reszta = treść.
 */
function ampcp_parse_pasted_scripts( $text ) {
	$text   = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$blocks = preg_split( '/^\s*-{3,}\s*$/m', $text );
	$out    = array();
	foreach ( $blocks as $block ) {
		$lines = explode( "\n", trim( $block ) );
		$title = trim( (string) array_shift( $lines ) );
		if ( '' === $title ) {
			continue;
		}
		$item = array(
			'title' => $title,
			'hook'  => '',
		);
		if ( preg_match( '/^(?:script\s*)?#?(\d{1,4})\s*[.):\-]\s*(.+)$/iu', $title, $m ) ) {
			$item['number'] = (int) $m[1];
			$item['title']  = trim( $m[2] );
		}
		$body = array();
		foreach ( $lines as $line ) {
			if ( '' === $item['hook'] && ! $body && preg_match( '/^\s*hook\s*:\s*(.+)$/iu', $line, $m ) ) {
				$item['hook'] = trim( $m[1] );
				continue;
			}
			$body[] = $line;
		}
		$item['body'] = trim( implode( "\n", $body ) );
		$out[]        = $item;
	}
	return $out;
}

function ampcp_admin_script_counts() {
	global $wpdb;
	$table  = ampcp_table( 'scripts' );
	$counts = array();
	foreach ( (array) $wpdb->get_results( "SELECT client_id, status, COUNT(*) AS n FROM {$table} GROUP BY client_id, status" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts[ $row->client_id ][ $row->status ] = (int) $row->n;
	}
	return $counts;
}

function ampcp_admin_scripts_section( $client ) {
	$scripts = ampcp_scripts( $client->id );
	$post    = admin_url( 'admin-post.php' );
	?>
	<h2 id="ampcp-scripts">Scenariusze</h2>
	<?php if ( ! $scripts ) : ?>
		<p>Brak scenariuszy. Wklej pierwszą paczkę poniżej albo wstaw ją automatem (Ustawienia → Wejście dla automatu).</p>
	<?php endif; ?>
	<?php foreach ( $scripts as $s ) : ?>
		<?php $fbs = ampcp_script_feedback_for( $s->id ); ?>
		<div class="ampcp-box ampcp-script">
			<h3>
				<?php echo esc_html( $s->number . '. ' . $s->title ); ?>
				<span class="ampcp-st ampcp-st-<?php echo esc_attr( $s->status ); ?>"><?php echo esc_html( ampcp_status_label( $s->status ) ); ?></span>
				<span class="ampcp-tag">wersja <?php echo (int) $s->version; ?></span>
				<?php echo '' !== $s->batch ? '<span class="ampcp-tag">paczka: ' . esc_html( $s->batch ) . '</span>' : ''; ?>
			</h3>
			<?php if ( '' !== $s->hook ) : ?>
				<p><strong>Hook:</strong> <?php echo esc_html( $s->hook ); ?></p>
			<?php endif; ?>
			<details><summary>Treść scenariusza</summary><p class="ampcp-quote"><?php echo nl2br( esc_html( $s->body ) ); ?></p></details>
			<?php foreach ( $fbs as $fb ) : ?>
				<div class="ampcp-fb ampcp-fb-<?php echo esc_attr( $fb->decision ); ?>">
					<p><strong><?php echo 'approved' === $fb->decision ? ( $fb->approved_all ? 'Akceptacja („Approve all”)' : 'Akceptacja' ) : 'Uwagi klienta'; ?></strong> · wersja <?php echo (int) $fb->version; ?> · <?php echo esc_html( ampcp_local_time( $fb->created_at ) ); ?></p>
					<?php if ( '' !== $fb->comment ) : ?>
						<p class="ampcp-quote"><?php echo nl2br( esc_html( $fb->comment ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php if ( ! $fbs ) : ?>
				<p class="description">Klient jeszcze się nie wypowiedział.</p>
			<?php endif; ?>
			<details>
				<summary>Zmień scenariusz</summary>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="ampcp-form ampcp-script-form">
					<input type="hidden" name="action" value="ampcp_save_script">
					<input type="hidden" name="script_id" value="<?php echo (int) $s->id; ?>">
					<?php wp_nonce_field( 'ampcp_save_script' ); ?>
					<table class="form-table" role="presentation">
						<tr><th><label for="ampcp-snum-<?php echo (int) $s->id; ?>">Numer</label></th><td><input id="ampcp-snum-<?php echo (int) $s->id; ?>" name="number" type="number" min="1" max="100000" class="small-text" value="<?php echo (int) $s->number; ?>"></td></tr>
						<tr><th><label for="ampcp-stitle-<?php echo (int) $s->id; ?>">Tytuł</label></th><td><input id="ampcp-stitle-<?php echo (int) $s->id; ?>" name="title" type="text" class="large-text" required maxlength="190" value="<?php echo esc_attr( $s->title ); ?>"></td></tr>
						<tr><th><label for="ampcp-shook-<?php echo (int) $s->id; ?>">Hook</label></th><td><textarea id="ampcp-shook-<?php echo (int) $s->id; ?>" name="hook" class="large-text" rows="2" maxlength="1000"><?php echo esc_textarea( $s->hook ); ?></textarea></td></tr>
						<tr><th><label for="ampcp-sbody-<?php echo (int) $s->id; ?>">Treść</label></th><td><textarea id="ampcp-sbody-<?php echo (int) $s->id; ?>" name="body" class="large-text" rows="8" required><?php echo esc_textarea( $s->body ); ?></textarea></td></tr>
						<tr><th>Nowa wersja</th><td><label><input type="checkbox" name="new_version" value="1" <?php checked( 'changes' === $s->status ); ?>> To jest poprawiona wersja: zwiększ numer wersji i poproś klienta o decyzję od nowa</label></td></tr>
					</table>
					<?php submit_button( 'Zapisz scenariusz', 'secondary' ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="ampcp-inline">
					<input type="hidden" name="action" value="ampcp_script_state">
					<input type="hidden" name="script_id" value="<?php echo (int) $s->id; ?>">
					<?php wp_nonce_field( 'ampcp_script_state' ); ?>
					<?php if ( 'review' !== $s->status ) : ?>
						<button type="submit" name="do" value="reopen" class="button" onclick="return confirm('Cofnąć decyzję klienta? Scenariusz znowu będzie czekał na akceptację. Historia opinii zostaje.');">Cofnij decyzję klienta</button>
					<?php endif; ?>
					<button type="submit" name="do" value="delete" class="button button-link-delete" onclick="return confirm('Usunąć ten scenariusz razem z opiniami klienta?');">Usuń scenariusz</button>
				</form>
			</details>
		</div>
	<?php endforeach; ?>

	<div class="ampcp-box">
		<h2>Dodaj scenariusze</h2>
		<form method="post" action="<?php echo esc_url( $post ); ?>" class="ampcp-form">
			<input type="hidden" name="action" value="ampcp_add_scripts">
			<input type="hidden" name="client_id" value="<?php echo (int) $client->id; ?>">
			<?php wp_nonce_field( 'ampcp_add_scripts' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="ampcp-sbatch">Nazwa paczki</label></th><td><input id="ampcp-sbatch" name="batch" type="text" class="regular-text" maxlength="100" placeholder="np. Month 1"><p class="description">Opcjonalnie. Tylko dla obsługi i dla zdarzeń na webhooku; klient jej nie widzi.</p></td></tr>
				<tr><th><label for="ampcp-spaste">Scenariusze</label></th><td>
					<textarea id="ampcp-spaste" name="pasted" class="large-text code" rows="12" required placeholder="1. Tytuł pierwszego scenariusza&#10;Hook: pierwsze zdanie, które zatrzymuje widza&#10;Treść scenariusza, dowolnie długa.&#10;---&#10;2. Tytuł drugiego scenariusza&#10;Hook: …&#10;Treść…"></textarea>
					<p class="description">Jeden albo kilka naraz. Kolejne scenariusze oddziel linią <code>---</code>. W każdym: pierwsza linia to tytuł (numer na początku jest opcjonalny, bez niego numery nadają się same), linia zaczynająca się od <code>Hook:</code> to hook (opcjonalna), reszta to treść. Po angielsku, klient to czyta.</p>
				</td></tr>
			</table>
			<?php submit_button( 'Dodaj scenariusze' ); ?>
		</form>
	</div>
	<?php
}

function ampcp_handle_add_scripts() {
	ampcp_admin_guard( 'ampcp_add_scripts' );
	$client = ampcp_client( (int) ampcp_post( 'client_id' ) );
	if ( ! $client ) {
		ampcp_admin_back( 'err_scripts' );
	}
	$back   = array( 'client' => $client->id );
	$pasted = isset( $_POST['pasted'] ) ? (string) wp_unslash( $_POST['pasted'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$items  = array();
	foreach ( array_slice( ampcp_parse_pasted_scripts( $pasted ), 0, AMPCP_MAX_SCRIPTS + 1 ) as $raw ) {
		$item = ampcp_clean_script( $raw );
		if ( ! is_array( $item ) ) {
			ampcp_admin_back( 'err_scripts', $back );
		}
		$items[] = $item;
	}
	if ( ! $items || count( $items ) > AMPCP_MAX_SCRIPTS ) {
		ampcp_admin_back( 'err_scripts', $back );
	}
	ampcp_save_scripts( $client, $items, substr( ampcp_post( 'batch' ), 0, 100 ) );
	ampcp_admin_back( 'scripts_added', $back );
}
add_action( 'admin_post_ampcp_add_scripts', 'ampcp_handle_add_scripts' );

function ampcp_handle_save_script() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_save_script' );
	$script = ampcp_script( (int) ampcp_post( 'script_id' ) );
	if ( ! $script ) {
		ampcp_admin_back( 'err_scripts' );
	}
	$back = array( 'client' => (int) $script->client_id );
	$item = ampcp_clean_script(
		array(
			'title'  => ampcp_post( 'title' ),
			'hook'   => isset( $_POST['hook'] ) ? wp_unslash( $_POST['hook'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'body'   => isset( $_POST['body'] ) ? wp_unslash( $_POST['body'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'number' => ampcp_post( 'number' ),
		)
	);
	if ( ! is_array( $item ) ) {
		ampcp_admin_back( 'err_scripts', $back );
	}
	$data = array(
		'title'      => $item['title'],
		'hook'       => $item['hook'],
		'body'       => $item['body'],
		'number'     => $item['number'] ? $item['number'] : (int) $script->number,
		'updated_at' => ampcp_now(),
	);
	$msg  = 'script_saved';
	if ( ! empty( $_POST['new_version'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$data['version']    = (int) $script->version + 1;
		$data['status']     = 'review';
		$data['decided_at'] = null;
		$msg                = 'script_version';
	}
	$wpdb->update( ampcp_table( 'scripts' ), $data, array( 'id' => $script->id ) );
	ampcp_admin_back( $msg, $back );
}
add_action( 'admin_post_ampcp_save_script', 'ampcp_handle_save_script' );

function ampcp_handle_script_state() {
	global $wpdb;
	ampcp_admin_guard( 'ampcp_script_state' );
	$script = ampcp_script( (int) ampcp_post( 'script_id' ) );
	if ( ! $script ) {
		ampcp_admin_back( 'err_scripts' );
	}
	$back = array( 'client' => (int) $script->client_id );
	if ( 'delete' === ampcp_post( 'do' ) ) {
		$wpdb->delete( ampcp_table( 'scripts' ), array( 'id' => $script->id ) );
		$wpdb->delete( ampcp_table( 'script_feedback' ), array( 'script_id' => $script->id ) );
		ampcp_admin_back( 'script_deleted', $back );
	}
	$wpdb->update(
		ampcp_table( 'scripts' ),
		array(
			'status'     => 'review',
			'decided_at' => null,
			'version'    => (int) $script->version + 1,
			'updated_at' => ampcp_now(),
		),
		array( 'id' => $script->id )
	);
	ampcp_admin_back( 'script_reopened', $back );
}
add_action( 'admin_post_ampcp_script_state', 'ampcp_handle_script_state' );
