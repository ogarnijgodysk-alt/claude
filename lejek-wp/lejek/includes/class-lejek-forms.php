<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ankiety (jak Fillout): pytania krok po kroku, zapis leada, zdarzenia piksela, wysyłka do Make.
 *
 * Definicja ankiety to JSON zapisany przy wpisie typu lejek_form. Tworzy ją i zmienia administrator w panelu
 * albo Claude z czatu. Adresy webhooków (gdzie trafiają leady) są osobno: zmienia je administrator albo Claude
 * tylko z osobną zgodą, wyłącznie na adresy Make, a każda zmiana wysyła e-mail.
 */
class Lejek_Forms {

	const CPT    = 'lejek_form';
	const META   = '_lejek_form_def';
	const HOOKS  = '_lejek_form_hooks';
	const TYPES  = array( 'choice', 'text', 'email', 'phone', 'textarea' );
	const FIELDS = array( 'first_name', 'last_name', 'email', 'phone' );
	const EVENTS = array( 'Purchase', 'Lead', 'CompleteRegistration', 'Schedule', 'SubmitApplication', 'Contact' );

	/** Typy pytań w formacie Fillout (scenariusze Make czytają zgłoszenia w tym formacie). */
	const FILLOUT_TYPES = array(
		'choice'   => 'MultipleChoice',
		'text'     => 'ShortAnswer',
		'email'    => 'EmailInput',
		'phone'    => 'PhoneNumber',
		'textarea' => 'LongAnswer',
	);

	/** Ile prób z jednego adresu IP na godzinę. Klient wypełnia ankietę raz, czasem dwa razy. */
	const LIMIT_START  = 30;
	const LIMIT_SAVE   = 400;
	const LIMIT_SUBMIT = 15;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::CPT, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_shortcode( 'lejek_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'standalone' ), 2 );
		add_action( 'admin_notices', array( __CLASS__, 'save_errors' ) );
	}

