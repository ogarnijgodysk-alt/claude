<?php
/**
 * Ustawienia → Avatar Capture: połączenie z Dyskiem Google i czasy nagrań.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ampac_get_script_url() {
	return (string) get_option( 'ampac_script_url', '' );
}

function ampac_sanitize_script_url( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( ! preg_match( '#^https://script\.google\.com/(a/macros/[^/]+|macros)/s/[A-Za-z0-9_-]+/exec$#', $value ) ) {
		add_settings_error( 'ampac_script_url', 'ampac_bad_url', 'Adres skryptu musi wyglądać tak: https://script.google.com/macros/s/…/exec' );
		return ampac_get_script_url();
	}
	return esc_url_raw( $value );
}

function ampac_sanitize_seconds( $value ) {
	return max( 10, min( 900, absint( $value ) ) );
}

function ampac_get_orientation() {
	return 'landscape' === get_option( 'ampac_orientation', 'portrait' ) ? 'landscape' : 'portrait';
}

function ampac_sanitize_orientation( $value ) {
	return 'landscape' === $value ? 'landscape' : 'portrait';
}

function ampac_register_settings() {
	register_setting( 'ampac', 'ampac_script_url', array( 'type' => 'string', 'sanitize_callback' => 'ampac_sanitize_script_url', 'default' => '' ) );
	register_setting( 'ampac', 'ampac_min_sec', array( 'type' => 'integer', 'sanitize_callback' => 'ampac_sanitize_seconds', 'default' => 120 ) );
	register_setting( 'ampac', 'ampac_max_sec', array( 'type' => 'integer', 'sanitize_callback' => 'ampac_sanitize_seconds', 'default' => 600 ) );
	register_setting( 'ampac', 'ampac_webhook_url', array( 'type' => 'string', 'sanitize_callback' => 'ampac_sanitize_webhook_url', 'default' => '' ) );
	register_setting( 'ampac', 'ampac_orientation', array( 'type' => 'string', 'sanitize_callback' => 'ampac_sanitize_orientation', 'default' => 'portrait' ) );
}
add_action( 'admin_init', 'ampac_register_settings' );

function ampac_admin_menu() {
	add_options_page( 'Avatar Capture', 'Avatar Capture', 'manage_options', 'ampac', 'ampac_render_settings' );
}
add_action( 'admin_menu', 'ampac_admin_menu' );

function ampac_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$script_code = file_get_contents( AMPAC_DIR . 'apps-script/Code.gs' );
	$script_url  = ampac_get_script_url();
	?>
	<div class="wrap">
		<h1>Avatar Capture</h1>

		<h2>Linki</h2>
		<p>
			<?php foreach ( ampac_profiles() as $ampac_p => $ampac_label ) : ?>
				<b><?php echo esc_html( $ampac_label ); ?></b> – dla klientów: <a href="<?php echo esc_url( ampac_app_url( false, $ampac_p ) ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( ampac_app_url( false, $ampac_p ) ); ?></code></a>,
				tryb testowy: <a href="<?php echo esc_url( ampac_app_url( true, $ampac_p ) ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( ampac_app_url( true, $ampac_p ) ); ?></code></a><br>
			<?php endforeach; ?>
		</p>

		<h2>Link dla konkretnego klienta</h2>
		<p class="description">Identyfikator w linku sprawia, że nagranie i zdjęcia trafiają do jednego folderu klienta – także wtedy, gdy klient wpisze imię inaczej albo wróci później tylko ze zdjęciami. Link bez identyfikatora działa jak dotąd.</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ampac-lb-id">Identyfikator klienta</label></th>
				<td><input type="text" id="ampac-lb-id" class="regular-text code" maxlength="32" placeholder="np. K-014"> <span class="description">litery, cyfry, myślnik, podkreślenie; najlepiej numer z karty klienta</span></td>
			</tr>
			<tr>
				<th scope="row"><label for="ampac-lb-name">Imię i nazwisko</label></th>
				<td><input type="text" id="ampac-lb-name" class="regular-text" maxlength="80" placeholder="np. Mike Reynolds"> <span class="description">tak jak nazwa folderu w Client Uploads; klient nie musi wtedy nic wpisywać</span></td>
			</tr>
			<tr>
				<th scope="row"><label for="ampac-lb-profile">Ścieżka</label></th>
				<td>
					<select id="ampac-lb-profile">
						<?php foreach ( ampac_profiles() as $ampac_p => $ampac_label ) : ?>
							<option value="<?php echo esc_attr( $ampac_p ); ?>" data-record="<?php echo esc_url( ampac_app_url( false, $ampac_p ) ); ?>" data-photos="<?php echo esc_url( ampac_app_url( false, $ampac_p, true ) ); ?>"><?php echo esc_html( $ampac_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row">Nagranie + zdjęcia</th>
				<td><input type="text" id="ampac-lb-record" class="large-text code" readonly onclick="this.select()"></td>
			</tr>
			<tr>
				<th scope="row">Same zdjęcia</th>
				<td><input type="text" id="ampac-lb-photos" class="large-text code" readonly onclick="this.select()"></td>
			</tr>
		</table>

		<form method="post" action="options.php">
			<?php settings_fields( 'ampac' ); ?>

			<h2>Dysk Google</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ampac_script_url">Adres skryptu (…/exec)</label></th>
					<td>
						<input type="url" class="large-text code" id="ampac_script_url" name="ampac_script_url" value="<?php echo esc_attr( $script_url ); ?>" placeholder="https://script.google.com/macros/s/…/exec">
						<p>
							<button type="button" class="button" id="ampac-ping">Sprawdź połączenie</button>
							<span id="ampac-ping-result" style="margin-left:8px"></span>
						</p>
						<p class="description">Bez tego adresu nagrania nie trafią na Dysk – klient będzie mógł je tylko pobrać na telefon.</p>
					</td>
				</tr>
			</table>

			<h2>Powiadomienia (webhook)</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ampac_webhook_url">Adres webhooka</label></th>
					<td>
						<input type="url" class="large-text code" id="ampac_webhook_url" name="ampac_webhook_url" value="<?php echo esc_attr( ampac_get_webhook_url() ); ?>" placeholder="https://hook.eu2.make.com/…">
						<p>
							<button type="button" class="button" id="ampac-hook-test" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php?action=ampac_event' ) ); ?>">Wyślij zdarzenie testowe</button>
							<span id="ampac-hook-result" style="margin-left:8px"></span>
						</p>
						<p class="description">Gdy klient skończy nagranie albo zdjęcia, wtyczka wyśle tu zdarzenie (JSON): klient, ścieżka, co zostało wgrane, linki do folderów. Puste pole = nic nie jest wysyłane. Test wysyła na <b>zapisany</b> adres – najpierw kliknij „Zapisz”. Format: plik <code>WEBHOOK.md</code> we wtyczce.</p>
					</td>
				</tr>
			</table>

			<h2>Nagrywanie</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ampac_orientation">Orientacja nagrania</label></th>
					<td>
						<select id="ampac_orientation" name="ampac_orientation">
							<option value="portrait" <?php selected( ampac_get_orientation(), 'portrait' ); ?>>Pion 9:16 – zalecane pod Reels, TikTok, Shorts</option>
							<option value="landscape" <?php selected( ampac_get_orientation(), 'landscape' ); ?>>Poziom 16:9 – pod YouTube i stronę www</option>
						</select>
						<p class="description">Oba formaty są w porządku. W poziomie aplikacja pilnuje, żeby klient stał na środku – wtedy da się później przyciąć do pionu.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ampac_min_sec">Minimalna długość (s)</label></th>
					<td><input type="number" min="10" max="900" id="ampac_min_sec" name="ampac_min_sec" value="<?php echo esc_attr( get_option( 'ampac_min_sec', 120 ) ); ?>" class="small-text"> <span class="description">Jeśli pytania skończą się wcześniej, aplikacja dopyta o kolejne. Zalecane co najmniej 120 s.</span></td>
				</tr>
				<tr>
					<th scope="row"><label for="ampac_max_sec">Automatyczny stop (s)</label></th>
					<td><input type="number" min="10" max="900" id="ampac_max_sec" name="ampac_max_sec" value="<?php echo esc_attr( get_option( 'ampac_max_sec', 600 ) ); ?>" class="small-text"> <span class="description">Ujęcie kończy się samo po ostatnim pytaniu – to tylko bezpiecznik. Zalecane 600 s.</span></td>
				</tr>
			</table>
			<?php submit_button( 'Zapisz' ); ?>
		</form>

		<h2>Jak podłączyć Dysk Google (jednorazowo, ok. 3 minuty)</h2>
		<ol>
			<li>Na komputerze, zalogowany na konto Google, na którym mają być nagrania, otwórz <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener">script.google.com → Nowy projekt</a>.</li>
			<li>Usuń całą zawartość pliku <code>Kod.gs</code> i wklej kod z pola poniżej (przycisk „Kopiuj kod”). Zapisz (ikona dyskietki).</li>
			<li>Na pasku nad kodem wybierz funkcję <b>setup</b> i kliknij <b>Uruchom</b>. Przy zgodach Google kliknij <b>Zaawansowane → Przejdź do projektu</b> i <b>zaznacz wszystkie uprawnienia</b> (Dysk, poczta, połączenia zewnętrzne) → <b>Zezwól</b>. Bez dostępu do Dysku nagrania się nie zapiszą.</li>
			<li>Kliknij <b>Wdróż → Nowe wdrożenie</b>, przy „Wybierz typ” kliknij ikonę koła zębatego → <b>Aplikacja internetowa</b>.</li>
			<li>Ustaw: <b>Wykonaj jako: Ja</b> oraz <b>Kto ma dostęp: Każdy</b>. Kliknij <b>Wdróż</b>.</li>
			<li>Google poprosi o zgody: <b>Autoryzuj dostęp</b> → wybierz konto → przy „Google nie zweryfikował tej aplikacji” kliknij <b>Zaawansowane → Przejdź do projektu</b> → <b>Zezwól</b>. To Twój własny skrypt, więc to normalne.</li>
			<li>Skopiuj <b>Adres URL aplikacji internetowej</b> (kończy się na <code>/exec</code>), wklej go wyżej i kliknij <b>Zapisz</b>, potem <b>Sprawdź połączenie</b>.</li>
		</ol>
		<p>Nagrania trafią do folderu <b>Client Uploads → imię klienta</b> na tym Dysku: wideo i osobny dźwięk do <b>01_Clone</b>, zdjęcia klienta do <b>02_Photos</b>, spis odpowiedzi (<code>answers-*.json</code>) i formularz (<code>details *.txt</code>) do <b>03_Questionnaire</b>. Nagrania z trybu testowego trafiają do folderu z dopiskiem „(TEST)”. Po każdym nagraniu przyjdzie mail z linkiem.</p>
		<p><b>Aktualizacja skryptu:</b> jeśli wdrożyłeś już wcześniejszą wersję, wklej nowy kod, zapisz i kliknij <b>Wdróż → Zarządzaj wdrożeniami → ołówek → Wersja: Nowa wersja → Wdróż</b>. Adres /exec się nie zmienia. Wymagana wersja skryptu: <b>4</b> (zdjęcia i identyfikator klienta). Ze starszym skryptem nagrywanie działa jak dotąd, ale ekran zdjęć się nie pokaże.</p>
		<p><button type="button" class="button button-primary" id="ampac-copy">Kopiuj kod</button> <span id="ampac-copy-result" style="margin-left:8px"></span></p>
		<textarea id="ampac-code" class="large-text code" rows="16" readonly><?php echo esc_textarea( $script_code ); ?></textarea>
	</div>
	<script>
	(function () {
		var copyBtn = document.getElementById('ampac-copy');
		var code = document.getElementById('ampac-code');
		var copyOut = document.getElementById('ampac-copy-result');
		copyBtn.addEventListener('click', function () {
			function done() { copyOut.textContent = 'Skopiowano.'; }
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(code.value).then(done, function () { code.select(); document.execCommand('copy'); done(); });
			} else { code.select(); document.execCommand('copy'); done(); }
		});
		var lb = { id: document.getElementById('ampac-lb-id'), name: document.getElementById('ampac-lb-name'), profile: document.getElementById('ampac-lb-profile'), record: document.getElementById('ampac-lb-record'), photos: document.getElementById('ampac-lb-photos') };
	function buildLinks() {
		var opt = lb.profile.options[lb.profile.selectedIndex];
		var id = lb.id.value.trim().replace(/[^A-Za-z0-9_-]+/g, '-').slice(0, 32);
		var name = lb.name.value.replace(/\s+/g, ' ').trim();
		var q = [];
		if (id) q.push('c=' + encodeURIComponent(id));
		if (name) q.push('n=' + encodeURIComponent(name));
		function join(base) { return q.length ? base + (base.indexOf('?') >= 0 ? '&' : '?') + q.join('&') : base; }
		lb.record.value = join(opt.getAttribute('data-record'));
		lb.photos.value = join(opt.getAttribute('data-photos'));
	}
	[lb.id, lb.name, lb.profile].forEach(function (el) { el.addEventListener('input', buildLinks); el.addEventListener('change', buildLinks); });
	buildLinks();

	var hookBtn = document.getElementById('ampac-hook-test');
	var hookOut = document.getElementById('ampac-hook-result');
	hookBtn.addEventListener('click', function () {
		hookOut.textContent = 'Wysyłam…';
		var folder = 'https://drive.google.com/drive/folders/EXAMPLE';
		var sample = {
			event: 'test', test: true, photosChoice: 'photos_now', clientId: 'K-000', clientName: 'Test Client', folderName: 'Test Client', profile: 'real-estate',
			uploaded: {
				videos: [
					{ shot: 'Close-up', file: '1-close-up 2026-01-01 10-00.mp4', duration_sec: 300, link: 'https://drive.google.com/file/d/EXAMPLE1/view', check: 'Looks great!' },
					{ shot: 'Waist up', file: '2-waist-up 2026-01-01 10-00.mp4', duration_sec: 320, link: 'https://drive.google.com/file/d/EXAMPLE2/view', check: 'Looks great!' }
				],
				photos: { files: ['IMG_0001.HEIC', 'IMG_0002.jpg'] },
				details: 'saved'
			},
			links: { client_folder: folder, clone_folder: folder + '-01', photos_folder: folder + '-02', questionnaire_folder: folder + '-03' }
		};
		fetch(hookBtn.getAttribute('data-url'), { method: 'POST', credentials: 'same-origin', body: JSON.stringify(sample) })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (j && j.sent === false && j.ok) hookOut.textContent = 'Brak zapisanego adresu – wklej adres i kliknij „Zapisz”.';
				else if (j && j.ok) hookOut.textContent = '✓ Wysłano, odbiornik potwierdził.';
				else hookOut.textContent = 'Nie udało się: ' + ((j && j.error) || 'odbiornik nie potwierdził (sprawdź adres)') + '.';
			})
			.catch(function (e) { hookOut.textContent = 'Błąd: ' + e.message; });
	});

	var pingBtn = document.getElementById('ampac-ping');
		var pingOut = document.getElementById('ampac-ping-result');
		pingBtn.addEventListener('click', function () {
			var url = document.getElementById('ampac_script_url').value.trim();
			if (!url) { pingOut.textContent = 'Najpierw wklej adres skryptu.'; return; }
			pingOut.textContent = 'Sprawdzam…';
			fetch(url, { method: 'POST', body: JSON.stringify({ action: 'ping' }) })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (!j || !j.ok) { pingOut.textContent = 'Skrypt odpowiada, ale z błędem: ' + (j && j.error); return; }
					pingOut.textContent = j.version >= 4 ? '✓ Połączenie działa (wersja skryptu ' + j.version + ').' : '⚠ Połączenie działa, ale skrypt jest w starej wersji ' + j.version + ' – wklej nowy kod i wdróż nową wersję (instrukcja niżej).';
				})
				.catch(function (e) { pingOut.textContent = 'Brak połączenia: ' + e.message + '. Sprawdź adres i ustawienie „Kto ma dostęp: Każdy”.'; });
		});
	})();
	</script>
	<?php
}
