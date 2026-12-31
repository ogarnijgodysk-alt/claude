<?php
/**
 * Wejścia dla automatu (klucz w nagłówku X-AMPCP-Key, ten sam co dla scenariuszy):
 * klienci (załóż albo zwróć istniejącego, lista z licznikami) i filmy z linku YouTube'a (dodaj, statusy).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampcp_param_text( WP_REST_Request $request, $name, $max ) {
	$value = $request->get_param( $name );
	return ampcp_cut( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), $max );
}

function ampcp_param_bool( $value ) {
	if ( is_string( $value ) ) {
		return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'tak' ), true );
	}
	return (bool) $value;
}

function ampcp_api_client_row( $client ) {
	$footage = '' !== $client->folder;
	return array(
		'client'          => array(
			'id'         => (int) $client->id,
			'ref'        => $client->ref,
			'name'       => ampcp_client_name( $client ),
			'first_name' => $client->first_name,
			'last_name'  => $client->last_name,
			'folder'     => $client->folder,
			'active'     => (bool) $client->active,
		),
		'scripts_url'     => ampcp_client_url( $client, 'scripts' ),
		'videos_url'      => ampcp_client_url( $client, 'videos' ),
		'footage_url'     => ampcp_client_url( $client, 'footage' ),
		'footage_enabled' => $footage,
	);
}

function ampcp_clients_by_ref( $ref ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ampcp_table( 'clients' ) . ' WHERE ref = %s ORDER BY id ASC', $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/* ---------- klienci ---------- */

/**
 * Zakłada klienta albo zwraca istniejącego (po client_ref). Ponowne wywołanie niczego nie dubluje i nie zmienia linków.
 */
