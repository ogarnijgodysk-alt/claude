<?php
defined( 'ABSPATH' ) || exit;

/**
 * Szyfruje klucze Stripe zapisywane w bazie danych (AES-256-CBC + HMAC-SHA256, najpierw szyfrowanie, potem podpis).
 * Klucze szyfrujące pochodzą z „soli” WordPressa. Gdy są zdefiniowane w wp-config.php (standard), sam zrzut bazy
 * nie wystarczy, żeby odczytać klucze Stripe. Gdy ich tam nie ma, WordPress trzyma je w bazie – Ustawienia
 * Lejka ostrzegają wtedy i proponują klucze w wp-config.php.
 */
class Lejek_Crypto {

	/** Format v1 (do wersji 0.2): jeden klucz do szyfrowania i podpisu – tylko do odczytu starych wpisów. */
	private static function key_v1() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|lejek', true );
	}

	/** Format v2: osobne klucze do szyfrowania i do podpisu. */
	private static function keys_v2() {
		$base = wp_salt( 'auth' );
		return array( hash( 'sha256', $base . '|lejek-enc', true ), hash( 'sha256', $base . '|lejek-mac', true ) );
	}

	public static function available() {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' );
	}

	/** Czy wp-config.php ma własne klucze bezpieczeństwa (inaczej WordPress trzyma je w bazie). */
	public static function salts_in_config() {
		foreach ( array( 'AUTH_KEY', 'AUTH_SALT' ) as $c ) {
			if ( ! defined( $c ) || strlen( (string) constant( $c ) ) < 32 || 'put your unique phrase here' === constant( $c ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @return string Zaszyfrowany tekst albo '' (pusty tekst lub serwer bez OpenSSL – wtedy nic nie zapisujemy).
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || ! self::available() ) {
			return '';
		}
		list( $ek, $mk ) = self::keys_v2();
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( $plain, 'aes-256-cbc', $ek, OPENSSL_RAW_DATA, $iv );
		$mac = hash_hmac( 'sha256', 'v2' . $iv . $enc, $mk, true );
		return 'v2:' . base64_encode( $iv . $mac . $enc );
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored || ! self::available() ) {
			return '';
		}
		$version = substr( $stored, 0, 3 );
		if ( 'v1:' !== $version && 'v2:' !== $version ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true );
		if ( false === $raw || strlen( $raw ) < 49 ) {
			return '';
		}
		$iv  = substr( $raw, 0, 16 );
		$mac = substr( $raw, 16, 32 );
		$enc = substr( $raw, 48 );
		if ( 'v2:' === $version ) {
			list( $ek, $mk ) = self::keys_v2();
			$expected        = hash_hmac( 'sha256', 'v2' . $iv . $enc, $mk, true );
		} else {
			$ek       = self::key_v1();
			$expected = hash_hmac( 'sha256', $iv . $enc, $ek, true );
		}
		if ( ! hash_equals( $expected, $mac ) ) {
			return '';
		}
		$plain = openssl_decrypt( $enc, 'aes-256-cbc', $ek, OPENSSL_RAW_DATA, $iv );
		return false === $plain ? '' : $plain;
	}
}