	public static function register() {
		$cap = 'manage_options';
		register_post_type(
			self::CPT,
			array(
				'labels'       => array(
					'name'          => 'Ankiety',
					'singular_name' => 'Ankieta',
					'add_new'       => 'Dodaj ankietę',
					'add_new_item'  => 'Nowa ankieta',
					'edit_item'     => 'Edytuj ankietę',
					'all_items'     => 'Ankiety',
					'search_items'  => 'Szukaj ankiet',
					'not_found'     => 'Brak ankiet',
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

	/* ---------- Definicja ankiety ---------- */

	/** Przykładowa ankieta dla nowego wpisu w panelu. */
	public static function sample_def() {
		return array(
			'cover'        => array(
				'title'    => 'See if we are a fit',
				'subtitle' => 'Answer a few quick questions. Takes about 60 seconds.',
				'button'   => 'Start →',
			),
			'questions'    => array(
				array(
					'id'      => 'role',
					'type'    => 'choice',
					'label'   => 'Which best describes you?',
					'options' => array( 'Option A', 'Option B', 'Option C' ),
				),
				array(
					'id'    => 'first_name',
					'type'  => 'text',
					'label' => 'What’s your name?',
					'field' => 'first_name',
				),
				array(
					'id'    => 'email',
					'type'  => 'email',
					'label' => 'What’s your email address?',
				),
				array(
					'id'       => 'phone',
					'type'     => 'phone',
					'label'    => 'What’s your phone number?',
					'required' => true,
				),
			),
			'submit_label' => 'Submit',
			'ending'       => array(
				'title'    => 'Thank you!',
				'subtitle' => 'We will be in touch shortly.',
			),
			'events'       => array(
				'name'      => 'Purchase',
				'currency'  => 'USD',
				'start'     => 0,
				'complete'  => 0,
				'qualified' => 0,
				'booking'   => 0,
			),
			'booking'      => false,
		);
	}

	private static function text( $value, $max ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, $max );
	}

	/** Dłuższy tekst z akapitami (pusta linia = nowy akapit). Bez HTML. */
	private static function para( $value, $max ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return mb_substr( trim( sanitize_textarea_field( (string) $value ) ), 0, $max );
	}

	private static function amount( $value ) {
		if ( ! is_numeric( $value ) ) {
			return 0;
		}
		return round( min( 100000, max( 0, (float) $value ) ), 2 );
	}

	public static function new_id() {
		return substr( bin2hex( random_bytes( 8 ) ), 0, 12 );
	}

	/**
	 * Sprawdza i porządkuje definicję ankiety. Odrzuca wszystko, czego nie zna, żeby nic obcego nie trafiło na stronę.
	 *
	 * @return array|WP_Error
	 */
	public static function sanitize_def( $raw, $strict = true ) {
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'lejek_def', 'Definicja ankiety musi być obiektem JSON.' );
		}
		$def = array();

		$def['cover'] = null;
		if ( ! empty( $raw['cover'] ) && is_array( $raw['cover'] ) ) {
			$title = self::text( isset( $raw['cover']['title'] ) ? $raw['cover']['title'] : '', 200 );
			if ( '' !== $title ) {
				$button       = self::text( isset( $raw['cover']['button'] ) ? $raw['cover']['button'] : '', 60 );
				$def['cover'] = array(
					'title'    => $title,
					'subtitle' => self::para( isset( $raw['cover']['subtitle'] ) ? $raw['cover']['subtitle'] : '', 1500 ),
					'button'   => '' !== $button ? $button : 'Start →',
				);
			}
		}

		$qs = isset( $raw['questions'] ) ? $raw['questions'] : null;
		if ( ! is_array( $qs ) || ! $qs ) {
			return new WP_Error( 'lejek_def', 'Dodaj co najmniej jedno pytanie (questions).' );
		}
		if ( count( $qs ) > 30 ) {
			return new WP_Error( 'lejek_def', 'Ankieta może mieć najwyżej 30 pytań.' );
		}
		$ids    = array();
		$fields = array();
		$def['questions'] = array();
		foreach ( array_values( $qs ) as $i => $q ) {
			$n = $i + 1;
			if ( ! is_array( $q ) ) {
				return new WP_Error( 'lejek_def', "Pytanie {$n}: zły format." );
			}
			$type = isset( $q['type'] ) && is_string( $q['type'] ) ? $q['type'] : 'text';
			if ( ! in_array( $type, self::TYPES, true ) ) {
				return new WP_Error( 'lejek_def', "Pytanie {$n}: type musi być jednym z: " . implode( ', ', self::TYPES ) . '.' );
			}
			$id = isset( $q['id'] ) && is_scalar( $q['id'] ) ? (string) $q['id'] : '';
			if ( '' === $id ) {
				$id = self::new_id();
			}
			if ( ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $id ) || isset( $ids[ $id ] ) ) {
				return new WP_Error( 'lejek_def', "Pytanie {$n}: id musi być unikalne (litery, cyfry, - i _, do 40 znaków)." );
			}
			$ids[ $id ] = $type;

			$label = self::text( isset( $q['label'] ) ? $q['label'] : '', 500 );
			if ( '' === $label ) {
				return new WP_Error( 'lejek_def', "Pytanie {$n}: brak treści pytania (label)." );
			}
			$field = isset( $q['field'] ) && is_string( $q['field'] ) ? $q['field'] : '';
			if ( '' === $field && in_array( $type, array( 'email', 'phone' ), true ) ) {
				$field = $type;
			}
			if ( '' !== $field && ( ! in_array( $field, self::FIELDS, true ) || isset( $fields[ $field ] ) ) ) {
				return new WP_Error( 'lejek_def', "Pytanie {$n}: field musi być jednym z: " . implode( ', ', self::FIELDS ) . ' i nie może się powtarzać.' );
			}
			if ( '' !== $field ) {
				$fields[ $field ] = true;
			}

			$item = array(
				'id'          => $id,
				'type'        => $type,
				'label'       => $label,
				'caption'     => self::para( isset( $q['caption'] ) ? $q['caption'] : '', 1000 ),
				'placeholder' => self::text( isset( $q['placeholder'] ) ? $q['placeholder'] : '', 120 ),
				'required'    => ! empty( $q['required'] ),
				'field'       => $field,
			);
			if ( 'choice' === $type ) {
				$opts = isset( $q['options'] ) && is_array( $q['options'] ) ? array_values( $q['options'] ) : array();
				$clean = array();
				foreach ( $opts as $o ) {
					$o = self::text( $o, 200 );
					if ( '' !== $o && ! in_array( $o, $clean, true ) ) {
						$clean[] = $o;
					}
				}
				if ( count( $clean ) < 2 || count( $clean ) > 20 ) {
					return new WP_Error( 'lejek_def', "Pytanie {$n}: pytanie wyboru potrzebuje od 2 do 20 różnych odpowiedzi (options)." );
				}
				$item['options'] = $clean;
			}
			// 0.6.8: pytanie pokazujemy tylko przy wybranej odpowiedzi na wcześniejsze pytanie wyboru (rozgałęzienie ankiety).
			$item['show_if'] = null;
			if ( ! empty( $q['show_if'] ) && is_array( $q['show_if'] ) ) {
				$sid = isset( $q['show_if']['question'] ) && is_scalar( $q['show_if']['question'] ) ? (string) $q['show_if']['question'] : '';
				$src = null;
				foreach ( $def['questions'] as $prev ) {
					if ( $prev['id'] === $sid ) {
						$src = $prev;
					}
				}
				if ( ! $src || 'choice' !== $src['type'] ) {
					return new WP_Error( 'lejek_def', "Pytanie {$n}: show_if.question musi wskazywać wcześniejsze pytanie wyboru." );
				}
				$sopts = array();
				foreach ( isset( $q['show_if']['options'] ) && is_array( $q['show_if']['options'] ) ? $q['show_if']['options'] : array() as $o ) {
					$o = self::text( $o, 200 );
					if ( ! in_array( $o, $src['options'], true ) ) {
						return new WP_Error( 'lejek_def', "Pytanie {$n}: show_if.options: „{$o}” nie jest odpowiedzią w pytaniu {$sid}." );
					}
					$sopts[] = $o;
				}
				if ( ! $sopts ) {
					return new WP_Error( 'lejek_def', "Pytanie {$n}: show_if.options: podaj odpowiedzi, przy których pytanie się pokazuje." );
				}
				if ( '' !== $field ) {
					return new WP_Error( 'lejek_def', "Pytanie {$n}: pytanie z danymi kontaktowymi (field) nie może być warunkowe." );
				}
				$item['show_if'] = array(
					'question' => $sid,
					'options'  => array_values( array_unique( $sopts ) ),
				);
			}
			// 0.6.8: inna treść pytania przy wybranej odpowiedzi na wcześniejsze pytanie (np. „more jobs” zamiast „more listings”).
			$item['label_if'] = null;
			if ( ! empty( $q['label_if'] ) && is_array( $q['label_if'] ) ) {
				$lid  = isset( $q['label_if']['question'] ) && is_scalar( $q['label_if']['question'] ) ? (string) $q['label_if']['question'] : '';
				$lsrc = null;
				foreach ( $def['questions'] as $prev ) {
					if ( $prev['id'] === $lid ) {
						$lsrc = $prev;
					}
				}
				$alt   = self::text( isset( $q['label_if']['label'] ) ? $q['label_if']['label'] : '', 500 );
				$lopts = array();
				foreach ( isset( $q['label_if']['options'] ) && is_array( $q['label_if']['options'] ) ? $q['label_if']['options'] : array() as $o ) {
					$o = self::text( $o, 200 );
					if ( ! $lsrc || ! in_array( $o, $lsrc['options'], true ) ) {
						return new WP_Error( 'lejek_def', "Pytanie {$n}: label_if.options: „{$o}” nie jest odpowiedzią we wcześniejszym pytaniu wyboru {$lid}." );
					}
					$lopts[] = $o;
				}
				if ( ! $lsrc || 'choice' !== $lsrc['type'] || ! $lopts || '' === $alt ) {
					return new WP_Error( 'lejek_def', "Pytanie {$n}: label_if potrzebuje wcześniejszego pytania wyboru (question), odpowiedzi (options) i treści (label)." );
				}
				$item['label_if'] = array(
					'question' => $lid,
					'options'  => array_values( array_unique( $lopts ) ),
					'label'    => $alt,
				);
			}
			$def['questions'][] = $item;
		}

		$submit              = self::text( isset( $raw['submit_label'] ) ? $raw['submit_label'] : '', 60 );
		$def['submit_label'] = '' !== $submit ? $submit : 'Submit';
		$def['consent']      = self::para( isset( $raw['consent'] ) ? $raw['consent'] : '', 1000 );

		$end           = isset( $raw['ending'] ) && is_array( $raw['ending'] ) ? $raw['ending'] : array();
		$end_title     = self::text( isset( $end['title'] ) ? $end['title'] : '', 200 );
		$def['ending'] = array(
			'title'    => '' !== $end_title ? $end_title : 'Thank you!',
			'subtitle' => self::para( isset( $end['subtitle'] ) ? $end['subtitle'] : '', 1500 ),
		);

		$def['qualify'] = null;
		if ( ! empty( $raw['qualify'] ) && is_array( $raw['qualify'] ) ) {
			$qid = isset( $raw['qualify']['question'] ) && is_scalar( $raw['qualify']['question'] ) ? (string) $raw['qualify']['question'] : '';
			$q   = null;
			foreach ( $def['questions'] as $item ) {
				if ( $item['id'] === $qid ) {
					$q = $item;
				}
			}
			if ( ! $q || 'choice' !== $q['type'] ) {
				return new WP_Error( 'lejek_def', 'qualify.question musi wskazywać id pytania wyboru.' );
			}
			$ok = array();
			foreach ( isset( $raw['qualify']['options'] ) && is_array( $raw['qualify']['options'] ) ? $raw['qualify']['options'] : array() as $o ) {
				$o = self::text( $o, 200 );
				if ( ! in_array( $o, $q['options'], true ) ) {
					return new WP_Error( 'lejek_def', 'qualify.options: „' . $o . '” nie jest odpowiedzią w tym pytaniu.' );
				}
				$ok[] = $o;
			}
			if ( ! $ok ) {
				return new WP_Error( 'lejek_def', 'qualify.options: podaj odpowiedzi, które kwalifikują leada.' );
			}
			$def['qualify'] = array(
				'question' => $qid,
				'options'  => array_values( array_unique( $ok ) ),
			);
		}

		$ev            = isset( $raw['events'] ) && is_array( $raw['events'] ) ? $raw['events'] : array();
		$name          = isset( $ev['name'] ) && is_string( $ev['name'] ) ? $ev['name'] : 'Purchase';
		$currency      = isset( $ev['currency'] ) && is_string( $ev['currency'] ) ? strtoupper( $ev['currency'] ) : 'USD';
		$def['events'] = array(
			'name'      => in_array( $name, self::EVENTS, true ) ? $name : 'Purchase',
			'currency'  => preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'USD',
			'start'     => self::amount( isset( $ev['start'] ) ? $ev['start'] : 0 ),
			'complete'  => self::amount( isset( $ev['complete'] ) ? $ev['complete'] : 0 ),
			'qualified' => self::amount( isset( $ev['qualified'] ) ? $ev['qualified'] : 0 ),
			'booking'   => self::amount( isset( $ev['booking'] ) ? $ev['booking'] : 0 ),
			'block'     => array(),
		);
		// Odpowiedzi, przy których nie wysyłamy zdarzeń do Meta (np. „nie mam budżetu”), żeby reklamy nie uczyły się
		// szukać takich osób. Lead i tak trafia do Make, CRM i kalendarza.
		foreach ( isset( $ev['block'] ) && is_array( $ev['block'] ) ? $ev['block'] : array() as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$bid = isset( $rule['question'] ) && is_scalar( $rule['question'] ) ? (string) $rule['question'] : '';
			$bq  = null;
			foreach ( $def['questions'] as $item ) {
				if ( $item['id'] === $bid ) {
					$bq = $item;
				}
			}
			if ( ! $bq || 'choice' !== $bq['type'] ) {
				return new WP_Error( 'lejek_def', 'events.block: question musi wskazywać id pytania wyboru.' );
			}
			$opts = array();
			foreach ( isset( $rule['options'] ) && is_array( $rule['options'] ) ? $rule['options'] : array() as $o ) {
				$o = self::text( $o, 200 );
				if ( ! in_array( $o, $bq['options'], true ) ) {
					return new WP_Error( 'lejek_def', 'events.block.options: „' . $o . '” nie jest odpowiedzią w tym pytaniu.' );
				}
				$opts[] = $o;
			}
			if ( $opts ) {
				$def['events']['block'][] = array(
					'question' => $bid,
					'options'  => array_values( array_unique( $opts ) ),
				);
			}
		}

		$def['booking']       = ! empty( $raw['booking'] );
		$def['thankyou_page'] = isset( $raw['thankyou_page'] ) ? absint( $raw['thankyou_page'] ) : 0;
		if ( $def['thankyou_page'] && 'page' !== get_post_type( $def['thankyou_page'] ) ) {
			if ( $strict ) {
				return new WP_Error( 'lejek_def', 'thankyou_page: nie ma strony o tym numerze.' );
			}
			$def['thankyou_page'] = 0; // Strona została usunięta: kalendarz pokaże się w ankiecie.
		}
		// 0.6.5: tag każdego leada z tej ankiety (np. „home-services”) – trafia do Make, kalendarza i Telegramu.
		$def['tag']    = isset( $raw['tag'] ) ? Lejek_Leads::clean_tag( $raw['tag'] ) : '';
		// 0.6.8: przy wybranej odpowiedzi lead idzie ścieżką innej ankiety: jej tag, webhooki Make i strona z kalendarzem
		// (np. właściciel firmy home services w ankiecie dla agentów trafia do zakładki „Home Services” w CRM).
		$def['routes'] = array();
		foreach ( isset( $raw['routes'] ) && is_array( $raw['routes'] ) ? array_slice( $raw['routes'], 0, 5 ) : array() as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$rid = isset( $r['question'] ) && is_scalar( $r['question'] ) ? (string) $r['question'] : '';
			$rq  = null;
			foreach ( $def['questions'] as $item ) {
				if ( $item['id'] === $rid ) {
					$rq = $item;
				}
			}
			if ( ! $rq || 'choice' !== $rq['type'] ) {
				return new WP_Error( 'lejek_def', 'routes.question musi wskazywać id pytania wyboru.' );
			}
			$ropts = array();
			foreach ( isset( $r['options'] ) && is_array( $r['options'] ) ? $r['options'] : array() as $o ) {
				$o = self::text( $o, 200 );
				if ( ! in_array( $o, $rq['options'], true ) ) {
					return new WP_Error( 'lejek_def', 'routes.options: „' . $o . '” nie jest odpowiedzią w tym pytaniu.' );
				}
				$ropts[] = $o;
			}
			$target = isset( $r['form'] ) ? absint( $r['form'] ) : 0;
			if ( ! $ropts || ! $target ) {
				return new WP_Error( 'lejek_def', 'routes: podaj odpowiedzi (options) i numer ankiety docelowej (form).' );
			}
			if ( self::CPT !== get_post_type( $target ) ) {
				if ( $strict ) {
					return new WP_Error( 'lejek_def', 'routes.form: nie ma ankiety o numerze ' . $target . '.' );
				}
				continue; // Ankieta docelowa została usunięta: lead zostaje na zwykłej ścieżce.
			}
			$def['routes'][] = array(
				'question' => $rid,
				'options'  => array_values( array_unique( $ropts ) ),
				'form'     => $target,
			);
		}
		$accent        = isset( $raw['accent'] ) && is_string( $raw['accent'] ) ? $raw['accent'] : '';
		$def['accent'] = preg_match( '/^#[0-9a-fA-F]{6}$/', $accent ) ? strtolower( $accent ) : '#2563eb';

		return $def;
	}