function ampcp_api_clients_in( WP_REST_Request $request ) {
	global $wpdb;
	$ref = ampcp_param_text( $request, 'client_ref', 100 );
	if ( '' === $ref ) {
		return ampcp_api_error( 'no_ref', 'client_ref is required.', 400 );
	}
	$first      = ampcp_param_text( $request, 'first_name', 100 );
	$has_last   = null !== $request->get_param( 'last_name' );
	$has_folder = null !== $request->get_param( 'folder' );
	$has_active = null !== $request->get_param( 'active' );
	$active     = $has_active ? ( ampcp_param_bool( $request->get_param( 'active' ) ) ? 1 : 0 ) : 1;
	$last       = ampcp_param_text( $request, 'last_name', 100 );
	$folder     = ampcp_clean_folder( ampcp_param_text( $request, 'folder', 190 ) );
	$rows       = ampcp_clients_by_ref( $ref );
	if ( count( $rows ) > 1 ) {
		return ampcp_api_error( 'ambiguous_client', 'More than one client has this client_ref. Fix it in the panel.', 409 );
	}
	if ( $rows ) {
		// Istniejący klient: zmieniamy tylko pola, które przyszły i różnią się. Token (linki) zostaje.
		$client = $rows[0];
		$data   = array();
		if ( '' !== $first && $first !== $client->first_name ) {
			$data['first_name'] = $first;
		}
		if ( $has_last && $last !== $client->last_name ) {
			$data['last_name'] = $last;
		}
		if ( $has_folder && $folder !== $client->folder ) {
			$data['folder'] = $folder;
		}
		// active:false wyłącza linki klienta bez kasowania danych (jak „Wyłącz klienta” w panelu); active:true włącza je z powrotem.
		if ( $has_active && $active !== (int) $client->active ) {
			$data['active'] = $active;
		}
		if ( $data ) {
			$wpdb->update( ampcp_table( 'clients' ), $data, array( 'id' => $client->id ) );
			$client = ampcp_client( $client->id );
		}
		return ampcp_api_ok(
			array(
				'created' => false,
				'updated' => (bool) $data,
			) + ampcp_api_client_row( $client )
		);
	}
	if ( '' === $first ) {
		return ampcp_api_error( 'no_name', 'first_name is required to create a client.', 400 );
	}
	$wpdb->insert(
		ampcp_table( 'clients' ),
		array(
			'created_at' => ampcp_now(),
			'first_name' => $first,
			'last_name'  => $last,
			'ref'        => $ref,
			'folder'     => $folder,
			'token'      => ampcp_new_token(),
			'active'     => $active,
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( ! $id ) {
		return ampcp_api_error( 'save_failed', 'Could not save the client. Please try again.', 500 );
	}
	// Dwa równoczesne wywołania z tym samym client_ref: zostaje klient założony wcześniej.
	$rows = ampcp_clients_by_ref( $ref );
	if ( count( $rows ) > 1 && (int) $rows[0]->id !== $id ) {
		$wpdb->delete( ampcp_table( 'clients' ), array( 'id' => $id ) );
		return ampcp_api_ok(
			array(
				'created' => false,
				'updated' => false,
			) + ampcp_api_client_row( $rows[0] )
		);
	}
	return ampcp_api_ok(
		array(
			'created' => true,
			'updated' => false,
		) + ampcp_api_client_row( ampcp_client( $id ) )
	);
}

function ampcp_status_counts( $table ) {
	global $wpdb;
	$table = ampcp_table( $table );
	$out   = array();
	foreach ( (array) $wpdb->get_results( "SELECT client_id, status, COUNT(*) AS n FROM {$table} GROUP BY client_id, status" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out[ $row->client_id ][ $row->status ] = (int) $row->n;
	}
	return $out;
}

function ampcp_counts_row( $counts ) {
	$row = array(
		'review'   => isset( $counts['review'] ) ? $counts['review'] : 0,
		'approved' => isset( $counts['approved'] ) ? $counts['approved'] : 0,
		'changes'  => isset( $counts['changes'] ) ? $counts['changes'] : 0,
	);
	$row['total'] = array_sum( $row );
	return $row;
}

function ampcp_api_clients_out( WP_REST_Request $request ) {
	$ref     = ampcp_param_text( $request, 'client_ref', 100 );
	$clients = '' !== $ref ? ampcp_clients_by_ref( $ref ) : ampcp_clients();
	$scripts = ampcp_status_counts( 'scripts' );
	$videos  = ampcp_status_counts( 'videos' );
	$out     = array();
	foreach ( $clients as $client ) {
		$row            = ampcp_api_client_row( $client );
		$row['scripts'] = ampcp_counts_row( isset( $scripts[ $client->id ] ) ? $scripts[ $client->id ] : array() );
		$row['videos']  = ampcp_counts_row( isset( $videos[ $client->id ] ) ? $videos[ $client->id ] : array() );
		$out[]          = $row;
	}
	return ampcp_api_ok( array( 'clients' => $out ) );
}

/* ---------- filmy z YouTube'a ---------- */

function ampcp_api_video_row( $video ) {
	$row                = ampcp_video_payload( $video );
	$row['external_id'] = isset( $video->external_id ) ? $video->external_id : '';
	$row['format']      = $video->aspect;
	$row['decided_at']  = $video->decided_at ? ampcp_iso( $video->decided_at ) : null;
	return $row;
}

function ampcp_api_videos_in( WP_REST_Request $request ) {
	global $wpdb;
	$client = ampcp_api_find_client( $request );
	if ( $client instanceof WP_REST_Response ) {
		return $client;
	}
	$title = ampcp_param_text( $request, 'title', 190 );
	if ( '' === $title ) {
		return ampcp_api_error( 'no_title', 'title is required.', 400 );
	}
	$raw = $request->get_param( 'youtube_url' );
	$url = esc_url_raw( trim( is_scalar( $raw ) ? (string) $raw : '' ), array( 'https' ) );
	if ( '' === $url || ! ampcp_is_youtube_url( $url ) || ! ampcp_youtube_parse( $url ) ) {
		return ampcp_api_error( 'bad_youtube', 'youtube_url must be a link to one video: youtube.com/watch?v=…, youtu.be/…, youtube.com/shorts/… or youtube.com/embed/…', 400 );
	}
	$formats = array(
		'vertical'   => 'vertical',
		'pionowy'    => 'vertical',
		'horizontal' => 'horizontal',
		'poziomy'    => 'horizontal',
		''           => '',
		'auto'       => '',
	);
	$format  = strtolower( ampcp_param_text( $request, 'format', 20 ) );
	if ( ! isset( $formats[ $format ] ) ) {
		return ampcp_api_error( 'bad_format', 'format must be "vertical", "horizontal" or empty (automatic).', 400 );
	}
	$external = ampcp_param_text( $request, 'external_id', 100 );
	$table    = ampcp_table( 'videos' );
	$now      = ampcp_now();
	$data     = array(
		'title'         => $title,
		'source_url'    => $url,
		'attachment_id' => 0,
		'is_pilot'      => ampcp_param_bool( $request->get_param( 'pilot' ) ) ? 1 : 0,
		'aspect'        => $formats[ $format ],
	);
	$existing = '' !== $external ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_id = %d AND external_id = %s ORDER BY id ASC LIMIT 1", $client->id, $external ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$result   = 'created';
	if ( $existing ) {
		$same_film = $existing->source_url === $url && ! (int) $existing->attachment_id;
		$same      = $same_film && $existing->title === $title && (int) $existing->is_pilot === $data['is_pilot'] && $existing->aspect === $data['aspect'];
		if ( $same ) {
			$result = 'unchanged';
		} else {
			$result             = 'updated';
			$data['updated_at'] = $now;
			if ( ! $same_film ) {
				// Inny film pod tym samym external_id = poprawiona wersja: klient decyduje od nowa.
				$data['version']    = (int) $existing->version + 1;
				$data['status']     = 'review';
				$data['decided_at'] = null;
			}
			$wpdb->update( $table, $data, array( 'id' => $existing->id ) );
		}
		$video = ampcp_video( $existing->id );
	} else {
		$data += array(
			'client_id'   => (int) $client->id,
			'created_at'  => $now,
			'updated_at'  => $now,
			'external_id' => $external,
			'status'      => 'review',
			'version'     => 1,
		);
		$wpdb->insert( $table, $data );
		$video = ampcp_video( (int) $wpdb->insert_id );
		if ( ! $video ) {
			return ampcp_api_error( 'save_failed', 'Could not save the video. Please try again.', 500 );
		}
	}
	return ampcp_api_ok(
		array(
			'result'     => $result,
			'client'     => array(
				'id'  => (int) $client->id,
				'ref' => $client->ref,
			),
			'videos_url' => ampcp_client_url( $client, 'videos' ),
			'video'      => ampcp_api_video_row( $video ),
		)
	);
}

function ampcp_api_videos_out( WP_REST_Request $request ) {
	$client = ampcp_api_find_client( $request );
	if ( $client instanceof WP_REST_Response ) {
		return $client;
	}
	$rows = array();
	foreach ( ampcp_videos( $client->id ) as $video ) {
		$row = ampcp_api_video_row( $video );
		$fb  = ampcp_last_feedback( $video->id, $video->version );
		// Ostatnia opinia do bieżącej wersji: żeby nadzorca widział treść uwag bez webhooka.
		$row['feedback'] = $fb ? array(
			'decision'    => $fb->decision,
			'comment'     => $fb->comment,
			'timed_notes' => json_decode( (string) $fb->notes, true ) ? json_decode( (string) $fb->notes, true ) : array(),
			'decided_at'  => ampcp_iso( $fb->created_at ),
		) : null;
		$rows[]          = $row;
	}
	return ampcp_api_ok(
		array(
			'client'     => array(
				'id'  => (int) $client->id,
				'ref' => $client->ref,
			),
			'videos_url' => ampcp_client_url( $client, 'videos' ),
			'videos'     => $rows,
		)
	);
}

function ampcp_register_automation_routes() {
	$routes = array(
		'/clients' => array( 'ampcp_api_clients_in', 'ampcp_api_clients_out' ),
		'/videos'  => array( 'ampcp_api_videos_in', 'ampcp_api_videos_out' ),
	);
	foreach ( $routes as $path => $callbacks ) {
		register_rest_route(
			'ampcp/v1',
			$path,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => $callbacks[0],
					'permission_callback' => 'ampcp_api_key_ok',
				),
				array(
					'methods'             => 'GET',
					'callback'            => $callbacks[1],
					'permission_callback' => 'ampcp_api_key_ok',
				),
			)
		);
	}
}
add_action( 'rest_api_init', 'ampcp_register_automation_routes' );
