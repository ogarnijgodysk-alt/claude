<?php
defined( 'ABSPATH' ) || exit;

/**
 * Bot Telegram dla osoby, która dzwoni (Michał): powiadomienia o rozmowach z linkiem Zoom i obsługa kalendarza
 * wiadomościami („jutro”, „wolne czw”, „nowe Jan +1305… jutro 15:00 PL”, „przełóż Jan czw 10 ET”, „odwołaj Jan”).
 *
 * Bezpieczeństwo: Telegram wysyła aktualizacje na adres REST z tajnym nagłówkiem (secret_token), a bot słucha
 * tylko czatów dopisanych w Lejek → Kalendarz. Klucz bota jest szyfrowany w bazie i nigdy nie wraca do przeglądarki.
 */
class Lejek_Telegram {

	const OPTION = 'lejek_telegram';

	/** Kopie wiadomości z wybranych czatów idą do Make (osobny automat ofert na tym samym bocie). */
	const FWD_URL = 'https://hook.eu1.make.com/wajwtb7xr8anjjcy9wv1cfl5tvrttdsx';

	/** Czat Michała – domyślnie jego wiadomości idą też do automatu ofert. */
	const FWD_CHAT = '5272116036';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_lejek_tg_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_lejek_tg_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_lejek_tg_allow', array( __CLASS__, 'handle_allow' ) );
		add_action( 'admin_post_lejek_tg_off', array( __CLASS__, 'handle_off' ) );
		add_action( 'admin_post_lejek_tg_link', array( __CLASS__, 'handle_send_link' ) );
	}

	/* ---------- Ustawienia i wysyłka ---------- */

	public static function cfg() {
		$c = Lejek_DB::opt( self::OPTION, array() );
		$c = wp_parse_args(
			is_array( $c ) ? $c : array(),
			array(
				'token'   => '',
				'secret'  => '',
				'bot'     => '',
				'chats'   => array(),
				'unknown'   => array(),
				'since'     => 0,
				'fwd_url'   => self::FWD_URL,
				'fwd_chats' => array( self::FWD_CHAT ),
			)
		);
		$c['chats']     = array_values( array_filter( array_map( 'strval', (array) $c['chats'] ), array( __CLASS__, 'valid_chat' ) ) );
		$c['fwd_chats'] = array_values( array_filter( array_map( 'strval', (array) $c['fwd_chats'] ), array( __CLASS__, 'valid_chat' ) ) );
		$c['fwd_url']   = self::fwd_url_ok( $c['fwd_url'] ) ? (string) $c['fwd_url'] : '';
		return $c;
	}

	private static function save( array $c ) {
		Lejek_DB::opt_set( self::OPTION, $c );
	}

	/** Kopie wysyłamy tylko na webhook Make (https://hook.<region>.make.com/…). */
	public static function fwd_url_ok( $url ) {
		$url = (string) $url;
		return (bool) preg_match( '#^https://hook\.[a-z0-9]+\.make\.com/[A-Za-z0-9_-]{10,80}$#', $url );
	}

	public static function valid_chat( $id ) {
		return (bool) preg_match( '/^-?\d{4,20}$/', (string) $id );
	}

	private static function token() {
		return Lejek_Crypto::decrypt( self::cfg()['token'] );
	}

	public static function ready() {
		$c = self::cfg();
		return '' !== $c['token'] && (bool) $c['chats'];
	}

	public static function esc( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * @return array|WP_Error Wynik metody API Telegrama.
	 */
	public static function api( $method, array $params, $timeout = 10, $token = null ) {
		$token = null === $token ? self::token() : $token;
		if ( '' === (string) $token ) {
			return new WP_Error( 'tg_off', 'Bot Telegram nie jest podłączony.' );
		}
		$res = wp_remote_post(
			'https://api.telegram.org/bot' . $token . '/' . $method,
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'tg', 'Brak połączenia z Telegramem.' );
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || empty( $data['ok'] ) ) {
			return new WP_Error( 'tg', 'Telegram: ' . ( is_array( $data ) && isset( $data['description'] ) ? mb_substr( (string) $data['description'], 0, 200 ) : 'HTTP ' . wp_remote_retrieve_response_code( $res ) ) );
		}
		return isset( $data['result'] ) ? $data['result'] : array();
	}

	private static function cut( $text ) {
		return mb_strlen( $text ) > 4000 ? mb_substr( $text, 0, 3990 ) . '…' : $text;
	}

	public static function send( $chat, $text, $kb = null ) {
		$p = array(
			'chat_id'                  => $chat,
			'text'                     => self::cut( $text ),
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);
		if ( $kb ) {
			$p['reply_markup'] = array( 'inline_keyboard' => $kb );
		}
		return self::api( 'sendMessage', $p );
	}

	private static function edit( $chat, $mid, $text, $kb = null ) {
		if ( ! $mid ) {
			return self::send( $chat, $text, $kb );
		}
		$p = array(
			'chat_id'                  => $chat,
			'message_id'               => (int) $mid,
			'text'                     => self::cut( $text ),
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
			'reply_markup'             => array( 'inline_keyboard' => $kb ? $kb : array() ),
		);
		$r = self::api( 'editMessageText', $p );
		if ( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'not modified' ) ) {
			return self::send( $chat, $text, $kb );
		}
		return $r;
	}

	public static function notify_all( $text, $kb = null ) {
		if ( ! self::ready() ) {
			return;
		}
		foreach ( self::cfg()['chats'] as $chat ) {
			self::send( $chat, $text, $kb );
		}
	}

	private static function btn( $text, $data ) {
		return array(
			'text'          => $text,
			'callback_data' => $data,
		);
	}

	/* ---------- Powiadomienia ---------- */

	/** Przyciski pod spotkaniem. */
	private static function lead_kb( $lead ) {
		return array(
			array(
				self::btn( '🔁 Przełóż', 'm:' . (int) $lead->id ),
				self::btn( '❌ Odwołaj', 'c:' . (int) $lead->id ),
			),
		);
	}

	private static function zoom_line( $lead ) {
		if ( ! empty( $lead->zoom_url ) ) {
			return '🎥 <a href="' . self::esc( $lead->zoom_url ) . '">Zoom</a> (link tylko dla Ciebie): ' . self::esc( $lead->zoom_url );
		}
		return Lejek_Team::zoom_ready() ? '🎥 Zoom: nie udało się utworzyć linku – napisz „zoom ' . self::esc( $lead->first_name ) . '”, żeby spróbować jeszcze raz.' : '';
	}

	/** Opis spotkania: kto, kiedy, telefon, odpowiedzi, Zoom. */
	public static function card( $lead, $title, $zone = '' ) {
		$ts    = Lejek_Team::start_of( $lead );
		$lines = array( $title );
		$lines[] = '<b>' . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b>' . ( $lead->phone ? ' · ' . self::esc( $lead->phone ) : '' ) . ( $lead->email ? ' · ' . self::esc( $lead->email ) : '' );
		if ( $ts ) {
			$lines[] = '🕐 <b>' . self::esc( Lejek_Team::label( $ts, $zone ) ) . '</b>';
		}
		if ( '' !== Lejek_Leads::tag_label( $lead ) ) {
			$lines[] = self::esc( Lejek_Leads::tag_label( $lead ) );
		}
		if ( Lejek_Team::is_followup( $lead ) ) {
			$lines[] = '🟢 Follow-up po ofercie (dopinanie)';
		}
		if ( ! empty( $lead->note ) ) {
			$lines[] = '📝 ' . self::esc( $lead->note );
		}
		foreach ( array_slice( Lejek_Team::answer_lines( $lead ), 0, 6 ) as $a ) {
			$lines[] = '• ' . self::esc( $a );
		}
		$z = $ts ? self::zoom_line( $lead ) : '';
		if ( $z ) {
			$lines[] = $z;
		}
		return implode( "\n", $lines );
	}

	/** Klient wybrał albo zmienił termin na stronie. */
	public static function notify_booking( $lead, $kind ) {
		if ( ! $lead || ! self::ready() || ! $lead->booking_start ) {
			return;
		}
		$title = 'changed' === $kind ? '🔁 <b>KLIENT ZMIENIŁ TERMIN</b> (z ankiety)' : '📅 <b>NOWA ROZMOWA</b> – klient wybrał termin w ankiecie';
		self::notify_all( self::card( $lead, $title ), self::lead_kb( $lead ) );
	}

	/** Lead od Klary (Tavus): spotkanie w kalendarzu albo prośba o umówienie, gdy terminu nie dało się odczytać. */
	public static function notify_klara( $lead, $when ) {
		if ( ! $lead || ! self::ready() ) {
			return;
		}
		if ( $lead->booking_start ) {
			$title = '🤖 <b>KLARA umówiła rozmowę</b> (Tavus)' . ( '' !== $when ? ' – klient powiedział: „' . self::esc( $when ) . '”' : '' );
			self::notify_all( self::card( $lead, $title ), self::lead_kb( $lead ) );
			return;
		}
		$title = '🤖 <b>KLARA – termin do ustalenia</b>' . ( '' !== $when ? "\nKlient powiedział: „" . self::esc( $when ) . '” – nie rozpoznałem godziny.' : '' )
			. "\nUmów przyciskiem albo napisz np.: <b>umów " . self::esc( $lead->first_name ) . ' jutro 10am ET</b>';
		self::notify_all( self::card( $lead, $title ), array( array( self::btn( '📅 Umów termin', 'm:' . (int) $lead->id ) ) ) );
	}

	/** Zmiana z panelu w przeglądarce: ta sama wiadomość z linkiem Zoom na Telegram. */
	public static function notify_team_change( $lead, $what ) {
		if ( ! $lead || ! self::ready() ) {
			return;
		}
		$titles = array(
			'new'      => Lejek_Team::is_followup( $lead ) ? '🟢 <b>Follow-up po ofercie</b> (kalendarz w przeglądarce)' : '➕ <b>Dodano spotkanie</b> (kalendarz w przeglądarce)',
			'move'     => '🔁 <b>Przełożono spotkanie</b> (kalendarz w przeglądarce)',
			'followup' => '🟢 <b>Follow-up po ofercie</b> (kalendarz w przeglądarce)',
		);
		self::notify_all( self::card( $lead, isset( $titles[ $what ] ) ? $titles[ $what ] : $what ), self::lead_kb( $lead ) );
	}

	/**
	 * Po spotkaniu z kalendarza albo po rozmowie przez Quo: „Jak poszło? Co dalej?” z przyciskami follow-upu.
	 *
	 * @param string $src 'meeting' albo 'call'.
	 */
	public static function ask_next_step( $lead, $src = 'meeting', $minutes = 0 ) {
		if ( ! $lead || ! self::ready() ) {
			return;
		}
		$ts   = Lejek_Team::start_of( $lead );
		$head = 'call' === $src
			? '📋 <b>Po rozmowie telefonicznej</b>' . ( $minutes ? ' (' . (int) $minutes . ' min)' : '' ) . ' z <b>' . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b> – co dalej?'
			: '📋 <b>Po spotkaniu</b> z <b>' . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b>' . ( $ts ? ' (' . self::esc( Lejek_Team::short( $ts ) ) . ')' : '' ) . ' – jak poszło, co dalej?';
		$text = $head . "
" . 'Jeśli klient dostał ofertę i jest zainteresowany, przenieś go do <b>dopinania</b> – w kalendarzu będzie na zielono.'
			. ( Lejek_Team::is_followup( $lead ) ? "
🟢 Już w dopinaniu." : '' );
		self::notify_all(
			$text,
			array(
				array( self::btn( '🟢 Umów follow-up', 'g:' . (int) $lead->id ) ),
				array( self::btn( '🟢 Dopinanie – termin później', 'h:' . (int) $lead->id ) ),
				array( self::btn( '✖️ Nic nie zmieniaj', 'n:' . (int) $lead->id ) ),
			)
		);
	}

	/* ---------- Webhook Telegrama ---------- */

	public static function routes() {
		register_rest_route(
			'lejek/v1',
			'/telegram',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => array( __CLASS__, 'webhook_ok' ),
			)
		);
	}

	public static function webhook_ok( WP_REST_Request $req ) {
		$c   = self::cfg();
		$got = (string) $req->get_header( 'X-Telegram-Bot-Api-Secret-Token' );
		$ok  = '' !== $c['secret'] && '' !== $got && hash_equals( $c['secret'], $got );
		if ( ! $ok && Lejek_Security::over_limit( 'tg_fail', 30, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'lejek_limit', 'Too many requests.', array( 'status' => 429 ) );
		}
		return $ok;
	}

	public static function webhook( WP_REST_Request $req ) {
		$raw = (string) $req->get_body();
		$u   = $req->get_json_params();
		if ( is_array( $u ) && self::fresh( isset( $u['update_id'] ) ? (int) $u['update_id'] : 0 ) ) {
			self::forward( $raw, $u );
			try {
				self::dispatch( $u );
			} catch ( Throwable $e ) {
				Lejek_Agent::log( 'Błąd bota Telegram', mb_substr( $e->getMessage(), 0, 200 ), 'Telegram' );
			}
		}
		$r = new WP_REST_Response( array( 'ok' => true ), 200 );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/**
	 * Kopia wiadomości (bez zmian) do automatu ofert w Make – tylko z czatów z listy.
	 * Nie czekamy na odpowiedź, a żaden błąd nie zmienia działania Lejka.
	 */
	private static function forward( $raw, array $u ) {
		try {
			if ( '' === $raw || empty( $u['message'] ) || ! is_array( $u['message'] ) || ! isset( $u['message']['chat']['id'] ) ) {
				return;
			}
			$c = self::cfg();
			if ( '' === $c['fwd_url'] || ! in_array( (string) $u['message']['chat']['id'], $c['fwd_chats'], true ) ) {
				return;
			}
			wp_remote_post(
				$c['fwd_url'],
				array(
					'body'     => $raw,
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'timeout'  => 2,
					'blocking' => false,
				)
			);
		} catch ( Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Wiadomości o ofertach obsługuje osobny automat (Make) – Lejek ich nie rusza i nie odpisuje.
	 * Odpowiedź na PDF/brief, /oferta, /oferty, /zasady, /usun, „zrób ofertę…”, „nagranie gotowe”, „nie sprzedałem”, „sprzedane”.
	 */
	public static function is_offer( array $m ) {
		if ( ! empty( $m['reply_to_message'] ) && is_array( $m['reply_to_message'] ) ) {
			$r = $m['reply_to_message'];
			if ( ! empty( $r['document'] ) ) {
				return true;
			}
			$rt = ( isset( $r['text'] ) ? (string) $r['text'] : '' ) . ' ' . ( isset( $r['caption'] ) ? (string) $r['caption'] : '' );
			// „dopinania” = pytanie Lejka po spotkaniu (też wspomina ofertę) – to nie jest brief.
			if ( preg_match( '/brief|ofert|offer|\.pdf/iu', $rt ) && false === mb_stripos( $rt, 'dopinania' ) ) {
				return true;
			}
		}
		$t = isset( $m['text'] ) ? (string) $m['text'] : ( isset( $m['caption'] ) ? (string) $m['caption'] : '' );
		$t = mb_strtolower( remove_accents( trim( $t ) ) );
		$t = preg_replace( '/^[^\p{L}\p{N}\/]+/u', '', $t );
		return (bool) preg_match( '/^(\/?(oferta|oferty|zasady|usun)(@\S+)?(\s|$)|zrob\s+ofert|nagranie\s+gotowe|nie\s+sprzedal|sprzedan[eay](\s|$|[^\p{L}]))/u', $t );
	}

	/** Telegram czasem wysyła tę samą aktualizację drugi raz – robimy ją tylko raz. */
	private static function fresh( $id ) {
		if ( ! $id ) {
			return true;
		}
		$seen = get_transient( 'lejek_tg_seen' );
		$seen = is_array( $seen ) ? $seen : array();
		if ( in_array( $id, $seen, true ) ) {
			return false;
		}
		$seen[] = $id;
		set_transient( 'lejek_tg_seen', array_slice( $seen, -60 ), DAY_IN_SECONDS );
		return true;
	}

	private static function allowed( $chat ) {
		return in_array( (string) $chat, self::cfg()['chats'], true );
	}

	private static function dispatch( array $u ) {
		if ( ! empty( $u['callback_query'] ) && is_array( $u['callback_query'] ) ) {
			$cq   = $u['callback_query'];
			$chat = isset( $cq['message']['chat']['id'] ) ? (string) $cq['message']['chat']['id'] : '';
			$mid  = isset( $cq['message']['message_id'] ) ? (int) $cq['message']['message_id'] : 0;
			if ( ! self::allowed( $chat ) ) {
				self::api( 'answerCallbackQuery', array( 'callback_query_id' => (string) $cq['id'], 'text' => 'Brak dostępu.' ) );
				return;
			}
			self::api( 'answerCallbackQuery', array( 'callback_query_id' => (string) $cq['id'] ) );
			self::callback( $chat, $mid, isset( $cq['data'] ) ? (string) $cq['data'] : '' );
			return;
		}
		$m = isset( $u['message'] ) && is_array( $u['message'] ) ? $u['message'] : null;
		if ( ! $m || ! isset( $m['chat']['id'] ) || self::is_offer( $m ) || ! isset( $m['text'] ) ) {
			return;
		}
		$chat = (string) $m['chat']['id'];
		$text = trim( (string) $m['text'] );
		if ( ! self::allowed( $chat ) ) {
			// Czat tylko do automatu ofert (np. Marka) – kalendarz milczy.
			if ( ! in_array( $chat, self::cfg()['fwd_chats'], true ) ) {
				self::stranger( $chat, $m, $text );
			}
			return;
		}
		if ( Lejek_Security::over_limit( 'tg_cmd_' . $chat, 200, HOUR_IN_SECONDS ) ) {
			return;
		}
		self::command( $chat, mb_substr( $text, 0, 500 ) );
	}

	/** Czat bez dostępu: zapamiętujemy (właściciel może go dodać jednym kliknięciem) i podajemy numer czatu. */
	private static function stranger( $chat, array $m, $text ) {
		if ( ! self::valid_chat( $chat ) ) {
			return;
		}
		$c    = self::cfg();
		$name = trim( ( isset( $m['chat']['first_name'] ) ? $m['chat']['first_name'] : '' ) . ' ' . ( isset( $m['chat']['last_name'] ) ? $m['chat']['last_name'] : '' ) . ( isset( $m['chat']['title'] ) ? $m['chat']['title'] : '' ) );
		$list = array_filter(
			(array) $c['unknown'],
			function ( $x ) use ( $chat ) {
				return isset( $x['id'] ) && (string) $x['id'] !== $chat;
			}
		);
		$list[]       = array(
			'id'   => $chat,
			'name' => mb_substr( sanitize_text_field( $name ), 0, 60 ),
			't'    => time(),
		);
		$c['unknown'] = array_slice( array_values( $list ), -5 );
		self::save( $c );
		if ( get_transient( 'lejek_tg_stranger_' . md5( $chat ) ) ) {
			return;
		}
		set_transient( 'lejek_tg_stranger_' . md5( $chat ), 1, 10 * MINUTE_IN_SECONDS );
		self::send( $chat, 'Ten czat nie ma dostępu do kalendarza. Numer czatu: <code>' . self::esc( $chat ) . '</code>' . "\n" . 'Właściciel może go dodać w WordPressie: Lejek → Kalendarz → Bot Telegram.' );
	}

	/* ---------- Komendy ---------- */

	private static function help() {
		return "📅 <b>Kalendarz rozmów – co mogę zrobić</b>\n"
			. "• <b>dziś</b> / <b>jutro</b> / <b>tydzień</b> – spotkania\n"
			. "• <b>wolne</b> jutro – wolne godziny\n"
			. "• <b>nowe</b> Jan Kowalski +13055550100 jutro 15:00 PL, notatka – nowe spotkanie\n"
			. "• <b>umów</b> Clodia jutro 10am ET – termin dla klienta z ankiety\n"
			. "• <b>followup</b> Toni wt 10:00 ET – follow-up po ofercie (zielony w kalendarzu)\n"
			. "• <b>dopinanie</b> Toni – przenieś do dopinania bez terminu; samo <b>dopinanie</b> – lista\n"
			. "• <b>przełóż</b> Jan czw 10:00 ET – zmiana terminu\n"
			. "• <b>odwołaj</b> Jan – odwołanie\n"
			. "• <b>zablokuj</b> jutro 14-16 PL dentysta (albo: zablokuj sob – cały dzień), <b>odblokuj</b>\n"
			. "• <b>zoom</b> Jan – link do Zoom\n"
			. "• <b>link</b> – kalendarz w przeglądarce (jak Kalendarz Google)\n\n"
			. 'Strefa przy godzinie: <b>PL</b>, <b>ET</b>, CT, MT, PT, UK – przeliczę. Bez strefy zapytam. '
			. 'Klient nie dostaje SMS-a, gdy Ty umawiasz lub przekładasz.';
	}

	private static function command( $chat, $text ) {
		if ( ! preg_match( '/^\/?(\S+)\s*(.*)$/us', $text, $mm ) ) {
			return;
		}
		$cmd  = preg_replace( '/@.*$/', '', remove_accents( mb_strtolower( $mm[1] ) ) );
		$args = trim( $mm[2] );
		$st   = get_transient( 'lejek_tg_st_' . $chat );
		// Czekamy na termin (po „🔁 Przełóż” / „🟢 Umów follow-up”): „jutro 15:00 PL” to odpowiedź, nie lista na jutro.
		if ( is_array( $st ) && 'move' === $st['act'] && in_array( $cmd, array( 'dzis', 'dzisiaj', 'today', 'jutro', 'tomorrow', 'pojutrze' ), true ) ) {
			$pt   = Lejek_Team::parse( $text );
			$lead = Lejek_Leads::get( (int) $st['lead'] );
			if ( $pt['time'] && $lead ) {
				self::plan_move( $chat, $lead, $pt, 0, isset( $st['kind'] ) ? (string) $st['kind'] : '' );
				return;
			}
		}
		switch ( $cmd ) {
			case 'start':
			case 'pomoc':
			case 'help':
			case 'menu':
			case '?':
				delete_transient( 'lejek_tg_st_' . $chat );
				self::send( $chat, self::help() );
				return;
			case 'id':
				self::send( $chat, 'Numer tego czatu: <code>' . self::esc( $chat ) . '</code>' );
				return;
			case 'dzis':
			case 'dzisiaj':
			case 'today':
			case 'jutro':
			case 'tomorrow':
			case 'pojutrze':
				self::list_day( $chat, $text );
				return;
			case 'tydzien':
			case 'tydz':
			case 'week':
			case 'spotkania':
			case 'plan':
			case 'lista':
				self::list_week( $chat, $args );
				return;
			case 'wolne':
			case 'wolny':
			case 'free':
				self::free( $chat, $args );
				return;
			case 'nowe':
			case 'nowy':
			case 'nowa':
			case 'dodaj':
			case 'add':
			case 'new':
				self::cmd_new( $chat, $args, false );
				return;
			case 'umow':
			case 'umowic':
				self::cmd_new( $chat, $args, true );
				return;
			case 'followup':
			case 'follow':
			case 'fu':
				self::cmd_new( $chat, $args, true, 'followup' );
				return;
			case 'dopinanie':
			case 'dopnij':
			case 'dopiecie':
				self::cmd_stage( $chat, $args );
				return;
			case 'przeloz':
			case 'przesun':
			case 'zmien':
			case 'move':
				self::cmd_move( $chat, $args );
				return;
			case 'odwolaj':
			case 'anuluj':
			case 'cancel':
				self::cmd_cancel( $chat, $args );
				return;
			case 'zablokuj':
			case 'blokuj':
			case 'zajety':
			case 'zajete':
			case 'block':
				self::cmd_block( $chat, $args, 0 );
				return;
			case 'odblokuj':
			case 'unblock':
				self::cmd_unblock( $chat );
				return;
			case 'zoom':
				self::cmd_zoom( $chat, $args );
				return;
			case 'link':
			case 'kalendarz':
			case 'panel':
				$url = Lejek_Calendar::team_link();
				self::send( $chat, $url ? '📅 Twój kalendarz: ' . self::esc( $url ) . ( Lejek_Team_Panel::has_password() ? "\n" . 'Zaloguj się hasłem (pamięta 60 dni).' : '' ) : 'Kalendarz nie jest jeszcze włączony – właściciel ustawia hasło w Lejek → Kalendarz.' );
				return;
		}
		// Po „🔁 Przełóż” czekamy na nowy termin.
		if ( is_array( $st ) && 'move' === $st['act'] ) {
			$lead = Lejek_Leads::get( (int) $st['lead'] );
			if ( $lead ) {
				self::plan_move( $chat, $lead, Lejek_Team::parse( $text ), 0, isset( $st['kind'] ) ? (string) $st['kind'] : '' );
				return;
			}
		}
		self::send( $chat, 'Nie rozumiem. Napisz np. „jutro”, „wolne czw”, „przełóż Jan czw 10:00 ET”. Wszystkie polecenia: <b>pomoc</b>.' );
	}

	/* ---------- Listy ---------- */

	private static function meeting_line( $l, $zone, $i ) {
		$ts = Lejek_Team::start_of( $l );
		$a  = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $zone ) );
		$o  = 'Europe/Warsaw' === $zone ? Lejek_Team::cal_tz() : 'Europe/Warsaw';
		$b  = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $o ) );
		return $i . '. ' . ( Lejek_Team::is_followup( $l ) ? '🟢 ' : '' ) . '<b>' . $a->format( 'G:i' ) . ' ' . Lejek_Team::zone_code( $zone ) . '</b> (' . $b->format( 'G:i' ) . ' ' . Lejek_Team::zone_code( $o ) . ') – '
			. self::esc( Lejek_Leads::full_name( $l ) ) . ( '' !== Lejek_Leads::tag_label( $l ) ? ' · ' . self::esc( Lejek_Leads::tag_label( $l ) ) : '' ) . ( $l->phone ? ' · ' . self::esc( $l->phone ) : '' )
			. ( ! empty( $l->zoom_url ) ? ' · <a href="' . self::esc( $l->zoom_url ) . '">Zoom</a>' : '' )
			. ( Lejek_Team::is_klara( $l ) ? "\n    <i>🤖 od Klary</i>" : ( Lejek_Team::is_manual( $l ) ? ( ! empty( $l->note ) ? "\n    📝 " . self::esc( $l->note ) : '' ) : "\n    <i>z ankiety</i>" ) );
	}

	private static function list_kb( array $rows ) {
		$kb = array();
		foreach ( array_slice( $rows, 0, 12 ) as $i => $l ) {
			$kb[] = array(
				self::btn( '🔁 ' . ( $i + 1 ) . '. ' . mb_substr( Lejek_Leads::full_name( $l ), 0, 20 ), 'm:' . (int) $l->id ),
				self::btn( '❌ ' . ( $i + 1 ) . '.', 'c:' . (int) $l->id ),
			);
		}
		return $kb;
	}

	private static function day_title( DateTimeImmutable $d, $zone ) {
		$today = ( new DateTimeImmutable( 'now', new DateTimeZone( $zone ) ) )->setTime( 0, 0 );
		$diff  = (int) round( ( $d->getTimestamp() - $today->getTimestamp() ) / DAY_IN_SECONDS );
		$names = array(
			0 => 'Dziś',
			1 => 'Jutro',
			2 => 'Pojutrze',
		);
		return ( isset( $names[ $diff ] ) ? $names[ $diff ] . ' – ' : '' ) . Lejek_Team::DAYS[ (int) $d->format( 'N' ) ] . ' ' . $d->format( 'd.m' );
	}

	private static function list_day( $chat, $text ) {
		$p    = Lejek_Team::parse( $text );
		$zone = $p['zone'] ? Lejek_Team::zone_tz( $p['zone'] ) : Lejek_Team::cal_tz();
		$day  = Lejek_Team::resolve_day( $p, $zone );
		$day  = $day ? $day : ( new DateTimeImmutable( 'now', new DateTimeZone( $zone ) ) )->setTime( 0, 0 );
		$rows = Lejek_Team::meetings( $day->getTimestamp(), $day->modify( '+1 day' )->getTimestamp() );
		$out  = array( '📅 <b>' . self::esc( self::day_title( $day, $zone ) ) . '</b> (' . Lejek_Team::zone_code( $zone ) . ')' );
		if ( ! $rows ) {
			$out[] = 'Brak spotkań.';
		}
		foreach ( $rows as $i => $l ) {
			$out[] = self::meeting_line( $l, $zone, $i + 1 );
		}
		$free = Lejek_Team::free_on( $day );
		if ( $free ) {
			$out[] = '';
			$out[] = '🟢 Wolne: ' . self::esc( self::slots_text( $free, $zone ) );
		}
		self::send( $chat, implode( "\n", $out ), self::list_kb( $rows ) );
	}

	private static function list_week( $chat, $args ) {
		$p     = Lejek_Team::parse( $args );
		$zone  = $p['zone'] ? Lejek_Team::zone_tz( $p['zone'] ) : Lejek_Team::cal_tz();
		$start = ( new DateTimeImmutable( 'now', new DateTimeZone( $zone ) ) )->setTime( 0, 0 );
		$rows  = Lejek_Team::meetings( time() - HOUR_IN_SECONDS, $start->modify( '+7 day' )->getTimestamp() );
		$out   = array( '📅 <b>Najbliższe 7 dni</b> (' . Lejek_Team::zone_code( $zone ) . ')' );
		if ( ! $rows ) {
			$out[] = 'Brak spotkań.';
		}
		$last = '';
		foreach ( $rows as $i => $l ) {
			$d = ( new DateTimeImmutable( '@' . Lejek_Team::start_of( $l ) ) )->setTimezone( new DateTimeZone( $zone ) )->setTime( 0, 0 );
			if ( $d->format( 'Y-m-d' ) !== $last ) {
				$last  = $d->format( 'Y-m-d' );
				$out[] = '';
				$out[] = '<b>' . self::esc( self::day_title( $d, $zone ) ) . '</b>';
			}
			$out[] = self::meeting_line( $l, $zone, $i + 1 );
		}
		self::send( $chat, implode( "\n", $out ), self::list_kb( $rows ) );
	}

	private static function slots_text( array $slots, $zone ) {
		$o = 'Europe/Warsaw' === $zone ? Lejek_Team::cal_tz() : 'Europe/Warsaw';
		$a = array();
		foreach ( $slots as $x ) {
			$a[] = ( new DateTimeImmutable( '@' . $x ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'G:i' ) . ' (' . ( new DateTimeImmutable( '@' . $x ) )->setTimezone( new DateTimeZone( $o ) )->format( 'G:i' ) . ')';
		}
		return implode( ', ', $a ) . ' – ' . Lejek_Team::zone_code( $zone ) . ' (' . Lejek_Team::zone_code( $o ) . ')';
	}

	private static function free( $chat, $args ) {
		$p    = Lejek_Team::parse( $args );
		$zone = $p['zone'] ? Lejek_Team::zone_tz( $p['zone'] ) : Lejek_Team::cal_tz();
		$cal  = Lejek_Team::cal_tz();
		$days = array();
		$d    = Lejek_Team::resolve_day( $p, $cal );
		if ( $d ) {
			$days[] = $d;
		} else {
			$today  = ( new DateTimeImmutable( 'now', new DateTimeZone( $cal ) ) )->setTime( 0, 0 );
			$days[] = $today;
			$days[] = $today->modify( '+1 day' );
		}
		$out = array( '🟢 <b>Wolne godziny</b>' );
		foreach ( $days as $day ) {
			$free  = Lejek_Team::free_on( $day );
			$out[] = '<b>' . self::esc( self::day_title( $day, $cal ) ) . '</b>: ' . ( $free ? self::esc( self::slots_text( $free, $zone ) ) : 'brak wolnych godzin' );
		}
		self::send( $chat, implode( "\n", $out ) );
	}

	/* ---------- Nowe spotkanie i przełożenie ---------- */

	private static function pend_put( array $p ) {
		$id = isset( $p['id'] ) ? $p['id'] : substr( bin2hex( random_bytes( 5 ) ), 0, 8 );
		$p['id'] = $id;
		set_transient( 'lejek_tg_p_' . $id, $p, 12 * HOUR_IN_SECONDS );
		return $id;
	}

	private static function pend_get( $id, $chat ) {
		$p = preg_match( '/^[a-f0-9]{8}$/', (string) $id ) ? get_transient( 'lejek_tg_p_' . $id ) : null;
		return is_array( $p ) && $p['chat'] === (string) $chat ? $p : null;
	}

	private static function zone_kb( $pid ) {
		return array(
			array( self::btn( '🇵🇱 PL', 'z:' . $pid . ':PL' ), self::btn( '🇺🇸 ET (Nowy Jork)', 'z:' . $pid . ':ET' ) ),
			array( self::btn( 'CT', 'z:' . $pid . ':CT' ), self::btn( 'MT', 'z:' . $pid . ':MT' ), self::btn( 'PT', 'z:' . $pid . ':PT' ), self::btn( 'UK', 'z:' . $pid . ':UK' ) ),
			array( self::btn( '✖️ Anuluj', 'x:' . $pid ) ),
		);
	}

	/** Nowe spotkanie: „nowe Jan Kowalski +13055550100 jan@x.com jutro 15:00 PL, notatka”. „umów” najpierw szuka klienta z ankiety. */
	private static function cmd_new( $chat, $args, $existing_first, $kind = '' ) {
		$email = '';
		$phone = '';
		if ( preg_match( '/[^\s,;<>]+@[^\s,;<>]+\.[a-z]{2,}/i', $args, $m ) ) {
			$email = $m[0];
			$args  = str_replace( $m[0], ' ', $args );
		}
		if ( preg_match( '/(?<![\d:.])\+?\d[\d\s().-]{7,}\d(?![\d:])/', $args, $m ) && strlen( preg_replace( '/\D/', '', $m[0] ) ) >= 7 ) {
			$phone = Lejek_Team::phone( $m[0] );
			$args  = str_replace( $m[0], ' ', $args );
		}
		$p     = Lejek_Team::parse( $args );
		$parts = array_map( 'trim', explode( ',', $p['rest'], 2 ) );
		$name  = trim( $parts[0] );
		$note  = isset( $parts[1] ) ? $parts[1] : '';
		if ( '' === $name ) {
			self::send( $chat, 'Podaj imię, np.: <b>nowe Jan Kowalski +13055550100 jutro 15:00 PL</b>' );
			return;
		}
		if ( $existing_first && ! $phone ) {
			$found = Lejek_Team::find( $name );
			if ( $found ) {
				self::plan_move( $chat, $found, $p, 0, $kind );
				return;
			}
		}
		$words = preg_split( '/\s+/u', $name );
		$who   = array(
			'first_name' => array_shift( $words ),
			'last_name'  => implode( ' ', $words ),
			'phone'      => $phone,
			'email'      => $email,
			'note'       => $note,
			'kind'       => $kind,
		);
		self::plan(
			$chat,
			0,
			array(
				'chat' => (string) $chat,
				'act'  => 'new',
				'p'    => $who,
			),
			$p
		);
	}

	/** „dopinanie Toni” – lead do dopinania (follow-up bez terminu); samo „dopinanie” – lista. */
	private static function cmd_stage( $chat, $args ) {
		$args = trim( (string) $args );
		if ( '' === $args ) {
			$rows = Lejek_Team::followup_open();
			if ( ! $rows ) {
				self::send( $chat, '🟢 Nikt nie czeka na follow-up. Przenieś osobę: <b>dopinanie Toni</b> albo przyciskiem po spotkaniu.' );
				return;
			}
			$kb  = array();
			$txt = '🟢 <b>Do dopięcia – bez terminu follow-upu</b>';
			foreach ( $rows as $i => $l ) {
				$txt .= "\n" . ( $i + 1 ) . '. ' . self::esc( Lejek_Leads::full_name( $l ) ) . ( $l->phone ? ' · ' . self::esc( $l->phone ) : '' );
				if ( $i < 10 ) {
					$kb[] = array( self::btn( '🟢 Umów: ' . mb_substr( Lejek_Leads::full_name( $l ), 0, 24 ), 'g:' . (int) $l->id ) );
				}
			}
			self::send( $chat, $txt, $kb );
			return;
		}
		$found = Lejek_Team::find( $args );
		if ( ! $found ) {
			self::send( $chat, 'Nie znalazłem „' . self::esc( $args ) . '” wśród spotkań i leadów z ostatnich 30 dni.' );
			return;
		}
		$lead = is_array( $found ) ? $found[0] : $found;
		if ( is_array( $found ) && count( $found ) > 1 ) {
			$kb = array();
			foreach ( $found as $l ) {
				$kb[] = array( self::btn( '🟢 ' . Lejek_Leads::full_name( $l ), 'h:' . (int) $l->id ) );
			}
			self::send( $chat, 'Którą osobę przenieść do dopinania?', $kb );
			return;
		}
		$r = Lejek_Team::mark_followup( $lead, 'Telegram' );
		if ( is_wp_error( $r ) ) {
			self::send( $chat, self::esc( $r->get_error_message() ) );
			return;
		}
		self::send( $chat, '🟢 <b>' . self::esc( Lejek_Leads::full_name( $r ) ) . '</b> – w dopinaniu.', array( array( self::btn( '🟢 Umów follow-up', 'g:' . (int) $r->id ) ) ) );
	}

	/** Przełożenie: „przełóż Jan czw 10:00 ET”. */
	private static function cmd_move( $chat, $args ) {
		$p = Lejek_Team::parse( $args );
		if ( '' === $p['rest'] ) {
			self::send( $chat, 'Kogo przełożyć? Np. <b>przełóż Jan czw 10:00 ET</b> albo „tydzień” i przycisk 🔁.' );
			return;
		}
		$found = Lejek_Team::find( $p['rest'] );
		if ( ! $found ) {
			self::send( $chat, 'Nie znalazłem „' . self::esc( $p['rest'] ) . '” wśród spotkań i leadów z ostatnich 30 dni. Lista: <b>tydzień</b>.' );
			return;
		}
		self::plan_move( $chat, $found, $p, 0 );
	}

	/** @param object|object[] $found Jeden lead albo lista do wyboru. */
	private static function plan_move( $chat, $found, array $p, $mid, $kind = '' ) {
		$pend = array(
			'chat' => (string) $chat,
			'act'  => 'move',
		);
		if ( 'followup' === $kind ) {
			$pend['kind'] = 'followup';
		}
		if ( is_array( $found ) && count( $found ) > 1 ) {
			$pend['parsed'] = $p;
			$pid            = self::pend_put( $pend );
			$kb             = array();
			foreach ( $found as $l ) {
				$ts   = Lejek_Team::start_of( $l );
				$kb[] = array( self::btn( Lejek_Leads::full_name( $l ) . ( $ts ? ' – ' . Lejek_Team::short( $ts ) : ' (bez terminu)' ), 'p:' . $pid . ':' . (int) $l->id ) );
			}
			$kb[] = array( self::btn( '✖️ Anuluj', 'x:' . $pid ) );
			self::edit( $chat, $mid, 'Którą osobę?', $kb );
			return;
		}
		$lead         = is_array( $found ) ? $found[0] : $found;
		$pend['lead'] = (int) $lead->id;
		self::plan( $chat, $mid, $pend, $p );
	}

	/**
	 * Wspólny krok dla nowego spotkania i przełożenia: brak godziny → pytanie, brak strefy → przyciski stref,
	 * potem sprawdzenie miejsca (propozycje albo potwierdzenie).
	 */
	private static function plan( $chat, $mid, array $pend, array $p ) {
		$lead = 'move' === $pend['act'] ? Lejek_Leads::get( (int) $pend['lead'] ) : null;
		if ( ! $p['time'] ) {
			if ( $lead ) {
				set_transient(
					'lejek_tg_st_' . $chat,
					array(
						'act'  => 'move',
						'lead' => (int) $lead->id,
						'kind' => isset( $pend['kind'] ) ? $pend['kind'] : '',
					),
					30 * MINUTE_IN_SECONDS
				);
				$now          = Lejek_Team::start_of( $lead );
				$pend['ts']   = $now ? $now : time();
				$pend['zone'] = Lejek_Team::cal_tz();
				$pid          = self::pend_put( $pend );
				$kb           = array();
				foreach ( Lejek_Team::suggest( max( time(), $pend['ts'] ), (int) $lead->id, 6 ) as $x ) {
					$kb[] = array( self::btn( Lejek_Team::short( $x ), 's:' . $pid . ':' . $x ) );
				}
				$kb[] = array( self::btn( '✖️ Anuluj', 'x:' . $pid ) );
				self::edit( $chat, $mid, ( ! empty( $pend['kind'] ) ? '🟢 Na kiedy follow-up z <b>' : '🔁 Na kiedy przełożyć rozmowę z <b>' ) . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b>' . ( $now ? ' (teraz: ' . self::esc( Lejek_Team::label( $now ) ) . ')' : '' ) . '?' . "\n" . 'Napisz np. „czw 10:00 ET” albo „jutro 16:00 PL”, albo wybierz wolny termin:', $kb );
			} else {
				self::edit( $chat, $mid, 'Podaj dzień i godzinę ze strefą, np. <b>jutro 15:00 PL</b> albo <b>czw 10am ET</b>.' );
			}
			return;
		}
		if ( ! $p['zone'] ) {
			$pend['parsed'] = $p;
			$pid            = self::pend_put( $pend );
			self::edit( $chat, $mid, '🌍 W jakiej strefie jest <b>' . self::esc( $p['time'] ) . '</b>?', self::zone_kb( $pid ) );
			return;
		}
		$zone = Lejek_Team::zone_tz( $p['zone'] );
		$ts   = Lejek_Team::resolve( $p, $zone );
		if ( ! $ts ) {
			self::edit( $chat, $mid, 'Nie rozumiem daty. Napisz np. <b>jutro 15:00 PL</b>, <b>czw 10am ET</b> albo <b>9.12 14:00 PL</b>.' );
			return;
		}
		$pend['ts']   = $ts;
		$pend['zone'] = $zone;
		unset( $pend['parsed'] );
		self::propose( $chat, $mid, $pend );
	}

	private static function who( array $pend ) {
		if ( 'move' === $pend['act'] ) {
			$l = Lejek_Leads::get( (int) $pend['lead'] );
			return $l ? '<b>' . self::esc( Lejek_Leads::full_name( $l ) ) . '</b>' . ( $l->phone ? ', ' . self::esc( $l->phone ) : '' ) : '';
		}
		$p = $pend['p'];
		return '<b>' . self::esc( trim( $p['first_name'] . ' ' . $p['last_name'] ) ) . '</b>' . ( $p['phone'] ? ', ' . self::esc( $p['phone'] ) : '' ) . ( $p['email'] ? ', ' . self::esc( $p['email'] ) : '' ) . ( $p['note'] ? "\n📝 " . self::esc( $p['note'] ) : '' );
	}

	/** Sprawdza termin: wolny → „Zapisać?”, zajęty → propozycje, „Mimo to” i „Anuluj”. */
	private static function propose( $chat, $mid, array $pend ) {
		$lead    = 'move' === $pend['act'] ? Lejek_Leads::get( (int) $pend['lead'] ) : null;
		$exclude = $lead ? (int) $lead->id : 0;
		$fu      = ! empty( $pend['kind'] ) || ( ! empty( $pend['p']['kind'] ) && 'followup' === $pend['p']['kind'] );
		$head    = ( $fu ? '🟢 <b>Follow-up po ofercie</b>: ' : ( $lead ? ( $lead->booking_start ? '🔁 <b>Przełożenie</b>: ' : '📅 <b>Umówienie</b>: ' ) : '➕ <b>Nowe spotkanie</b>: ' ) ) . self::who( $pend );
		$check   = Lejek_Team::check( (int) $pend['ts'], $exclude );
		$label   = Lejek_Team::label( (int) $pend['ts'], $pend['zone'] );
		$pid     = self::pend_put( $pend );
		if ( is_wp_error( $check ) ) {
			if ( in_array( $check->get_error_code(), array( 'past', 'far' ), true ) ) {
				self::edit( $chat, $mid, $head . "\n❌ " . self::esc( $label ) . ' – ' . self::esc( $check->get_error_message() ) );
				return;
			}
			$kb = array();
			foreach ( Lejek_Team::suggest( (int) $pend['ts'], $exclude, 6 ) as $x ) {
				$kb[] = array( self::btn( Lejek_Team::short( $x, $pend['zone'] ), 's:' . $pid . ':' . $x ) );
			}
			$kb[] = array( self::btn( '➕ Zapisz mimo to', 'f:' . $pid ), self::btn( '✖️ Anuluj', 'x:' . $pid ) );
			self::edit( $chat, $mid, $head . "\n❌ <b>" . self::esc( $label ) . '</b> – ' . self::esc( $check->get_error_message() ) . "\n\n" . ( count( $kb ) > 1 ? 'Najbliższe wolne terminy (kliknij, żeby zapisać):' : 'Brak wolnych terminów w najbliższych 2 tygodniach.' ), $kb );
			return;
		}
		$s    = Lejek_Calendar::settings();
		$warn = Lejek_Team::in_hours( (int) $pend['ts'] ) ? '' : "\n⚠️ Poza godzinami z kalendarza (" . $s['first'] . '–' . $s['last'] . ' ' . Lejek_Team::zone_code( Lejek_Team::cal_tz() ) . ').';
		self::edit(
			$chat,
			$mid,
			$head . "\n🕐 <b>" . self::esc( $label ) . '</b>' . $warn . "\n\nZapisać?",
			array( array( self::btn( '✅ Zapisz', 'a:' . $pid ), self::btn( '✖️ Anuluj', 'x:' . $pid ) ) )
		);
	}

	/** Zapis po „Zapisz”, „Mimo to” albo kliknięciu propozycji. */
	private static function apply( $chat, $mid, array $pend, $ts, $force ) {
		if ( $ts ) {
			$pend['ts'] = (int) $ts;
		}
		$lead = null;
		if ( 'move' === $pend['act'] && ! empty( $pend['kind'] ) ) {
			$r = Lejek_Team::followup( Lejek_Leads::get( (int) $pend['lead'] ), (int) $pend['ts'], $force, 'Telegram' );
		} elseif ( 'move' === $pend['act'] ) {
			$r = Lejek_Team::move( Lejek_Leads::get( (int) $pend['lead'] ), (int) $pend['ts'], $force, 'Telegram' );
		} else {
			$r = Lejek_Team::create( $pend['p'], (int) $pend['ts'], $force, 'Telegram' );
		}
		if ( is_wp_error( $r ) ) {
			if ( ! $force && in_array( $r->get_error_code(), array( 'full', 'blocked' ), true ) ) {
				self::propose( $chat, $mid, $pend );
				return;
			}
			self::edit( $chat, $mid, '❌ ' . self::esc( $r->get_error_message() ) );
			return;
		}
		delete_transient( 'lejek_tg_p_' . $pend['id'] );
		delete_transient( 'lejek_tg_st_' . $chat );
		$lead = $r;
		self::edit( $chat, $mid, self::card( $lead, '✅ <b>Zapisane</b>' . ( $force ? ' (ponad limit miejsc)' : '' ) . ' – klient nie dostał SMS-a', $pend['zone'] ), self::lead_kb( $lead ) );
	}

	/* ---------- Odwołanie, Zoom, blokady ---------- */

	private static function cmd_cancel( $chat, $args ) {
		$found = array_values(
			array_filter(
				Lejek_Team::find( $args ),
				function ( $l ) {
					return ! empty( $l->booking_start );
				}
			)
		);
		if ( ! $found ) {
			self::send( $chat, 'Nie znalazłem spotkania „' . self::esc( $args ) . '”. Lista: <b>tydzień</b>.' );
			return;
		}
		if ( count( $found ) > 1 ) {
			$kb = array();
			foreach ( $found as $l ) {
				$kb[] = array( self::btn( '❌ ' . Lejek_Leads::full_name( $l ) . ' – ' . Lejek_Team::short( Lejek_Team::start_of( $l ) ), 'c:' . (int) $l->id ) );
			}
			self::send( $chat, 'Które spotkanie odwołać?', $kb );
			return;
		}
		self::ask_cancel( $chat, 0, $found[0] );
	}

	private static function ask_cancel( $chat, $mid, $lead ) {
		if ( ! $lead || ! $lead->booking_start ) {
			self::edit( $chat, $mid, 'To spotkanie jest już odwołane.' );
			return;
		}
		self::edit(
			$chat,
			$mid,
			'Odwołać rozmowę z <b>' . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b> – ' . self::esc( Lejek_Team::label( Lejek_Team::start_of( $lead ) ) ) . '?' . "\n" . 'Klient nie dostanie wiadomości – napisz do niego sam, jeśli trzeba.',
			array( array( self::btn( '❌ Tak, odwołaj', 'cy:' . (int) $lead->id ), self::btn( 'Nie', 'n:0' ) ) )
		);
	}

	private static function cmd_zoom( $chat, $args ) {
		$found = array_values(
			array_filter(
				Lejek_Team::find( $args ),
				function ( $l ) {
					return ! empty( $l->booking_start );
				}
			)
		);
		if ( ! $found ) {
			self::send( $chat, 'Nie znalazłem spotkania „' . self::esc( $args ) . '”.' );
			return;
		}
		self::zoom_for( $chat, 0, $found[0] );
	}

	private static function zoom_for( $chat, $mid, $lead ) {
		if ( ! Lejek_Team::zoom_ready() ) {
			self::edit( $chat, $mid, 'Zoom nie jest jeszcze podłączony.' );
			return;
		}
		$r = Lejek_Team::zoom_sync( $lead->id );
		if ( is_wp_error( $r ) ) {
			self::edit( $chat, $mid, '⚠️ ' . self::esc( $r->get_error_message() ) );
			return;
		}
		self::edit( $chat, $mid, '🎥 Zoom – <b>' . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b>, ' . self::esc( Lejek_Team::label( Lejek_Team::start_of( $lead ) ) ) . ":\n" . self::esc( $r ) );
	}

	/** „zablokuj jutro 14-16 PL dentysta”, „zablokuj sob” (cały dzień). */
	private static function cmd_block( $chat, $args, $mid, $p = null ) {
		$p = $p ? $p : Lejek_Team::parse( $args );
		if ( ! $p['day'] && ! $p['time'] ) {
			self::edit( $chat, $mid, 'Kiedy? Np. <b>zablokuj jutro 14-16 PL</b> albo <b>zablokuj sob</b> (cały dzień).' );
			return;
		}
		if ( $p['time'] && ! $p['zone'] ) {
			$pid = self::pend_put(
				array(
					'chat'   => (string) $chat,
					'act'    => 'block',
					'parsed' => $p,
				)
			);
			self::edit( $chat, $mid, '🌍 W jakiej strefie są te godziny?', self::zone_kb( $pid ) );
			return;
		}
		$zone = $p['zone'] ? Lejek_Team::zone_tz( $p['zone'] ) : Lejek_Team::cal_tz();
		if ( ! $p['time'] ) {
			$day  = Lejek_Team::resolve_day( $p, $zone );
			$from = $day ? $day->getTimestamp() : 0;
			$to   = $day ? $day->modify( '+1 day' )->getTimestamp() : 0;
			$note = '' !== $p['rest'] ? $p['rest'] : 'cały dzień';
		} else {
			$from = Lejek_Team::resolve( $p, $zone );
			$p2   = $p;
			if ( ! $p2['day'] && $from ) {
				$p2['day'] = array( 'date', (int) wp_date( 'j', $from, new DateTimeZone( $zone ) ), (int) wp_date( 'n', $from, new DateTimeZone( $zone ) ), (int) wp_date( 'Y', $from, new DateTimeZone( $zone ) ) );
			}
			$to   = $p['time2'] ? Lejek_Team::resolve( $p2, $zone, null, 'time2' ) : ( $from ? $from + Lejek_Team::duration() : 0 );
			$note = '' !== $p['rest'] ? $p['rest'] : 'Telegram';
		}
		if ( ! $from || ! $to || $to <= $from || $to - $from > 14 * DAY_IN_SECONDS ) {
			self::edit( $chat, $mid, 'Nie rozumiem godzin. Np. <b>zablokuj jutro 14-16 PL</b>.' );
			return;
		}
		$blk   = Lejek_Calendar::blocks();
		$blk[] = array(
			'id'   => substr( md5( wp_rand() . $from ), 0, 10 ),
			'from' => $from,
			'to'   => $to,
			'note' => mb_substr( sanitize_text_field( $note ), 0, 80 ),
		);
		Lejek_Calendar::save_blocks( $blk );
		Lejek_Agent::log( 'Dodano zajęty czas', Lejek_Team::label( $from, $zone ) . ' – ' . $note, 'Telegram' );
		$clash = Lejek_Team::meetings( $from - Lejek_Team::duration() + 1, $to );
		$msg   = '🚫 Zablokowano: <b>' . self::esc( Lejek_Team::label( $from, $zone ) ) . '</b> – ' . self::esc( ( new DateTimeImmutable( '@' . $to ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'G:i' ) . ' ' . Lejek_Team::zone_code( $zone ) ) . ' (' . self::esc( $note ) . '). Klienci nie wybiorą tych godzin.';
		if ( $clash ) {
			$msg .= "\n⚠️ W tym czasie masz już spotkania:";
			foreach ( $clash as $l ) {
				$msg .= "\n• " . self::esc( Lejek_Leads::full_name( $l ) . ' – ' . Lejek_Team::label( Lejek_Team::start_of( $l ), $zone ) );
			}
		}
		self::edit( $chat, $mid, $msg, $clash ? self::list_kb( $clash ) : null );
	}

	private static function cmd_unblock( $chat ) {
		$kb = array();
		foreach ( Lejek_Calendar::blocks() as $b ) {
			if ( (int) $b['to'] > time() && '' !== (string) $b['note'] ) {
				$kb[] = array( self::btn( '🗑 ' . Lejek_Team::short( (int) $b['from'] ) . ' – ' . mb_substr( $b['note'], 0, 20 ), 'u:' . $b['id'] ) );
			}
		}
		self::send( $chat, $kb ? 'Który zajęty czas usunąć?' : 'Nie ma zablokowanego czasu (pojedyncze godziny odblokujesz w kalendarzu w przeglądarce).', $kb ? array_slice( $kb, 0, 15 ) : null );
	}

	/* ---------- Przyciski ---------- */

	private static function callback( $chat, $mid, $data ) {
		$part = explode( ':', $data );
		$op   = $part[0];
		$arg  = isset( $part[1] ) ? $part[1] : '';
		$arg2 = isset( $part[2] ) ? $part[2] : '';
		switch ( $op ) {
			case 'a':
			case 'f':
			case 's':
				$pend = self::pend_get( $arg, $chat );
				if ( ! $pend ) {
					self::edit( $chat, $mid, 'Ta propozycja wygasła – napisz jeszcze raz.' );
					return;
				}
				$ts = 's' === $op ? absint( $arg2 ) : 0;
				self::apply( $chat, $mid, $pend, $ts, 'f' === $op );
				return;
			case 'x':
				if ( preg_match( '/^[a-f0-9]{8}$/', $arg ) ) {
					delete_transient( 'lejek_tg_p_' . $arg );
				}
				delete_transient( 'lejek_tg_st_' . $chat );
				self::edit( $chat, $mid, '✖️ Anulowano – nic nie zmieniłem.' );
				return;
			case 'n':
				self::edit( $chat, $mid, 'OK, bez zmian.' );
				return;
			case 'g':
				$lead = Lejek_Leads::get( absint( $arg ) );
				if ( $lead ) {
					self::plan_move( $chat, $lead, Lejek_Team::parse( '' ), $mid, 'followup' );
				}
				return;
			case 'h':
				$r = Lejek_Team::mark_followup( Lejek_Leads::get( absint( $arg ) ), 'Telegram' );
				if ( is_wp_error( $r ) ) {
					self::edit( $chat, $mid, self::esc( $r->get_error_message() ) );
					return;
				}
				self::edit( $chat, $mid, '🟢 <b>' . self::esc( Lejek_Leads::full_name( $r ) ) . '</b> – w dopinaniu (lista „Do dopięcia” w kalendarzu). Termin umówisz przyciskiem albo napisz np. <b>followup ' . self::esc( $r->first_name ) . ' wt 10:00 ET</b>.', array( array( self::btn( '🟢 Umów follow-up', 'g:' . (int) $r->id ) ) ) );
				return;
			case 'z':
				$pend = self::pend_get( $arg, $chat );
				$code = strtoupper( $arg2 );
				if ( ! $pend || ! Lejek_Team::zone_tz( $code ) || empty( $pend['parsed'] ) ) {
					self::edit( $chat, $mid, 'Ta propozycja wygasła – napisz jeszcze raz.' );
					return;
				}
				$p         = $pend['parsed'];
				$p['zone'] = $code;
				if ( 'block' === $pend['act'] ) {
					delete_transient( 'lejek_tg_p_' . $arg );
					self::cmd_block( $chat, '', $mid, $p );
					return;
				}
				unset( $pend['parsed'] );
				self::plan( $chat, $mid, $pend, $p );
				return;
			case 'p':
				$pend = self::pend_get( $arg, $chat );
				$lead = Lejek_Leads::get( absint( $arg2 ) );
				if ( ! $pend || ! $lead ) {
					self::edit( $chat, $mid, 'Ta propozycja wygasła – napisz jeszcze raz.' );
					return;
				}
				$p = isset( $pend['parsed'] ) ? $pend['parsed'] : Lejek_Team::parse( '' );
				unset( $pend['parsed'] );
				$pend['lead'] = (int) $lead->id;
				self::plan( $chat, $mid, $pend, $p );
				return;
			case 'm':
				$lead = Lejek_Leads::get( absint( $arg ) );
				if ( $lead ) {
					self::plan_move( $chat, $lead, Lejek_Team::parse( '' ), 0 );
				}
				return;
			case 'c':
				self::ask_cancel( $chat, 0, Lejek_Leads::get( absint( $arg ) ) );
				return;
			case 'cy':
				$lead = Lejek_Leads::get( absint( $arg ) );
				$r    = Lejek_Team::cancel( $lead, 'Telegram' );
				self::edit( $chat, $mid, is_wp_error( $r ) ? self::esc( $r->get_error_message() ) : '❌ Odwołano rozmowę z <b>' . self::esc( Lejek_Leads::full_name( $lead ) ) . '</b>. Link Zoom usunięty, klient nie dostał wiadomości.' );
				return;
			case 'u':
				$id  = sanitize_key( $arg );
				$blk = Lejek_Calendar::blocks();
				$new = array_values(
					array_filter(
						$blk,
						function ( $b ) use ( $id ) {
							return $b['id'] !== $id;
						}
					)
				);
				Lejek_Calendar::save_blocks( $new );
				self::edit( $chat, $mid, count( $new ) < count( $blk ) ? '✅ Usunięto zajęty czas.' : 'Tego zajętego czasu już nie ma.' );
				return;
		}
	}

	/* ---------- Panel WordPress: Lejek → Kalendarz → Bot Telegram ---------- */

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=lejek-calendar#lejek-telegram' ) );
		exit;
	}

	public static function webhook_url() {
		return rest_url( 'lejek/v1/telegram' );
	}

	/** Zapis klucza bota i czatów, potem podłączenie webhooka (z tajnym nagłówkiem). */
	public static function handle_save() {
		self::guard( 'lejek_tg_save' );
		$c     = self::cfg();
		$token = isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
		$chats = isset( $_POST['chats'] ) ? sanitize_text_field( wp_unslash( $_POST['chats'] ) ) : '';
		$list  = array_values( array_unique( array_filter( preg_split( '/[\s,;]+/', $chats, -1, PREG_SPLIT_NO_EMPTY ), array( __CLASS__, 'valid_chat' ) ) ) );
		// Można wkleić cały adres z Make (https://api.telegram.org/bot<klucz>/sendMessage) – wycinamy sam klucz.
		if ( preg_match( '#bot(\d{5,15}:[A-Za-z0-9_-]{30,60})#', $token, $m ) ) {
			$token = $m[1];
		}
		if ( '' !== $token ) {
			if ( ! preg_match( '/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/', $token ) ) {
				Lejek_Admin::flash( 'To nie wygląda na klucz bota (z BotFather, np. 123456789:AA…).', 'error' );
				self::back();
			}
			$me = self::api( 'getMe', array(), 10, $token );
			if ( is_wp_error( $me ) ) {
				Lejek_Admin::flash( 'Telegram nie przyjął klucza: ' . $me->get_error_message(), 'error' );
				self::back();
			}
			$c['token'] = Lejek_Crypto::encrypt( $token );
			$c['bot']   = isset( $me['username'] ) ? sanitize_text_field( $me['username'] ) : '';
		}
		$c['chats'] = array_slice( $list, 0, 10 );
		if ( isset( $_POST['fwd_chats'] ) ) {
			$fwd            = sanitize_text_field( wp_unslash( $_POST['fwd_chats'] ) );
			$c['fwd_chats'] = array_slice( array_values( array_unique( array_filter( preg_split( '/[\s,;]+/', $fwd, -1, PREG_SPLIT_NO_EMPTY ), array( __CLASS__, 'valid_chat' ) ) ) ), 0, 10 );
		}
		if ( '' === $c['token'] ) {
			self::save( $c );
			Lejek_Admin::flash( 'Zapisano czaty. Wklej klucz bota, żeby go podłączyć.', 'error' );
			self::back();
		}
		if ( '' === $c['secret'] ) {
			$c['secret'] = bin2hex( random_bytes( 24 ) );
		}
		self::save( $c );
		$info = self::api( 'getWebhookInfo', array() );
		$prev = ! is_wp_error( $info ) && ! empty( $info['url'] ) ? (string) $info['url'] : '';
		$r    = self::api(
			'setWebhook',
			array(
				'url'                  => self::webhook_url(),
				'secret_token'         => $c['secret'],
				'allowed_updates'      => array( 'message', 'callback_query' ),
				'drop_pending_updates' => true,
				'max_connections'      => 5,
			)
		);
		if ( is_wp_error( $r ) ) {
			Lejek_Admin::flash( 'Nie udało się podłączyć bota: ' . $r->get_error_message(), 'error' );
			self::back();
		}
		$c['since'] = time();
		self::save( $c );
		Lejek_Agent::log( 'Podłączono bota Telegram', '@' . $c['bot'] . ', czaty: ' . count( $c['chats'] ), wp_get_current_user()->user_login );
		$note = '';
		if ( $prev && $prev !== self::webhook_url() ) {
			$note = ' Uwaga: bot miał wcześniej inny adres odbioru wiadomości (' . wp_parse_url( $prev, PHP_URL_HOST ) . ') – teraz wiadomości do bota odbiera Lejek.';
		}
		Lejek_Admin::flash( 'Bot @' . $c['bot'] . ' podłączony.' . $note . ( $c['chats'] ? '' : ' Dodaj czat Michała: niech napisze do bota „/start”, a potem kliknij „Dodaj” przy jego czacie.' ) );
		self::back();
	}

	public static function handle_allow() {
		self::guard( 'lejek_tg_allow' );
		$id = isset( $_POST['chat'] ) ? sanitize_text_field( wp_unslash( $_POST['chat'] ) ) : '';
		$c  = self::cfg();
		if ( self::valid_chat( $id ) && ! in_array( $id, $c['chats'], true ) ) {
			$c['chats'][] = $id;
			$c['unknown'] = array_values(
				array_filter(
					(array) $c['unknown'],
					function ( $x ) use ( $id ) {
						return (string) $x['id'] !== $id;
					}
				)
			);
			self::save( $c );
			Lejek_Agent::log( 'Dodano czat Telegram', $id, wp_get_current_user()->user_login );
			self::send( $id, "✅ Masz dostęp do kalendarza rozmów.\n\n" . self::help() );
			Lejek_Admin::flash( 'Dodano czat ' . $id . '.' );
		}
		self::back();
	}

	public static function handle_test() {
		self::guard( 'lejek_tg_test' );
		$ok = 0;
		foreach ( self::cfg()['chats'] as $chat ) {
			$r  = self::send( $chat, "✅ Lejek połączony z Telegramem.\n\n" . self::help() );
			$ok += is_wp_error( $r ) ? 0 : 1;
		}
		Lejek_Admin::flash( $ok ? 'Wysłano wiadomość testową (' . $ok . ').' : 'Nie udało się wysłać wiadomości – sprawdź klucz bota i czaty.', $ok ? 'success' : 'error' );
		self::back();
	}

	public static function handle_off() {
		self::guard( 'lejek_tg_off' );
		self::api( 'deleteWebhook', array() );
		$c          = self::cfg();
		$c['token'] = '';
		$c['since'] = 0;
		self::save( $c );
		Lejek_Agent::log( 'Odłączono bota Telegram', '', wp_get_current_user()->user_login );
		Lejek_Admin::flash( 'Bot odłączony – klucz usunięty z Lejka.' );
		self::back();
	}

	public static function handle_send_link() {
		self::guard( 'lejek_tg_link' );
		$url = Lejek_Calendar::team_link();
		if ( ! $url ) {
			Lejek_Admin::flash( 'Najpierw ustaw hasło do kalendarza.', 'error' );
			self::back();
		}
		self::notify_all( '📅 Twój kalendarz rozmów: ' . self::esc( $url ) . ( Lejek_Team_Panel::has_password() ? "\n" . 'Zaloguj się hasłem, które dostaniesz ode mnie (pamięta 60 dni).' : '' ) );
		Lejek_Admin::flash( 'Wysłano link na Telegram.' );
		self::back();
	}

	/** Stan dla panelu i Claude (bez kluczy). */
	public static function status( $live = false ) {
		$c   = self::cfg();
		$out = array(
			'connected' => '' !== $c['token'] && $c['since'] > 0,
			'bot'       => $c['bot'],
			'chats'     => count( $c['chats'] ),
			'waiting'   => count( (array) $c['unknown'] ),
			'forward'   => array(
				'host'  => '' !== $c['fwd_url'] ? (string) wp_parse_url( $c['fwd_url'], PHP_URL_HOST ) : '',
				'chats' => count( $c['fwd_chats'] ),
			),
		);
		if ( $live && '' !== $c['token'] ) {
			$info = get_transient( 'lejek_tg_info' );
			if ( false === $info ) {
				$r    = self::api( 'getWebhookInfo', array(), 8 );
				$info = is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : array(
					'ours'       => isset( $r['url'] ) && self::webhook_url() === $r['url'],
					'pending'    => isset( $r['pending_update_count'] ) ? (int) $r['pending_update_count'] : 0,
					'last_error' => isset( $r['last_error_message'] ) ? mb_substr( (string) $r['last_error_message'], 0, 160 ) : '',
					'error_at'   => isset( $r['last_error_date'] ) ? (int) $r['last_error_date'] : 0,
				);
				set_transient( 'lejek_tg_info', $info, MINUTE_IN_SECONDS );
			}
			$out['webhook'] = $info;
		}
		return $out;
	}

	public static function render_admin() {
		$c    = self::cfg();
		$st   = self::status( true );
		$post = esc_url( admin_url( 'admin-post.php' ) );
		$link = Lejek_Calendar::team_link();
		?>
		<div class="lejek-card" id="lejek-telegram">
			<h2>Bot Telegram (Michał)</h2>
			<p>Michał dostaje na Telegram każdą nową rozmowę z linkiem Zoom (tylko on go widzi) i może z czatu dodawać, przekładać i odwoływać spotkania. Klient nie dostaje SMS-a, gdy Michał sam umawia albo przekłada.</p>
			<?php if ( $st['connected'] ) : ?>
				<p><span class="lejek-ok">✓ Bot @<?php echo esc_html( $c['bot'] ); ?> podłączony</span>, czaty z dostępem: <?php echo (int) $st['chats']; ?>
				<?php if ( isset( $st['webhook']['ours'] ) && ! $st['webhook']['ours'] ) : ?><br><strong style="color:#b42318">Bot odbiera wiadomości gdzie indziej – kliknij „Zapisz i podłącz”.</strong><?php endif; ?>
				<?php if ( ! empty( $st['webhook']['last_error'] ) && $st['webhook']['error_at'] > time() - DAY_IN_SECONDS ) : ?><br><span class="lejek-muted">Ostatni błąd Telegrama: <?php echo esc_html( $st['webhook']['last_error'] ); ?></span><?php endif; ?>
				</p>
			<?php else : ?>
				<p class="lejek-muted">Bot nie jest podłączony.</p>
			<?php endif; ?>
			<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>">
				<input type="hidden" name="action" value="lejek_tg_save">
				<?php wp_nonce_field( 'lejek_tg_save' ); ?>
				<p><label>Klucz bota – możesz wkleić całe pole <code>tg_url</code> ze scenariusza Make (Lejek sam wytnie klucz) albo klucz z BotFather<br><input type="password" name="token" class="regular-text code" autocomplete="off" placeholder="<?php echo '' !== $c['token'] ? 'zapisany – zostaw puste, żeby nie zmieniać' : 'https://api.telegram.org/bot…/sendMessage albo 123456789:AA…'; ?>"></label></p>
				<p><label>Czaty z dostępem (numery, po przecinku)<br><input type="text" name="chats" class="regular-text code" value="<?php echo esc_attr( implode( ', ', $c['chats'] ) ); ?>"></label><br>
					<span class="description">Numer czatu: niech Michał napisze do bota „/start” – pojawi się niżej z przyciskiem „Dodaj”.</span></p>
				<p><label>Czaty, z których kopie wiadomości idą do automatu ofert w Make (numery, po przecinku)<br><input type="text" name="fwd_chats" class="regular-text code" value="<?php echo esc_attr( implode( ', ', $c['fwd_chats'] ) ); ?>"></label><br>
					<span class="description">Wiadomości o ofertach (/oferta, /oferty, /zasady, /usun, „zrób ofertę…”, „nagranie gotowe”, „nie sprzedałem”, „sprzedane”, odpowiedź na PDF/brief) obsługuje Make – kalendarz ich nie rusza. Czat spoza listy „z dostępem” dostaje tylko kopię do Make, kalendarz mu nie odpisuje.</span></p>
				<?php submit_button( 'Zapisz i podłącz bota', 'primary', 'submit', false ); ?>
			</form>
			<?php foreach ( (array) $c['unknown'] as $u ) : ?>
				<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>" style="margin-top:8px">
					<input type="hidden" name="action" value="lejek_tg_allow">
					<input type="hidden" name="chat" value="<?php echo esc_attr( $u['id'] ); ?>">
					<?php wp_nonce_field( 'lejek_tg_allow' ); ?>
					Napisał do bota: <strong><?php echo esc_html( $u['name'] ? $u['name'] : '?' ); ?></strong> (czat <?php echo esc_html( $u['id'] ); ?>, <?php echo esc_html( wp_date( 'd.m H:i', (int) $u['t'] ) ); ?>)
					<button type="submit" class="button">Dodaj</button>
				</form>
			<?php endforeach; ?>
			<?php if ( $st['connected'] ) : ?>
				<p class="lejek-actions" style="margin-top:12px">
					<?php foreach ( array( 'lejek_tg_test' => 'Wyślij wiadomość testową', 'lejek_tg_link' => 'Wyślij Michałowi link do kalendarza' ) as $act => $label ) : ?>
						<?php if ( 'lejek_tg_link' === $act && ! $link ) { continue; } ?>
						<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>" style="display:inline">
							<input type="hidden" name="action" value="<?php echo esc_attr( $act ); ?>">
							<?php wp_nonce_field( $act ); ?>
							<button type="submit" class="button"><?php echo esc_html( $label ); ?></button>
						</form>
					<?php endforeach; ?>
					<form method="post" action="<?php echo $post; // phpcs:ignore WordPress.Security.EscapeOutput ?>" style="display:inline">
						<input type="hidden" name="action" value="lejek_tg_off">
						<?php wp_nonce_field( 'lejek_tg_off' ); ?>
						<button type="submit" class="button button-link-delete" onclick="return confirm('Odłączyć bota?');">Odłącz bota</button>
					</form>
				</p>
			<?php endif; ?>
			<h3>Zoom</h3>
			<p><?php echo Lejek_Team::zoom_ready() ? '<span class="lejek-ok">✓ Zoom podłączony</span> (scenariusz Make) – link do każdego spotkania tworzy się sam.' : '<span class="lejek-muted">Zoom nie jest podłączony (ustawia go Claude przez scenariusz Make).</span>'; ?></p>
		</div>
		<?php
	}
}