	/** Definicja ankiety albo null. */
	public static function def( $id ) {
		$raw = get_post_meta( $id, self::META, true );
		$def = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $def ) ) {
			return null;
		}
		$clean = self::sanitize_def( $def, false );
		return is_wp_error( $clean ) ? null : $clean;
	}

	/** @return bool Czy definicja jest zapisana w bazie. */
	public static function save_def( $id, array $def ) {
		$ok = Lejek_DB::set_meta( $id, self::META, wp_json_encode( $def, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		if ( $ok ) {
			Lejek_DB::flush_pages(); // Strony z tą ankietą mogą być w cache stron.
		}
		return $ok;
	}

	public static function question( array $def, $qid ) {
		foreach ( $def['questions'] as $q ) {
			if ( $q['id'] === $qid ) {
				return $q;
			}
		}
		return null;
	}

	/** Czy pytanie jest widoczne przy tych odpowiedziach (warunek show_if). */
	public static function visible( array $q, array $answers ) {
		if ( empty( $q['show_if'] ) ) {
			return true;
		}
		$a = isset( $answers[ $q['show_if']['question'] ] ) ? (string) $answers[ $q['show_if']['question'] ] : '';
		return '' !== $a && in_array( $a, $q['show_if']['options'], true );
	}

	/** Numer ankiety, której ścieżką idzie lead z tymi odpowiedziami (routes), albo 0. */
	public static function route_form( array $def, array $answers ) {
		foreach ( isset( $def['routes'] ) ? $def['routes'] : array() as $r ) {
			if ( isset( $answers[ $r['question'] ] ) && in_array( (string) $answers[ $r['question'] ], $r['options'], true ) ) {
				$target = (int) $r['form'];
				return self::CPT === get_post_type( $target ) && self::def( $target ) ? $target : 0;
			}
		}
		return 0;
	}

	/** Ankieta po numerze albo adresie (slug). Tylko wpisy typu lejek_form. */
	public static function resolve( $ref ) {
		if ( is_numeric( $ref ) ) {
			$p = get_post( (int) $ref );
		} else {
			$found = get_posts(
				array(
					'post_type'   => self::CPT,
					'name'        => sanitize_title( (string) $ref ),
					'post_status' => array( 'publish', 'draft', 'private', 'pending' ),
					'numberposts' => 1,
				)
			);
			$p     = $found ? $found[0] : null;
		}
		return ( $p && self::CPT === $p->post_type && 'trash' !== $p->post_status ) ? $p : null;
	}

	/** Czy bieżący odwiedzający może otworzyć ankietę (szkic widzi tylko administrator). */
	public static function can_view( $post ) {
		return $post && ( 'publish' === $post->post_status || current_user_can( 'manage_options' ) );
	}

	public static function public_url( $post ) {
		return add_query_arg( 'lejek_form', $post->post_name ? $post->post_name : $post->ID, home_url( '/' ) );
	}

	/* ---------- Webhooki (gdzie trafiają leady) ---------- */

	/** Dozwolone są tylko webhooki Make. */
	public static function valid_hook_url( $url ) {
		$p = wp_parse_url( (string) $url );
		if ( ! $p || empty( $p['scheme'] ) || 'https' !== strtolower( $p['scheme'] ) || empty( $p['host'] ) || ! empty( $p['user'] ) || ! empty( $p['port'] ) ) {
			return false;
		}
		$host = strtolower( $p['host'] );
		return (bool) preg_match( '/^hook\.(eu1|eu2|us1|us2)\.make\.com$/', $host ) || 'hook.integromat.com' === $host;
	}

	/** @return array{submit: string[], booking: string[]} */
	public static function hooks( $id ) {
		$h   = get_post_meta( $id, self::HOOKS, true );
		$h   = is_array( $h ) ? $h : array();
		$out = array();
		foreach ( array( 'submit', 'booking' ) as $k ) {
			$out[ $k ] = array();
			foreach ( isset( $h[ $k ] ) && is_array( $h[ $k ] ) ? $h[ $k ] : array() as $u ) {
				if ( self::valid_hook_url( $u ) ) {
					$out[ $k ][] = $u;
				}
			}
		}
		return $out;
	}

	/** Skrócony adres do dziennika i e-maili (bez pełnego klucza webhooka). */
	public static function mask_url( $url ) {
		$p    = wp_parse_url( $url );
		$path = isset( $p['path'] ) ? $p['path'] : '';
		return ( isset( $p['host'] ) ? $p['host'] : '?' ) . ( strlen( $path ) > 9 ? substr( $path, 0, 7 ) . '…' . substr( $path, -4 ) : $path );
	}

	/**
	 * Zapisuje adresy webhooków. Każda zmiana trafia do dziennika i wysyła e-mail do właściciela.
	 *
	 * @return true|WP_Error
	 */
	public static function set_hooks( $id, array $hooks, $who ) {
		$before = self::hooks( $id );
		$new    = array();
		foreach ( array( 'submit', 'booking' ) as $k ) {
			$list = isset( $hooks[ $k ] ) ? $hooks[ $k ] : $before[ $k ];
			if ( is_string( $list ) ) {
				$list = preg_split( '/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY );
			}
			if ( ! is_array( $list ) ) {
				return new WP_Error( 'lejek_hooks', 'Adresy webhooków podaj jako listę.' );
			}
			$new[ $k ] = array();
			foreach ( $list as $u ) {
				$u = is_string( $u ) ? trim( $u ) : '';
				if ( '' === $u ) {
					continue;
				}
				if ( ! self::valid_hook_url( $u ) ) {
					return new WP_Error( 'lejek_hooks', 'Dozwolone są tylko adresy webhooków Make (https://hook.eu1.make.com/… itp.). Odrzucony adres: ' . mb_substr( $u, 0, 80 ) );
				}
				$new[ $k ][] = esc_url_raw( $u );
			}
			$new[ $k ] = array_slice( array_values( array_unique( $new[ $k ] ) ), 0, 5 );
		}
		if ( $new === $before ) {
			return true;
		}
		if ( ! Lejek_DB::set_meta( $id, self::HOOKS, $new ) ) {
			return new WP_Error( 'lejek_hooks', 'Baza nie zapisała adresów webhooków: ' . ( Lejek_DB::$meta_error ? Lejek_DB::$meta_error : 'brak opisu błędu' ) . '. Spróbuj ponownie.' );
		}

		$lines = array();
		foreach ( array(
			'submit'  => 'po wysłaniu ankiety',
			'booking' => 'po umówieniu spotkania',
		) as $k => $label ) {
			$lines[] = ucfirst( $label ) . ': ' . ( $new[ $k ] ? implode( ', ', array_map( array( __CLASS__, 'mask_url' ), $new[ $k ] ) ) : 'brak' );
		}
		$title = get_the_title( $id );
		Lejek_Agent::log( 'Zmieniono adresy webhooków', sprintf( '„%s” (#%d): %s', $title, $id, implode( '; ', $lines ) ), $who );
		$to = Lejek_Settings::get( 'notify_email' );
		if ( $to ) {
			wp_mail(
				$to,
				'[' . wp_parse_url( home_url(), PHP_URL_HOST ) . '] Zmieniono adresy, na które idą leady z ankiety',
				sprintf( "Ankieta: %s (#%d)\nZmienił: %s\n\n%s\n\nJeśli to nie Ty ani Claude na Twoją prośbę, od razu sprawdź ankietę w panelu i odłącz klucz Claude: %s", $title, $id, $who, implode( "\n", $lines ), admin_url( 'post.php?post=' . (int) $id . '&action=edit' ) )
			);
		}
		return true;
	}

	/* ---------- Strona z ankietą ---------- */

	/** Ankieta pod własnym adresem: /?lejek_form=adres-ankiety (bez tworzenia strony w WordPressie). */
	public static function standalone() {
		if ( ! isset( $_GET['lejek_form'] ) || ! is_string( $_GET['lejek_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$post = self::resolve( sanitize_title( wp_unslash( $_GET['lejek_form'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::can_view( $post ) ) {
			return; // Zwykła strona 404 motywu.
		}
		nocache_headers();
		if ( 'publish' !== $post->post_status ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		Lejek_Frontend::$standalone = true;
		$content = self::render( $post );
		$title   = get_the_title( $post );
		include LEJEK_DIR . 'templates/form.php';
		exit;
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), $atts );
		$post = self::resolve( $atts['id'] );
		if ( ! self::can_view( $post ) ) {
			return current_user_can( 'manage_options' ) ? '<p><strong>Lejek:</strong> nie ma ankiety „' . esc_html( $atts['id'] ) . '”.</p>' : '';
		}
		return self::render( $post );
	}

	public static function enqueue() {
		wp_enqueue_style( 'lejek-front', LEJEK_URL . 'assets/front.css', array(), LEJEK_VERSION );
		wp_enqueue_script( 'lejek-front', LEJEK_URL . 'assets/front.js', array(), LEJEK_VERSION, true );
	}

	/** HTML ankiety: pusty kontener i konfiguracja w JSON. Resztę rysuje skrypt. */
	public static function render( $post ) {
		$def = self::def( $post->ID );
		if ( ! $def ) {
			return current_user_can( 'manage_options' ) ? '<p><strong>Lejek:</strong> ta ankieta nie ma jeszcze pytań.</p>' : '';
		}
		self::enqueue();
		$cfg = array(
			'kind'    => 'form',
			'form'    => (int) $post->ID,
			'api'     => esc_url_raw( rest_url( 'lejek/v1/' ) ),
			'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'draft'   => 'publish' !== $post->post_status,
			'def'     => self::client_def( $def ),
			'booking' => $def['booking'] ? Lejek_Calendar::client_labels() : null,
		);
		$el = 'lejek-form-' . (int) $post->ID . '-' . wp_rand( 1000, 9999 );
		return '<div class="lejek-form" id="' . esc_attr( $el ) . '" style="--lejek-accent:' . esc_attr( $def['accent'] ) . '"><noscript>' . esc_html__( 'Please enable JavaScript to fill out this form.', 'lejek' ) . '</noscript></div>'
			. '<script type="application/json" data-lejek-for="' . esc_attr( $el ) . '">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
	}

	/** To, co widzi przeglądarka: bez adresów webhooków i ustawień kwalifikacji. */
	private static function client_def( array $def ) {
		$qs = array();
		foreach ( $def['questions'] as $q ) {
			$item = array(
				'id'          => $q['id'],
				'type'        => $q['type'],
				'label'       => $q['label'],
				'caption'     => $q['caption'],
				'placeholder' => $q['placeholder'],
				'required'    => $q['required'],
			);
			if ( 'choice' === $q['type'] ) {
				$item['options'] = $q['options'];
			}
			if ( ! empty( $q['show_if'] ) ) {
				$item['show_if'] = $q['show_if'];
			}
			if ( ! empty( $q['label_if'] ) ) {
				$item['label_if'] = $q['label_if'];
			}
			$qs[] = $item;
		}
		return array(
			'cover'        => $def['cover'],
			'questions'    => $qs,
			'submit_label' => $def['submit_label'],
			'consent'      => $def['consent'],
			'ending'       => $def['ending'],
			'events'       => $def['events'],
			'booking'      => $def['booking'],
		);
	}

	/* ---------- Adresy dla przeglądarki ---------- */

	public static function routes() {
		$common = array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
		);
		register_rest_route( 'lejek/v1', '/form/(?P<id>\d+)/start', $common + array( 'callback' => array( __CLASS__, 'rest_start' ) ) );
		register_rest_route( 'lejek/v1', '/form/save', $common + array( 'callback' => array( __CLASS__, 'rest_save' ) ) );
		register_rest_route( 'lejek/v1', '/form/submit', $common + array( 'callback' => array( __CLASS__, 'rest_submit' ) ) );
	}

	public static function out( $data, $status = 200 ) {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store, max-age=0' );
		$r->header( 'X-Robots-Tag', 'noindex' );
		return $r;
	}

	private static function fail( $message, $status = 400 ) {
		return self::out(
			array(
				'ok'      => false,
				'message' => $message,
			),
			$status
		);
	}

	private static function json_params( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		return is_array( $p ) ? $p : array();
	}

	private static function token_param( array $p ) {
		$t = isset( $p['token'] ) && is_string( $p['token'] ) ? strtolower( $p['token'] ) : '';
		return preg_match( '/^[a-f0-9]{32}$/', $t ) ? $t : '';
	}

	/** Klient zaczął ankietę: zakładamy leada i oddajemy jego numer (token) do kolejnych kroków. */
	public static function rest_start( WP_REST_Request $req ) {
		$post = self::resolve( (int) $req['id'] );
		if ( ! self::can_view( $post ) || ! self::def( $post->ID ) ) {
			return self::fail( 'This form is not available.', 404 );
		}
		// Limity liczymy na adres klienta. Bez wspólnego licznika dla całej strony: ktoś zasypujący ankietę
		// zapytaniami nie może przez to zablokować jej prawdziwym klientom.
		if ( Lejek_Security::over_limit( 'form_start', self::LIMIT_START ) ) {
			return self::fail( 'Too many attempts. Please try again in a few minutes.', 429 );
		}
		$p   = self::json_params( $req );
		$utm = Lejek_Frontend::utm();
		$vid = isset( $p['vid'] ) && is_string( $p['vid'] ) && preg_match( '/^[a-f0-9]{32}$/', $p['vid'] ) ? $p['vid'] : Lejek_Frontend::visitor();
		foreach ( array( 'source', 'medium', 'campaign' ) as $k ) {
			if ( '' === $utm[ $k ] && isset( $p[ 'utm_' . $k ] ) && is_scalar( $p[ 'utm_' . $k ] ) ) {
				$utm[ $k ] = mb_substr( strtolower( sanitize_text_field( (string) $p[ 'utm_' . $k ] ) ), 0, 100 );
			}
		}
		$page  = isset( $p['page'] ) && is_string( $p['page'] ) ? esc_url_raw( mb_substr( $p['page'], 0, 255 ) ) : '';
		$token = Lejek_Leads::create(
			array(
				'form_id'      => $post->ID,
				'visitor'      => $vid,
				'utm_source'   => $utm['source'],
				'utm_medium'   => $utm['medium'],
				'utm_campaign' => $utm['campaign'],
				'page_url'     => $page && 0 === strpos( $page, home_url() ) ? $page : '',
				'tag'          => self::def( $post->ID )['tag'],
			)
		);
		if ( ! $token ) {
			return self::fail( 'Something went wrong. Please try again.', 500 );
		}
		return self::out(
			array(
				'ok'    => true,
				'token' => $token,
			)
		);
	}

	/**
	 * Sprawdza odpowiedzi z przeglądarki względem definicji. Zwraca tylko znane pytania z poprawnymi wartościami.
	 *
	 * @param bool $final Czy to wysłanie ankiety (wtedy pytania wymagane muszą mieć odpowiedź).
	 * @return array|WP_Error
	 */
	public static function clean_answers( array $def, $answers, $final ) {
		$answers = is_array( $answers ) ? $answers : array();
		$out     = array();
		foreach ( $def['questions'] as $i => $q ) {
			if ( ! self::visible( $q, $out ) ) {
				continue; // Pytanie z innej ścieżki: odpowiedź pomijamy i nie jest wymagana.
			}
			$v = isset( $answers[ $q['id'] ] ) && is_scalar( $answers[ $q['id'] ] ) ? trim( (string) $answers[ $q['id'] ] ) : '';
			if ( '' === $v ) {
				if ( $final && $q['required'] ) {
					return new WP_Error( 'lejek_required', 'Please answer: ' . $q['label'], array( 'step' => $i ) );
				}
				continue;
			}
			switch ( $q['type'] ) {
				case 'choice':
					$v = sanitize_text_field( $v );
					if ( ! in_array( $v, $q['options'], true ) ) {
						return new WP_Error( 'lejek_choice', 'Please choose one of the options.', array( 'step' => $i ) );
					}
					break;
				case 'email':
					$v = sanitize_email( mb_substr( $v, 0, 190 ) );
					if ( ! is_email( $v ) ) {
						if ( ! $final ) {
							continue 2;
						}
						return new WP_Error( 'lejek_email', 'Please enter a valid email address.', array( 'step' => $i ) );
					}
					break;
				case 'phone':
					$v = self::normalize_phone( $v );
					if ( '' === $v ) {
						if ( ! $final ) {
							continue 2;
						}
						return new WP_Error( 'lejek_phone', 'Please enter a valid phone number with area code.', array( 'step' => $i ) );
					}
					break;
				case 'textarea':
					$v = mb_substr( sanitize_textarea_field( $v ), 0, 3000 );
					break;
				default:
					$v = mb_substr( sanitize_text_field( $v ), 0, 300 );
			}
			if ( '' !== $v ) {
				$out[ $q['id'] ] = $v;
			}
		}
		return $out;
	}

	/** Numer w formacie +15551234567. 10 cyfr bez kierunkowego traktujemy jak numer z USA/Kanady. */
	public static function normalize_phone( $v ) {
		$plus   = 0 === strpos( ltrim( (string) $v ), '+' );
		$digits = preg_replace( '/\D/', '', (string) $v );
		if ( ! $plus && 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			$plus   = true;
		}
		if ( ! $plus && 10 === strlen( $digits ) ) {
			$digits = '1' . $digits;
		}
		if ( strlen( $digits ) < 8 || strlen( $digits ) > 15 ) {
			return '';
		}
		return '+' . $digits;
	}

	/** Zapis odpowiedzi w trakcie (żeby wiedzieć, na którym pytaniu ludzie rezygnują, i nie zgubić telefonu). */
	public static function rest_save( WP_REST_Request $req ) {
		if ( Lejek_Security::over_limit( 'form_save', self::LIMIT_SAVE ) ) {
			return self::fail( 'Too many attempts. Please try again in a few minutes.', 429 );
		}
		$p    = self::json_params( $req );
		$lead = Lejek_Leads::get_by_token( self::token_param( $p ) );
		if ( ! $lead || 'complete' === $lead->status ) {
			return self::out( array( 'ok' => true ) ); // Nic do zrobienia; nie zdradzamy, czy numer istnieje.
		}
		$def = self::def( $lead->form_id );
		if ( ! $def ) {
			return self::out( array( 'ok' => true ) );
		}
		$answers = self::clean_answers( $def, isset( $p['answers'] ) ? $p['answers'] : array(), false );
		if ( is_wp_error( $answers ) ) {
			return self::out( array( 'ok' => true ) );
		}
		$step = isset( $p['step'] ) && is_numeric( $p['step'] ) ? max( 0, min( count( $def['questions'] ), (int) $p['step'] ) ) : 0;
		Lejek_Leads::save_progress( $lead, $def, $answers, $step );
		return self::out( array( 'ok' => true ) );
	}

	public static function rest_submit( WP_REST_Request $req ) {
		if ( Lejek_Security::over_limit( 'form_submit', self::LIMIT_SUBMIT ) ) {
			return self::fail( 'Too many attempts. Please try again in a few minutes.', 429 );
		}
		$p    = self::json_params( $req );
		$lead = Lejek_Leads::get_by_token( self::token_param( $p ) );
		if ( ! $lead ) {
			return self::fail( 'Your session expired. Please refresh the page and try again.', 409 );
		}
		$post = get_post( $lead->form_id );
		$def  = self::def( $lead->form_id );
		if ( ! $post || ! $def ) {
			return self::fail( 'This form is not available.', 404 );
		}
		if ( 'complete' !== $lead->status ) {
			$answers = self::clean_answers( $def, isset( $p['answers'] ) ? $p['answers'] : array(), true );
			if ( is_wp_error( $answers ) ) {
				$data = $answers->get_error_data();
				return self::out(
					array(
						'ok'      => false,
						'message' => $answers->get_error_message(),
						'step'    => isset( $data['step'] ) ? (int) $data['step'] : null,
					),
					400
				);
			}
			// Pułapka na boty: ukryte pole wypełniają tylko automaty. Ankieta „przechodzi”, ale lead nie idzie dalej.
			$honeypot = isset( $p['website'] ) && is_scalar( $p['website'] ) && '' !== trim( (string) $p['website'] );
			$too_fast = time() - strtotime( $lead->created_at . ' UTC' ) < 3;
			Lejek_Leads::complete( $lead, $def, $answers, $honeypot || $too_fast );
			$lead = Lejek_Leads::get( $lead->id );
			if ( ! $lead->spam && 'publish' === $post->post_status ) {
				Lejek_Leads::send( $lead, 'submit' );
				if ( $def['booking'] ) {
					Lejek_Leads::schedule_nobooking( $lead );
				}
			}
		}

		$redirect = '';
		$path_def = Lejek_Leads::pipeline_def( $lead );
		$thanks   = $path_def && $path_def['booking'] && $path_def['thankyou_page'] ? $path_def['thankyou_page'] : $def['thankyou_page'];
		if ( $def['booking'] && $thanks ) {
			$url      = get_permalink( $thanks );
			$redirect = $url ? add_query_arg( 'lejek_lead', $lead->token, $url ) : '';
		}
		return self::out(
			array(
				'ok'        => true,
				'qualified' => (bool) $lead->qualified,
				'pixel'     => self::pixel_ok( $def, Lejek_Leads::answers( $lead ) ),
				'redirect'  => $redirect,
			)
		);
	}

	/** Czy wysyłać zdarzenia piksela Meta dla tych odpowiedzi (false, gdy pasuje reguła events.block). */
	public static function pixel_ok( $def, $answers ) {
		if ( empty( $def['events']['block'] ) || ! is_array( $def['events']['block'] ) || ! is_array( $answers ) ) {
			return true;
		}
		foreach ( $def['events']['block'] as $rule ) {
			if ( empty( $rule['question'] ) || ! isset( $answers[ $rule['question'] ] ) ) {
				continue;
			}
			$given = (array) $answers[ $rule['question'] ];
			if ( array_intersect( array_map( 'strval', $given ), (array) $rule['options'] ) ) {
				return false;
			}
		}
		return true;
	}

	/* ---------- Panel ---------- */

	public static function meta_boxes() {
		add_meta_box( 'lejek_form_main', 'Ankieta', array( __CLASS__, 'render_main_box' ), self::CPT, 'normal', 'high' );
		add_meta_box( 'lejek_form_hooks', 'Gdzie trafiają leady (Make)', array( __CLASS__, 'render_hooks_box' ), self::CPT, 'normal', 'default' );
		add_meta_box( 'lejek_form_stats', 'Wyniki (30 dni)', array( __CLASS__, 'render_stats_box' ), self::CPT, 'side', 'default' );
	}

	public static function render_main_box( $post ) {
		$def  = self::def( $post->ID );
		$json = $def ? $def : ( 'auto-draft' === $post->post_status ? self::sample_def() : null );
		wp_nonce_field( 'lejek_form_save', 'lejek_form_nonce' );
		?>
		<?php if ( 'auto-draft' !== $post->post_status ) : ?>
			<p><strong>Adres ankiety:</strong> <a href="<?php echo esc_url( self::public_url( $post ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( self::public_url( $post ) ); ?></a>
				<?php echo 'publish' !== $post->post_status ? '<span class="lejek-muted">(szkic: widzisz go tylko Ty, zgłoszenia nie idą do Make)</span>' : ''; ?></p>
			<p>Albo wstaw ją na dowolną stronę krótkim kodem: <code>[lejek_form id="<?php echo esc_attr( $post->post_name ? $post->post_name : $post->ID ); ?>"]</code></p>
		<?php endif; ?>
		<?php if ( $def ) : ?>
			<ol class="lejek-qlist">
				<?php foreach ( $def['questions'] as $q ) : ?>
					<li><strong><?php echo esc_html( $q['label'] ); ?></strong>
						<span class="lejek-muted">(<?php echo esc_html( $q['type'] . ( $q['required'] ? ', wymagane' : '' ) . ( $q['field'] ? ', ' . $q['field'] : '' ) ); ?>)</span>
						<?php if ( ! empty( $q['options'] ) ) : ?>
							<br><span class="lejek-muted"><?php echo esc_html( implode( ' · ', $q['options'] ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $q['show_if'] ) ) : ?>
							<br><span class="lejek-muted">Tylko gdy odpowiedź: <?php echo esc_html( implode( ' / ', $q['show_if']['options'] ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $q['label_if'] ) ) : ?>
							<br><span class="lejek-muted">Przy odpowiedzi „<?php echo esc_html( implode( ' / ', $q['label_if']['options'] ) ); ?>”: <?php echo esc_html( $q['label_if']['label'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<p class="lejek-muted">
				Zdarzenia piksela (<?php echo esc_html( $def['events']['name'] . ', ' . $def['events']['currency'] ); ?>):
				start <?php echo esc_html( (string) $def['events']['start'] ); ?> ·
				wysłanie <?php echo esc_html( (string) ( isset( $def['events']['complete'] ) ? $def['events']['complete'] : 0 ) ); ?> ·
				kwalifikacja <?php echo esc_html( (string) $def['events']['qualified'] ); ?> ·
				spotkanie <?php echo esc_html( (string) $def['events']['booking'] ); ?>.
				<?php if ( ! empty( $def['events']['block'] ) ) : ?>
					Bez zdarzeń w Meta przy odpowiedziach: <?php echo esc_html( implode( ' · ', array_merge( ...array_map( function ( $r ) { return (array) $r['options']; }, $def['events']['block'] ) ) ) ); ?>.
				<?php endif; ?>
				Kalendarz po ankiecie: <?php echo $def['booking'] ? 'tak' : 'nie'; ?>.
				<?php if ( ! empty( $def['tag'] ) ) : ?>Tag leadów: <?php echo esc_html( $def['tag'] ); ?>.<?php endif; ?>
				<?php foreach ( ! empty( $def['routes'] ) ? $def['routes'] : array() as $r ) : ?>
					Odpowiedź „<?php echo esc_html( implode( ' / ', $r['options'] ) ); ?>” → ścieżka ankiety „<?php echo esc_html( get_the_title( $r['form'] ) ); ?>” (jej tag, webhooki Make i kalendarz).
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<p class="description">Najprościej zmieniać ankietę przez Claude w czacie. Poniżej pełna definicja dla zaawansowanych.</p>
		<details>
			<summary>Definicja ankiety (JSON)</summary>
			<textarea name="lejek_form_def" rows="18" class="large-text code" spellcheck="false"><?php echo esc_textarea( $json ? wp_json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '' ); ?></textarea>
		</details>
		<?php
	}

	public static function render_hooks_box( $post ) {
		$h = self::hooks( $post->ID );
		?>
		<p class="description">Adresy webhooków Make (jeden w linii). Zgłoszenie idzie w tym samym formacie co z Fillout, więc działa z obecnymi scenariuszami. Dozwolone są tylko adresy <code>https://hook.…make.com/…</code>. Każda zmiana wysyła e-mail do właściciela.</p>
		<p><label><strong>Po wysłaniu ankiety</strong> (nowy lead)<br>
			<textarea name="lejek_hooks_submit" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $h['submit'] ) ); ?></textarea></label></p>
		<p><label><strong>Po umówieniu spotkania i prośbie o telefon</strong><br>
			<textarea name="lejek_hooks_booking" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $h['booking'] ) ); ?></textarea></label></p>
		<p class="description">Podpis zgłoszeń (nagłówek <code>X-Lejek-Signature</code>, HMAC SHA-256) możesz sprawdzać w Make sekretem: <code><?php echo esc_html( Lejek_Leads::signing_secret() ); ?></code></p>
		<?php
	}

	public static function render_stats_box( $post ) {
		$s = Lejek_Leads::form_stats( $post->ID, 30 );
		$def = self::def( $post->ID );
		?>
		<p>Zaczęło: <strong><?php echo (int) $s['started']; ?></strong><br>
			Wysłało: <strong><?php echo (int) $s['complete']; ?></strong><?php echo $s['started'] ? ' (' . esc_html( round( $s['complete'] / $s['started'] * 100 ) ) . '%)' : ''; ?><br>
			Zakwalifikowanych: <strong><?php echo (int) $s['qualified']; ?></strong><br>
			Umówionych spotkań: <strong><?php echo (int) $s['booked']; ?></strong><br>
			Prośby o telefon od razu: <strong><?php echo (int) $s['asap']; ?></strong></p>
		<?php if ( $def && $s['dropoff'] ) : ?>
			<p><strong>Gdzie rezygnują</strong> (ostatnie pytanie, na którym zostali):</p>
			<ul>
				<?php foreach ( $s['dropoff'] as $step => $n ) : ?>
					<li><?php echo esc_html( isset( $def['questions'][ $step ] ) ? mb_strimwidth( $def['questions'][ $step ]['label'], 0, 60, '…' ) : 'start' ); ?>: <?php echo (int) $n; ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=lejek-leads&form=' . (int) $post->ID ) ); ?>">Zobacz leady →</a></p>
		<?php
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['lejek_form_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lejek_form_nonce'] ) ), 'lejek_form_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$errors = array();
		if ( isset( $_POST['lejek_form_def'] ) ) {
			$raw = json_decode( wp_unslash( $_POST['lejek_form_def'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sprawdzane w sanitize_def().
			$def = self::sanitize_def( $raw );
			if ( is_wp_error( $def ) ) {
				$errors[] = 'Definicja ankiety nie została zapisana: ' . ( null === $raw ? 'to nie jest poprawny JSON.' : $def->get_error_message() );
			} elseif ( ! self::save_def( $post_id, $def ) ) {
				$errors[] = 'Baza nie zapisała definicji ankiety: ' . ( Lejek_DB::$meta_error ? Lejek_DB::$meta_error : 'brak opisu błędu' ) . '. Zapisz ponownie.';
			}
		}
		if ( isset( $_POST['lejek_hooks_submit'], $_POST['lejek_hooks_booking'] ) ) {
			$r = self::set_hooks(
				$post_id,
				array(
					'submit'  => sanitize_textarea_field( wp_unslash( $_POST['lejek_hooks_submit'] ) ),
					'booking' => sanitize_textarea_field( wp_unslash( $_POST['lejek_hooks_booking'] ) ),
				),
				wp_get_current_user()->user_login
			);
			if ( is_wp_error( $r ) ) {
				$errors[] = $r->get_error_message();
			}
		}
		if ( $errors ) {
			set_transient( 'lejek_form_errors_' . get_current_user_id(), $errors, 120 );
		}
	}

	public static function save_errors() {
		$errors = get_transient( 'lejek_form_errors_' . get_current_user_id() );
		if ( ! is_array( $errors ) ) {
			return;
		}
		delete_transient( 'lejek_form_errors_' . get_current_user_id() );
		foreach ( $errors as $e ) {
			echo '<div class="notice notice-error"><p><strong>Lejek:</strong> ' . esc_html( $e ) . '</p></div>';
		}
	}

	public static function columns( $cols ) {
		return array(
			'cb'           => $cols['cb'],
			'title'        => 'Ankieta',
			'lejek_qs'     => 'Pytania',
			'lejek_leads'  => 'Leady (30 dni)',
			'lejek_link'   => 'Adres',
			'date'         => $cols['date'],
		);
	}

	public static function column( $col, $post_id ) {
		$post = get_post( $post_id );
		if ( 'lejek_qs' === $col ) {
			$def = self::def( $post_id );
			echo $def ? (int) count( $def['questions'] ) : '—';
		} elseif ( 'lejek_leads' === $col ) {
			$s = Lejek_Leads::form_stats( $post_id, 30 );
			echo esc_html( $s['complete'] . ' wysłanych z ' . $s['started'] . ' · ' . $s['booked'] . ' spotkań' );
		} elseif ( 'lejek_link' === $col ) {
			echo '<a href="' . esc_url( self::public_url( $post ) ) . '" target="_blank" rel="noopener">otwórz</a>';
		}
	}
}
