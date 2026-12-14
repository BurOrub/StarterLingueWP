<?php
/**
 * Lingue disponibili, impostazioni e lingua corrente.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Lingue che si possono accendere: codice (usato negli indirizzi) => locale di WordPress, nome, nome in italiano. */
function starter_lingue_catalog() {
	return apply_filters(
		'starter_lingue_catalog',
		array(
			'it' => array( 'it_IT', 'Italiano', 'Italiano' ),
			'en' => array( 'en_US', 'English', 'Inglese' ),
			'fr' => array( 'fr_FR', 'Français', 'Francese' ),
			'de' => array( 'de_DE', 'Deutsch', 'Tedesco' ),
			'es' => array( 'es_ES', 'Español', 'Spagnolo' ),
			'pt' => array( 'pt_PT', 'Português', 'Portoghese' ),
			'nl' => array( 'nl_NL', 'Nederlands', 'Olandese' ),
			'pl' => array( 'pl_PL', 'Polski', 'Polacco' ),
			'ro' => array( 'ro_RO', 'Română', 'Rumeno' ),
			'ru' => array( 'ru_RU', 'Русский', 'Russo' ),
			'uk' => array( 'uk', 'Українська', 'Ucraino' ),
			'cs' => array( 'cs_CZ', 'Čeština', 'Ceco' ),
			'sv' => array( 'sv_SE', 'Svenska', 'Svedese' ),
			'da' => array( 'da_DK', 'Dansk', 'Danese' ),
			'zh' => array( 'zh_CN', '中文', 'Cinese' ),
			'ja' => array( 'ja', '日本語', 'Giapponese' ),
			'ar' => array( 'ar', 'العربية', 'Arabo' ),
		)
	);
}

/* Impostazioni salvate (opzione "starter_lingue", non legata al tema). */
function starter_lingue_setting( $key ) {
	$saved    = get_option( 'starter_lingue', array() );
	$defaults = array(
		'languages' => '',     // Codici delle altre lingue, separati da virgola.
		'switcher'  => 'page', // Selettore: 'page' = stessa pagina tradotta, 'home' = home della lingua.
		'browser'   => false,  // Prima visita: si propone la lingua del browser.
	);

	return is_array( $saved ) && isset( $saved[ $key ] ) ? $saved[ $key ] : $defaults[ $key ];
}

/* Lingua principale = quella del sito (Impostazioni → Generali). */
function starter_lingue_default() {
	static $default = null;

	if ( null === $default ) {
		$code    = substr( (string) get_option( 'WPLANG', '' ), 0, 2 );
		$default = '' === $code ? 'en' : $code;
	}

	return $default;
}

/* Altre lingue accese. */
function starter_lingue_others() {
	$codes = array_filter( array_map( 'trim', explode( ',', (string) starter_lingue_setting( 'languages' ) ) ) );

	return array_values( array_diff( array_intersect( $codes, array_keys( starter_lingue_catalog() ) ), array( starter_lingue_default() ) ) );
}

/* Tutte le lingue del sito, la principale per prima. */
function starter_lingue_all() {
	return array_merge( array( starter_lingue_default() ), starter_lingue_others() );
}

function starter_lingue_enabled() {
	return (bool) starter_lingue_others();
}

/* Nome di una lingua: 'native' = nella lingua stessa, 'it' = in italiano (per il pannello). */
function starter_lingue_name( $code, $form = 'it' ) {
	$catalog = starter_lingue_catalog();

	return isset( $catalog[ $code ] ) ? $catalog[ $code ][ 'native' === $form ? 1 : 2 ] : strtoupper( $code );
}

function starter_lingue_locale( $code ) {
	$catalog = starter_lingue_catalog();

	return isset( $catalog[ $code ] ) ? $catalog[ $code ][0] : '';
}

/* Lingua corrente; con un argomento la imposta. */
function starter_lingue_current( $set = null ) {
	static $current = null;

	if ( null !== $set ) {
		$current = $set;
	}

	return null === $current ? starter_lingue_default() : $current;
}

/* Vero se si sta mostrando il sito in una lingua diversa dalla principale. */
function starter_lingue_is_foreign() {
	return starter_lingue_current() !== starter_lingue_default();
}

/* Esegue una funzione con un'altra lingua corrente e poi rimette quella di prima. */
function starter_lingue_with( $lang, callable $callback ) {
	$before = starter_lingue_current();
	starter_lingue_current( $lang );

	try {
		return $callback();
	} finally {
		starter_lingue_current( $before );
	}
}

/* Tipi di contenuto che si possono tradurre. */
function starter_lingue_types() {
	return (array) apply_filters( 'starter_lingue_types', array( 'page', 'post', 'portfolio', 'immobile', 'product' ) );
}

/* Tipi di contenuto che nelle altre lingue si vedono solo se tradotti. */
function starter_lingue_content_types() {
	return starter_lingue_types();
}

