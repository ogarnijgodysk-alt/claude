<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kalendarz Michała w przeglądarce (tajny link, bez logowania): tydzień ze spotkaniami, nowe spotkanie,
 * przełożenie z propozycjami wolnych godzin, odwołanie, link Zoom, blokowanie czasu, kalendarz w telefonie.
 */
class Lejek_Team_Panel {

	private static function flash_key( $token ) {
		return 'lejek_tf_' . substr( hash( 'sha256', $token ), 0, 20 );
	}

	private static function flash( $token, array $f ) {
		set_transient( self::flash_key( $token ), $f, 5 * MINUTE_IN_SECONDS );
	}

	public static function zone_code_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification
		$z = isset( $_REQUEST['z'] ) ? strtoupper( sanitize_key( wp_unslash( $_REQUEST['z'] ) ) ) : '';
		if ( ! $z && isset( $_COOKIE['lejek_tz'] ) ) {
			$z = strtoupper( sanitize_key( wp_unslash( $_COOKIE['lejek_tz'] ) ) );
		}
		// phpcs:enable
		return Lejek_Team::zone_tz( $z ) ? $z : Lejek_Team::zone_code( Lejek_Team::cal_tz() );
	}

	public static function url( $token, $w = 0, $z = '' ) {
		$args = array();
		if ( $w ) {
			$args['w'] = (int) $w;
		}
		if ( $z ) {
			$args['z'] = $z;
		}
		return add_query_arg( $args, Lejek_Calendar::team_url( $token ) );
	}

	/** Termin z formularza: gotowy znacznik (propozycja) albo data + godzina + strefa. */
	private static function posted_ts() {
		// phpcs:disable WordPress.Security.NonceVerification -- autoryzacja: tajny link sprawdzony w Lejek_Calendar::team_page().
		if ( ! empty( $_POST['ts'] ) ) {
			return absint( $_POST['ts'] );
		}
		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$time = isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : '';
		$tz   = Lejek_Team::zone_tz( isset( $_POST['zone'] ) ? sanitize_key( wp_unslash( $_POST['zone'] ) ) : '' );
		// phpcs:enable
		if ( ! $tz || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return 0;
		}
		try {
			return ( new DateTimeImmutable( $date . ' ' . $time, new DateTimeZone( $tz ) ) )->getTimestamp();
		} catch ( Exception $e ) {
			return 0;
		}
	}

	/**
	 * Nowe spotkanie, przełożenie, odwołanie, Zoom.
	 *
	 * @return bool Czy akcja należała do tego panelu.
	 */
	public static function action( $token ) {
		// phpcs:disable WordPress.Security.NonceVerification -- autoryzacja: tajny link sprawdzony w Lejek_Calendar::team_page().
		$act   = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$force = ! empty( $_POST['force'] );
		$zcode = isset( $_POST['zone'] ) && Lejek_Team::zone_tz( sanitize_key( wp_unslash( $_POST['zone'] ) ) ) ? strtoupper( sanitize_key( wp_unslash( $_POST['zone'] ) ) ) : self::zone_code_from_request();
		$zone  = Lejek_Team::zone_tz( $zcode );
		if ( 'new' === $act ) {
			$p  = array();
			foreach ( array( 'first_name', 'last_name', 'phone', 'email', 'note' ) as $k ) {
				$p[ $k ] = isset( $_POST[ $k ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, 250 ) : '';
			}
			$ts = self::posted_ts();
			if ( ! $ts ) {
				self::flash( $token, array( 'err' => 'Podaj datę, godzinę i strefę.', 'act' => 'new', 'p' => $p, 'zone' => $zone ) );
				return true;
			}
			$r = Lejek_Team::create( $p, $ts, $force, 'kalendarz' );
			if ( is_wp_error( $r ) ) {
				self::flash( $token, self::conflict( $r, 'new', $ts, $zone, $p, 0 ) );
				return true;
			}
			Lejek_Telegram::notify_team_change( $r, 'new' );
			self::flash( $token, array( 'ok' => 'Dodano spotkanie: ' . Lejek_Leads::full_name( $r ) . ' – ' . Lejek_Team::label( $ts, $zone ) . '.' . self::zoom_note( $r ) ) );
			return true;
		}
		if ( 'move' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$ts   = self::posted_ts();
			if ( ! $lead || ! $ts ) {
				self::flash( $token, array( 'err' => 'Podaj nową datę, godzinę i strefę.' ) );
				return true;
			}
			$r = Lejek_Team::move( $lead, $ts, $force, 'kalendarz' );
			if ( is_wp_error( $r ) ) {
				self::flash( $token, self::conflict( $r, 'move', $ts, $zone, array(), (int) $lead->id ) );
				return true;
			}
			Lejek_Telegram::notify_team_change( $r, 'move' );
			self::flash( $token, array( 'ok' => 'Przełożono: ' . Lejek_Leads::full_name( $r ) . ' → ' . Lejek_Team::label( $ts, $zone ) . '. Klient nie dostał SMS-a.' . self::zoom_note( $r ) ) );
			return true;
		}
		if ( 'cancel' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$r    = Lejek_Team::cancel( $lead, 'kalendarz' );
			self::flash( $token, is_wp_error( $r ) ? array( 'err' => $r->get_error_message() ) : array( 'ok' => 'Odwołano rozmowę z ' . Lejek_Leads::full_name( $lead ) . '. Klient nie dostał wiadomości.' ) );
			return true;
		}
		if ( 'zoom' === $act ) {
			$lead = Lejek_Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );
			$r    = $lead ? Lejek_Team::zoom_sync( $lead->id ) : new WP_Error( 'lead', 'Nie ma takiego spotkania.' );
			self::flash( $token, is_wp_error( $r ) ? array( 'err' => $r->get_error_message() ) : array( 'ok' => 'Link Zoom gotowy.' ) );
			return true;
		}
		// phpcs:enable
		return false;
	}

	private static function zoom_note( $lead ) {
		if ( ! Lejek_Team::zoom_ready() ) {
			return '';
		}
		return ! empty( $lead->zoom_url ) ? ' Link Zoom poszedł na Telegram.' : ' Zoom: nie udało się utworzyć linku – kliknij „Utwórz Zoom” przy spotkaniu.';
	}

	private static function conflict( WP_Error $e, $act, $ts, $zone, array $p, $lead_id ) {
		$f = array(
			'err'  => Lejek_Team::label( $ts, $zone ) . ': ' . $e->get_error_message(),
			'act'  => $act,
			'ts'   => $ts,
			'zone' => $zone,
			'p'    => $p,
			'lead' => $lead_id,
		);
		if ( in_array( $e->get_error_code(), array( 'full', 'blocked' ), true ) ) {
			$f['sug']   = Lejek_Team::suggest( $ts, $lead_id, 6 );
			$f['force'] = true;
		}
		return $f;
	}

	/* ---------- Widok ---------- */

	private static function hidden( array $fields ) {
		$h = '';
		foreach ( $fields as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $h;
	}

	private static function zone_select( $name, $selected ) {
		$h = '<select name="' . esc_attr( $name ) . '" required>';
		foreach ( array_keys( Lejek_Team::ZONES ) as $code ) {
			$h .= '<option value="' . esc_attr( $code ) . '"' . selected( $selected, $code, false ) . '>' . esc_html( $code ) . '</option>';
		}
		return $h . '</select>';
	}

	public static function render( $token ) {
		// phpcs:disable WordPress.Security.NonceVerification
		$w = isset( $_GET['w'] ) ? max( -8, min( 26, (int) $_GET['w'] ) ) : 0;
		// phpcs:enable
		$zcode = self::zone_code_from_request();
		$zone  = Lejek_Team::zone_tz( $zcode );
		$ctz   = Lejek_Team::cal_tz();
		$s     = Lejek_Calendar::settings();
		$flash = get_transient( self::flash_key( $token ) );
		if ( $flash ) {
			delete_transient( self::flash_key( $token ) );
		}
		$base  = self::url( $token, $w, $zcode );
		$tzobj = new DateTimeZone( $zone );
		$monday = ( new DateTimeImmutable( 'now', $tzobj ) )->setTime( 0, 0 );
		$monday = $monday->modify( '-' . ( (int) $monday->format( 'N' ) - 1 ) . ' day' )->modify( ( $w >= 0 ? '+' : '' ) . ( 7 * $w ) . ' day' );
		$end    = $monday->modify( '+7 day' );
		$rows   = Lejek_Team::meetings( $monday->getTimestamp(), $end->getTimestamp() );
		$by_day = array();
		foreach ( $rows as $l ) {
			$by_day[ ( new DateTimeImmutable( '@' . Lejek_Team::start_of( $l ) ) )->setTimezone( $tzobj )->format( 'Y-m-d' ) ][] = $l;
		}
		$blocks = array_filter(
			Lejek_Calendar::blocks(),
			function ( $b ) {
				return '' !== (string) $b['note'];
			}
		);
		$today  = ( new DateTimeImmutable( 'now', $tzobj ) )->format( 'Y-m-d' );
		$ics    = add_query_arg( 'ics', '1', Lejek_Calendar::team_url( $token ) );
		$other  = 'Europe/Warsaw' === $zone ? $ctz : 'Europe/Warsaw';
		$fmt2   = function ( $ts ) use ( $zone, $other ) {
			$a = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $zone ) );
			$b = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $other ) );
			return array( $a->format( 'G:i' ) . ' ' . Lejek_Team::zone_code( $zone ), ( $a->format( 'Ymd' ) !== $b->format( 'Ymd' ) ? Lejek_Team::DAYS[ (int) $b->format( 'N' ) ] . ' ' : '' ) . $b->format( 'G:i' ) . ' ' . Lejek_Team::zone_code( $other ) );
		};
		$form_zone = $flash && ! empty( $flash['zone'] ) ? Lejek_Team::zone_code( $flash['zone'] ) : $zcode;
		$fp        = $flash && ! empty( $flash['p'] ) ? $flash['p'] : array();
		if ( isset( $_GET['z'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			setcookie( 'lejek_tz', $zcode, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Kalendarz rozmów – <?php echo esc_html( $s['host'] ); ?></title>
<style>
:root{--bg:#f5f6fa;--card:#fff;--line:#e3e7ee;--ink:#0f172a;--mut:#64748b;--acc:#2563eb;--ok:#15803d;--bad:#b42318}
*{box-sizing:border-box}body{margin:0;font:15px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--ink)}
main{max-width:1280px;margin:0 auto;padding:16px 16px 60px}h1{font-size:21px;margin:4px 0}h2{font-size:17px;margin:26px 0 10px}
.top{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}.muted{color:var(--mut);font-size:13px}
.zones a{display:inline-block;padding:5px 10px;border:1px solid var(--line);border-radius:999px;margin:2px;color:var(--ink);text-decoration:none;background:#fff;font-size:13px}.zones a.on{background:var(--ink);color:#fff;border-color:var(--ink)}
.card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px 16px;margin:10px 0}
.flash{border-radius:10px;padding:12px 14px;margin:12px 0}.flash.ok{background:#ecfdf3;border:1px solid #abefc6}.flash.err{background:#fef3f2;border:1px solid #fecdca}
.nav{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:16px 0 8px}.nav a{color:var(--acc);text-decoration:none;padding:6px 10px;border:1px solid var(--line);border-radius:8px;background:#fff}
.week{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:8px}
@media(max-width:1000px){.week{grid-template-columns:1fr}}
.day{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px;min-height:90px}.day.today{border-color:var(--acc);box-shadow:0 0 0 1px var(--acc) inset}
.day h3{margin:0 0 8px;font-size:14px;display:flex;justify-content:space-between}.day.off h3{color:var(--mut)}
.m{border-left:4px solid var(--acc);background:#f8fafc;border-radius:8px;padding:8px 9px;margin:0 0 8px}.m.manual{border-left-color:#7c3aed}.m.past{opacity:.55}
.m .t{font-weight:700}.m .t small{font-weight:400;color:var(--mut)}.m .who{margin:2px 0}.m .tag{font-size:11px;color:var(--mut);text-transform:uppercase;letter-spacing:.03em}
.m details{margin-top:6px}.m summary{cursor:pointer;color:var(--acc);font-size:13px}
.blk{background:repeating-linear-gradient(45deg,#f1f5f9,#f1f5f9 6px,#e2e8f0 6px,#e2e8f0 12px);border-radius:8px;padding:6px 8px;margin:0 0 8px;font-size:13px}
form.inl{display:inline}button,.btn{font:inherit;border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:6px 10px;cursor:pointer;color:var(--ink);text-decoration:none;display:inline-block}
button.pri{background:var(--acc);border-color:var(--acc);color:#fff}button.danger{color:var(--bad)}button.small{padding:3px 8px;font-size:13px}
input,select,textarea{font:inherit;padding:6px 8px;border:1px solid #cbd5e1;border-radius:8px;max-width:100%}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px}.grid2 label{display:flex;flex-direction:column;font-size:13px;color:var(--mut);gap:3px}
.sug{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.slots{display:flex;flex-wrap:wrap;gap:5px}.slots button.free{border-color:#86efac;background:#f0fdf4}.slots button.part{border-color:#fde68a;background:#fffbeb}.slots button.full{border-color:#fca5a5;background:#fef2f2}.slots button.blocked{background:#e2e8f0;color:var(--mut);text-decoration:line-through}
.avd{display:flex;gap:10px;border-top:1px solid #eef2f7;padding:8px 0}.avd b{min-width:110px}
a{color:var(--acc)}table{width:100%;border-collapse:collapse}td{padding:6px;border-top:1px solid #eef2f7;vertical-align:top}
</style></head><body><main>
<div class="top">
	<div><h1>📅 Kalendarz rozmów – <?php echo esc_html( $s['host'] ); ?></h1>
	<div class="muted">Godziny w strefie <b><?php echo esc_html( $zcode ); ?></b>, w nawiasie <?php echo esc_html( Lejek_Team::zone_code( $other ) ); ?>. Link jest tajny – nie przesyłaj go dalej. Linki Zoom widzisz tylko Ty.</div></div>
	<div class="zones"><?php foreach ( array( 'ET', 'PL', 'CT', 'MT', 'PT', 'UK' ) as $c ) : ?><a class="<?php echo $c === $zcode ? 'on' : ''; ?>" href="<?php echo esc_url( self::url( $token, $w, $c ) ); ?>"><?php echo esc_html( $c ); ?></a><?php endforeach; ?></div>
</div>

<?php if ( $flash && ! empty( $flash['ok'] ) ) : ?>
	<div class="flash ok">✅ <?php echo esc_html( $flash['ok'] ); ?></div>
<?php elseif ( $flash && ! empty( $flash['err'] ) ) : ?>
	<div class="flash err">❌ <?php echo esc_html( $flash['err'] ); ?>
	<?php if ( ! empty( $flash['sug'] ) || ! empty( $flash['force'] ) ) : ?>
		<?php
		$keep = array( 'act' => $flash['act'], 'zone' => Lejek_Team::zone_code( $flash['zone'] ), 'w' => $w, 'z' => $zcode );
		if ( 'move' === $flash['act'] ) {
			$keep['lead'] = (int) $flash['lead'];
		} else {
			foreach ( array( 'first_name', 'last_name', 'phone', 'email', 'note' ) as $k ) {
				$keep[ $k ] = isset( $flash['p'][ $k ] ) ? $flash['p'][ $k ] : '';
			}
		}
		?>
		<?php if ( ! empty( $flash['sug'] ) ) : ?><div style="margin-top:8px">Najbliższe wolne terminy – kliknij, żeby zapisać:</div><?php endif; ?>
		<div class="sug">
		<?php foreach ( (array) ( isset( $flash['sug'] ) ? $flash['sug'] : array() ) as $x ) : ?>
			<form method="post" action="<?php echo esc_url( $base ); ?>" class="inl"><?php echo self::hidden( $keep + array( 'ts' => (int) $x ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button type="submit"><?php echo esc_html( Lejek_Team::short( (int) $x, $flash['zone'] ) ); ?></button></form>
		<?php endforeach; ?>
		<?php if ( ! empty( $flash['force'] ) ) : ?>
			<form method="post" action="<?php echo esc_url( $base ); ?>" class="inl"><?php echo self::hidden( $keep + array( 'ts' => (int) $flash['ts'], 'force' => 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button type="submit" class="danger">Zapisz mimo to (<?php echo esc_html( Lejek_Team::short( (int) $flash['ts'], $flash['zone'] ) ); ?>)</button></form>
		<?php endif; ?>
		</div>
	<?php endif; ?>
	</div>
<?php endif; ?>

<details class="card" <?php echo ( $flash && 'new' === ( isset( $flash['act'] ) ? $flash['act'] : '' ) ) ? 'open' : ''; ?>>
	<summary><b>➕ Nowe spotkanie</b> <span class="muted">– klient nie dostaje SMS-a; link Zoom przyjdzie na Telegram</span></summary>
	<form method="post" action="<?php echo esc_url( $base ); ?>" style="margin-top:12px">
		<?php echo self::hidden( array( 'act' => 'new', 'w' => $w, 'z' => $zcode ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="grid2">
			<label>Imię *<input name="first_name" required maxlength="100" value="<?php echo esc_attr( isset( $fp['first_name'] ) ? $fp['first_name'] : '' ); ?>"></label>
			<label>Nazwisko<input name="last_name" maxlength="100" value="<?php echo esc_attr( isset( $fp['last_name'] ) ? $fp['last_name'] : '' ); ?>"></label>
			<label>Telefon<input name="phone" type="tel" maxlength="40" placeholder="+1 305 555 0100" value="<?php echo esc_attr( isset( $fp['phone'] ) ? $fp['phone'] : '' ); ?>"></label>
			<label>E-mail<input name="email" type="email" maxlength="190" value="<?php echo esc_attr( isset( $fp['email'] ) ? $fp['email'] : '' ); ?>"></label>
			<label>Data *<input name="date" type="date" required></label>
			<label>Godzina *<input name="time" type="time" required step="300"></label>
			<label>Strefa *<?php echo self::zone_select( 'zone', $form_zone ); // phpcs:ignore WordPress.Security.EscapeOutput ?></label>
			<label>Notatka<input name="note" maxlength="250" value="<?php echo esc_attr( isset( $fp['note'] ) ? $fp['note'] : '' ); ?>"></label>
		</div>
		<p><button type="submit" class="pri">Dodaj spotkanie</button></p>
	</form>
</details>

<div class="nav">
	<a href="<?php echo esc_url( self::url( $token, $w - 1, $zcode ) ); ?>">‹ Poprzedni tydzień</a>
	<b><?php echo esc_html( $monday->format( 'd.m' ) . ' – ' . $end->modify( '-1 day' )->format( 'd.m.Y' ) ); ?></b>
	<a href="<?php echo esc_url( self::url( $token, $w + 1, $zcode ) ); ?>">Następny tydzień ›</a>
	<?php if ( $w ) : ?><a href="<?php echo esc_url( self::url( $token, 0, $zcode ) ); ?>">Dziś</a><?php endif; ?>
</div>

<div class="week">
<?php for ( $i = 0; $i < 7; $i++ ) : $d = $monday->modify( '+' . $i . ' day' ); $key = $d->format( 'Y-m-d' ); $list = isset( $by_day[ $key ] ) ? $by_day[ $key ] : array(); ?>
	<div class="day<?php echo $key === $today ? ' today' : ''; ?>">
		<h3><span><?php echo esc_html( Lejek_Team::DAYS[ (int) $d->format( 'N' ) ] . ' ' . $d->format( 'd.m' ) ); ?></span><span class="muted"><?php echo $list ? (int) count( $list ) . ' spotk.' : ''; ?></span></h3>
		<?php foreach ( $blocks as $b ) : ?>
			<?php if ( (int) $b['from'] < $d->modify( '+1 day' )->getTimestamp() && (int) $b['to'] > $d->getTimestamp() ) : ?>
				<div class="blk">🚫 <?php echo esc_html( wp_date( 'G:i', max( (int) $b['from'], $d->getTimestamp() ), $tzobj ) . '–' . ( (int) $b['to'] >= $d->modify( '+1 day' )->getTimestamp() ? '24:00' : wp_date( 'G:i', (int) $b['to'], $tzobj ) ) . ' ' . $b['note'] ); ?></div>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php foreach ( $list as $l ) : $ts = Lejek_Team::start_of( $l ); list( $t1, $t2 ) = $fmt2( $ts ); $manual = Lejek_Team::is_manual( $l ); ?>
			<div class="m<?php echo $manual ? ' manual' : ''; ?><?php echo $ts + Lejek_Team::duration() < time() ? ' past' : ''; ?>">
				<div class="t"><?php echo esc_html( $t1 ); ?> <small>(<?php echo esc_html( $t2 ); ?>)</small></div>
				<div class="who"><b><?php echo esc_html( Lejek_Leads::full_name( $l ) ); ?></b><?php if ( $l->phone ) : ?> · <a href="tel:<?php echo esc_attr( $l->phone ); ?>"><?php echo esc_html( $l->phone ); ?></a><?php endif; ?></div>
				<div class="tag"><?php echo $manual ? 'dodane ręcznie' : 'z ankiety'; ?></div>
				<?php if ( ! empty( $l->note ) ) : ?><div class="muted">📝 <?php echo esc_html( $l->note ); ?></div><?php endif; ?>
				<?php if ( ! empty( $l->zoom_url ) ) : ?><div>🎥 <a href="<?php echo esc_url( $l->zoom_url ); ?>" target="_blank" rel="noopener noreferrer">Zoom</a></div>
				<?php elseif ( Lejek_Team::zoom_ready() ) : ?><form method="post" action="<?php echo esc_url( $base ); ?>" class="inl"><?php echo self::hidden( array( 'act' => 'zoom', 'lead' => (int) $l->id, 'w' => $w, 'z' => $zcode ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="small" type="submit">🎥 Utwórz Zoom</button></form><?php endif; ?>
				<?php $ans = Lejek_Team::answer_lines( $l ); if ( $ans || $l->email ) : ?>
					<details><summary>Szczegóły</summary><div class="muted"><?php echo $l->email ? esc_html( $l->email ) . '<br>' : ''; ?><?php echo implode( '<br>', array_map( 'esc_html', $ans ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div></details>
				<?php endif; ?>
				<details><summary>🔁 Przełóż / odwołaj</summary>
					<form method="post" action="<?php echo esc_url( $base ); ?>" style="margin-top:6px">
						<?php echo self::hidden( array( 'act' => 'move', 'lead' => (int) $l->id, 'w' => $w, 'z' => $zcode ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="date" name="date" required value="<?php echo esc_attr( ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tzobj )->format( 'Y-m-d' ) ); ?>">
						<input type="time" name="time" required step="300" value="<?php echo esc_attr( ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tzobj )->format( 'H:i' ) ); ?>">
						<?php echo self::zone_select( 'zone', $zcode ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<button type="submit" class="small pri">Przełóż</button>
					</form>
					<form method="post" action="<?php echo esc_url( $base ); ?>" style="margin-top:6px" onsubmit="return confirm('Odwołać tę rozmowę? Klient nie dostanie wiadomości.');">
						<?php echo self::hidden( array( 'act' => 'cancel', 'lead' => (int) $l->id, 'w' => $w, 'z' => $zcode ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<button type="submit" class="small danger">Odwołaj</button>
					</form>
				</details>
			</div>
		<?php endforeach; ?>
		<?php if ( ! $list ) : ?><div class="muted">Brak spotkań</div><?php endif; ?>
	</div>
<?php endfor; ?>
</div>

<?php self::render_asap(); ?>
<?php self::render_availability( $token, $base, $w, $zcode ); ?>

<h2>Kalendarz w telefonie</h2>
<div class="card">
	<p>Dodaj ten adres jako <b>subskrypcję kalendarza</b> (iPhone: Ustawienia → Kalendarz → Konta → Dodaj konto → Inne → Subskrybowany kalendarz; Google Calendar na komputerze: Inne kalendarze → Z adresu URL). Spotkania z linkami Zoom pojawią się w telefonie same (Google odświeża co kilka godzin, iPhone częściej).</p>
	<p><input type="text" readonly value="<?php echo esc_attr( $ics ); ?>" style="width:100%" onclick="this.select()"></p>
</div>
</main></body></html>
		<?php
	}

	private static function render_asap() {
		$up = Lejek_Calendar::upcoming( 14 );
		if ( ! $up['asap'] ) {
			return;
		}
		$tz = Lejek_Calendar::tz();
		?>
		<h2>📞 Prośby o telefon od razu (ostatnie 3 dni)</h2>
		<div class="card"><table>
		<?php foreach ( $up['asap'] as $a ) : ?>
			<tr><td><?php echo esc_html( wp_date( 'D d.m H:i', strtotime( $a->asap_at . ' UTC' ), $tz ) ); ?> ET</td><td><b><?php echo esc_html( Lejek_Leads::full_name( $a ) ); ?></b><br><span class="muted"><?php echo esc_html( $a->email ); ?></span></td><td><a href="tel:<?php echo esc_attr( $a->phone ); ?>"><?php echo esc_html( $a->phone ); ?></a></td></tr>
		<?php endforeach; ?>
		</table></div>
		<?php
	}

	/** Blokowanie godzin i dni na 14 dni (jak wcześniej) i dodawanie zajętego czasu. */
	private static function render_availability( $token, $base, $w, $zcode ) {
		$s      = Lejek_Calendar::settings();
		$tz     = Lejek_Calendar::tz();
		$blocks = Lejek_Calendar::blocks();
		$start  = ( new DateTimeImmutable( 'now', $tz ) )->setTime( 0, 0 );
		$f      = array_map( 'intval', explode( ':', $s['first'] ) );
		$l      = array_map( 'intval', explode( ':', $s['last'] ) );
		$seats  = Lejek_Team::seats( $start->getTimestamp() - DAY_IN_SECONDS, $start->modify( '+15 day' )->getTimestamp() );
		$keep   = array( 'w' => $w, 'z' => $zcode );
		$post   = function ( $fields, $label, $class = '' ) use ( $base, $keep ) {
			return '<form method="post" action="' . esc_url( $base ) . '" class="inl">' . self::hidden( $fields + $keep ) . '<button type="submit" class="' . esc_attr( $class ) . '">' . $label . '</button></form>';
		};
		?>
		<h2>Dostępność dla klientów (14 dni, godziny ET)</h2>
		<details class="card"><summary>Kliknij godzinę, żeby ją zablokować albo odblokować (zielone – wolne, żółte – część miejsc, czerwone – pełne)</summary>
		<?php for ( $i = 0; $i < 14; $i++ ) : $d = $start->modify( '+' . $i . ' day' ); $on = in_array( (int) $d->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ); $all = true; ?>
			<div class="avd"<?php echo $on ? '' : ' style="opacity:.55"'; ?>><b><?php echo esc_html( Lejek_Team::DAYS[ (int) $d->format( 'N' ) ] . ' ' . $d->format( 'd.m' ) ); ?><?php echo $on ? '' : '<br><span class="muted">dzień wyłączony</span>'; ?></b><div class="slots">
			<?php
			for ( $t = $d->setTime( $f[0], $f[1] ); $t <= $d->setTime( $l[0], $l[1] ); $t = $t->modify( '+' . max( 15, (int) $s['step'] ) . ' minutes' ) ) {
				$ts      = $t->getTimestamp();
				$n       = Lejek_Team::taken( $ts, 0, $seats );
				$blocked = Lejek_Calendar::is_blocked( $ts, $blocks );
				$all     = $all && $blocked;
				$class   = $blocked ? 'blocked' : ( $n >= (int) $s['capacity'] ? 'full' : ( $n ? 'part' : 'free' ) );
				echo $post( array( 'act' => $blocked ? 'unblock' : 'block', 'ts' => $ts ), esc_html( wp_date( 'G:i', $ts, $tz ) ) . ( $n ? ' · ' . (int) $n . '/' . (int) $s['capacity'] : '' ), $class ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo $post( array( 'act' => $all ? 'unblock_day' : 'block_day', 'date' => $d->format( 'Y-m-d' ) ), $all ? 'Odblokuj dzień' : 'Zablokuj cały dzień' ); // phpcs:ignore WordPress.Security.EscapeOutput
			?>
			</div></div>
		<?php endfor; ?>
		</details>

		<h2>Zajęty czas (np. dentysta)</h2>
		<div class="card"><form method="post" action="<?php echo esc_url( $base ); ?>" class="grid2">
			<?php echo self::hidden( array( 'act' => 'busy' ) + $keep ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<label>Dzień<input type="date" name="date" required></label>
			<label>Od (ET)<input type="time" name="from" required></label>
			<label>Do (ET)<input type="time" name="to" required></label>
			<label>Notatka<input type="text" name="note" placeholder="np. dentysta" maxlength="80"></label>
			<label>&nbsp;<button type="submit">Zapisz</button></label>
		</form>
		<?php
		$custom = array_filter(
			$blocks,
			function ( $b ) {
				return '' !== (string) $b['note'] && (int) $b['to'] > time();
			}
		);
		?>
		<?php if ( $custom ) : ?><table><?php foreach ( $custom as $b ) : ?>
			<tr><td><?php echo esc_html( wp_date( 'D d.m G:i', (int) $b['from'], $tz ) . ' – ' . wp_date( 'D d.m G:i', (int) $b['to'], $tz ) ); ?> ET</td><td><?php echo esc_html( $b['note'] ); ?></td><td><?php echo $post( array( 'act' => 'remove', 'id' => $b['id'] ), 'Usuń', 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<?php endforeach; ?></table><?php endif; ?>
		</div>
		<?php
	}
}