/* Campi extra che una traduzione può avere diversi dall'originale; se vuoti vale l'originale. */
function starter_lingue_meta_keys() {
	return (array) apply_filters( 'starter_lingue_meta_keys', array( 'starter_eyebrow', '_thumbnail_id' ) );
}

/* Bandierina in SVG (le emoji delle bandiere su Windows non si vedono). */
function starter_lingue_flag( $code ) {
	$h = static function ( ...$c ) { // Bande orizzontali.
		$out  = '';
		$step = 16 / count( $c );
		foreach ( $c as $i => $color ) {
			$out .= sprintf( '<path fill="%s" d="M0 %.3Fh24v%.3FH0z"/>', $color, $i * $step, $step );
		}
		return $out;
	};
	$v = static function ( ...$c ) { // Bande verticali.
		$out = '';
		foreach ( $c as $i => $color ) {
			$out .= sprintf( '<path fill="%s" d="M%d 0h8v16H%dz"/>', $color, $i * 8, $i * 8 );
		}
		return $out;
	};

	$flags = array(
		'it' => $v( '#009246', '#fff', '#ce2b37' ),
		'fr' => $v( '#002395', '#fff', '#ed2939' ),
		'ro' => $v( '#002b7f', '#fcd116', '#ce1126' ),
		'de' => $h( '#000', '#d00', '#ffce00' ),
		'nl' => $h( '#ae1c28', '#fff', '#21468b' ),
		'ru' => $h( '#fff', '#0039a6', '#d52b1e' ),
		'pl' => $h( '#fff', '#dc143c' ),
		'uk' => $h( '#0057b7', '#ffd700' ),
		'es' => '<path fill="#aa151b" d="M0 0h24v16H0z"/><path fill="#f1bf00" d="M0 4h24v8H0z"/>',
		'pt' => '<path fill="#f00" d="M0 0h24v16H0z"/><path fill="#060" d="M0 0h9.6v16H0z"/><circle cx="9.6" cy="8" r="3" fill="#ff0"/><circle cx="9.6" cy="8" r="1.6" fill="#f00"/>',
		'cs' => '<path fill="#d7141a" d="M0 0h24v16H0z"/><path fill="#fff" d="M0 0h24v8H0z"/><path fill="#11457e" d="M0 0l12 8L0 16z"/>',
		'sv' => '<path fill="#006aa7" d="M0 0h24v16H0z"/><path fill="#fecc00" d="M7 0h3v16H7zM0 6.5h24v3H0z"/>',
		'da' => '<path fill="#c8102e" d="M0 0h24v16H0z"/><path fill="#fff" d="M7 0h2.4v16H7zM0 6.8h24v2.4H0z"/>',
		'zh' => '<path fill="#ee1c25" d="M0 0h24v16H0z"/><path fill="#ff0" d="M4.00 1.60L4.54 3.26L6.28 3.26L4.87 4.28L5.41 5.94L4.00 4.92L2.59 5.94L3.13 4.28L1.72 3.26L3.46 3.26zM7.31 2.01L7.70 1.57L7.40 1.07L7.93 1.30L8.31 0.86L8.26 1.44L8.80 1.67L8.23 1.80L8.18 2.38L7.88 1.88zM8.81 3.31L9.33 3.06L9.25 2.48L9.65 2.90L10.17 2.64L9.90 3.16L10.31 3.57L9.73 3.47L9.46 3.99L9.38 3.41zM8.83 5.38L9.41 5.36L9.57 4.80L9.77 5.35L10.35 5.33L9.89 5.68L10.09 6.23L9.61 5.91L9.15 6.26L9.31 5.70zM7.38 6.70L7.92 6.91L8.28 6.45L8.26 7.03L8.80 7.24L8.24 7.39L8.21 7.97L7.89 7.49L7.33 7.64L7.69 7.19z"/>',
		'ja' => '<path fill="#fff" d="M0 0h24v16H0z"/><circle cx="12" cy="8" r="4.8" fill="#bc002d"/>',
		'ar' => $h( '#000', '#fff', '#149954' ) . '<path fill="#e4312b" d="M0 0l8 8-8 8z"/>', // Palestina.
		'en' => '<path fill="#012169" d="M0 0h24v16H0z"/><path stroke="#fff" stroke-width="3.2" d="M0 0l24 16M24 0L0 16"/><path stroke="#c8102e" stroke-width="1.4" d="M0 0l24 16M24 0L0 16"/><path fill="#fff" d="M9.3 0h5.4v16H9.3zM0 5.3h24v5.4H0z"/><path fill="#c8102e" d="M10.4 0h3.2v16h-3.2zM0 6.4h24v3.2H0z"/>',
	);

	if ( ! isset( $flags[ $code ] ) ) {
		return '<span class="starter-flag starter-flag--code">' . esc_html( strtoupper( $code ) ) . '</span>';
	}

	return '<svg class="starter-flag" viewBox="0 0 24 16" width="21" height="14" aria-hidden="true" focusable="false">' . $flags[ $code ] . '</svg>';
}
