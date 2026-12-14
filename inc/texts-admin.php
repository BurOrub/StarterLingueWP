<?php
/**
 * Aspetto → Testi tradotti: tutti i testi che non stanno in una pagina, originale a sinistra e traduzione a destra.
 * Si salvano solo i campi cambiati, in un unico valore: così anche centinaia di testi non superano il limite di campi del server.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_TEXTS_PAGE = 'starter-lingue-testi';

add_action(
	'admin_menu',
	static function () {
		add_theme_page( __( 'Testi tradotti', 'starter-lingue' ), __( 'Testi tradotti', 'starter-lingue' ), 'edit_theme_options', STARTER_LINGUE_TEXTS_PAGE, 'starter_lingue_texts_page' );
	}
);

/* Traduzione salvata di una riga e il suo stato: 'ok', 'outdated' (l'originale è cambiato), 'ready' (c'è quella pronta) o 'missing'. */
function starter_lingue_text_state( $name, $text, $lang ) {
	if ( isset( $text['image'] ) ) {
		update_meta_cache( 'post', $text['image'] );
		$values = array();
		$old    = false;

		foreach ( $text['image'] as $id ) {
			$values[] = (string) get_post_meta( $id, starter_lingue_image_key( $text['part'], $lang ), true );
			$old      = $old || starter_lingue_image_outdated( $id, $text['part'], $lang );
		}

		$filled = array_values( array_filter( $values, 'strlen' ) );

		return array( $filled ? $filled[0] : '', ! $filled ? 'missing' : ( ! $old && count( $filled ) === count( $values ) ? 'ok' : 'outdated' ) );
	}

	$texts = starter_lingue_texts( $lang );

	if ( 0 === strpos( $name, 'fisso_' ) ) {
		return isset( $texts[ $name ] ) ? array( $texts[ $name ][1], 'ok' ) : array( '', '' !== $text['default'] ? 'ready' : 'missing' );
	}

	$value = starter_lingue_text( $name, $text['source'], $lang );

	if ( null === $value ) {
		return array( '', '' !== $text['default'] ? 'ready' : 'missing' );
	}

	$fresh = in_array( array( $text['source'], $value ), array_map( 'array_values', $texts ), true );

	return array( $value, $fresh ? 'ok' : 'outdated' );
}

/* Immagini con testi da tradurre o aggiornare: id => array( stato, nomi dei campi, primo campo ). $groups: elenco di starter_lingue_text_groups(). */
function starter_lingue_images_todo( $groups, $lang ) {
	$parts = starter_lingue_image_parts();
	$todo  = array();

	foreach ( $groups as $group ) {
		foreach ( $group[1] as $name => $text ) {
			foreach ( isset( $text['image'] ) ? $text['image'] : array() as $id ) {
				list( , $state ) = starter_lingue_text_state( $name, array( 'image' => array( $id ) ) + $text, $lang );

				if ( 'ok' === $state ) {
					continue;
				}

				$todo[ $id ]      = isset( $todo[ $id ] ) ? $todo[ $id ] : array( $state, array(), $text['part'] );
				$todo[ $id ][0]   = 'missing' === $state ? $state : $todo[ $id ][0];
				$todo[ $id ][1][] = $parts[ $text['part'] ][0];
			}
		}
	}

	return $todo;
}

/* Gruppo "Immagini": solo l'elenco di quelle da tradurre; ogni riga apre l'immagine nella Libreria media, dove si scrivono le traduzioni. */
function starter_lingue_images_group( $groups, $lang, $labels ) {
	$todo = starter_lingue_images_todo( $groups, $lang );
	$rows = '';

	_prime_post_caches( array_keys( $todo ), false, true );

	foreach ( $todo as $id => $item ) {
		$rows .= sprintf(
			'<a class="starter-testi__row is-image" data-stato="%1$s" href="%2$s" target="_blank">%3$s<span><strong>%4$s</strong><small>%5$s</small></span><small class="is-%1$s">%6$s</small></a>',
			esc_attr( $item[0] ),
			esc_url( get_edit_post_link( $id, 'raw' ) . '#attachments-' . $id . '-starter_' . $item[2] . '_' . $lang ),
			wp_get_attachment_image( $id, array( 60, 60 ), false, array( 'alt' => '', 'loading' => 'lazy' ) ),
			esc_html( get_the_title( $id ) ),
			esc_html( implode( ', ', $item[1] ) ),
			esc_html( $labels[ $item[0] ] )
		);
	}

	if ( '' !== $rows ) {
		printf(
			'<details class="starter-testi__group" id="gruppo-immagini"><summary><h2>%1$s</h2><span class="is-todo">%2$s</span></summary><div>%3$s</div></details>',
			esc_html__( 'Immagini (si traducono nei Media)', 'starter-lingue' ),
			/* translators: %d: quante immagini. */
			esc_html( sprintf( _n( '%d da tradurre', '%d da tradurre', count( $todo ), 'starter-lingue' ), count( $todo ) ) ),
			$rows // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}
}

function starter_lingue_texts_page() {
	$others = starter_lingue_others();
	$lang   = isset( $_GET['lingua'] ) && in_array( $_GET['lingua'], $others, true ) ? sanitize_key( $_GET['lingua'] ) : $others[0]; // phpcs:ignore WordPress.Security
	$base   = admin_url( 'themes.php?page=' . STARTER_LINGUE_TEXTS_PAGE );
	$labels = array(
		'missing'  => __( 'Da tradurre', 'starter-lingue' ),
		'outdated' => __( 'Da aggiornare', 'starter-lingue' ),
		'ready'    => __( 'Già pronta', 'starter-lingue' ),
		'ok'       => __( 'Tradotto', 'starter-lingue' ),
	);
	$saved  = starter_lingue_texts( $lang );

	echo '<div class="wrap starter-testi"><h1>' . esc_html__( 'Testi tradotti', 'starter-lingue' ) . '</h1>';

	if ( isset( $_GET['salvati'] ) ) { // phpcs:ignore WordPress.Security
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Traduzioni salvate.', 'starter-lingue' ) . '</p></div>';
	}

	echo '<nav class="nav-tab-wrapper">';

	foreach ( $others as $code ) {
		printf(
			'<a class="nav-tab%1$s" href="%2$s"%3$s>%4$s %5$s</a>',
			$code === $lang ? ' nav-tab-active' : '',
			esc_url( add_query_arg( 'lingua', $code, $base ) ),
			$code === $lang ? ' aria-current="page"' : '',
			starter_lingue_flag( $code ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( starter_lingue_name( $code ) )
		);
	}

	echo '</nav>';
	printf(
		'<div class="starter-testi__tools"><label><span class="screen-reader-text">%1$s</span><input type="search" id="starter-testi-cerca" placeholder="%1$s"></label><label><input type="checkbox" id="starter-testi-mancanti"> %2$s</label></div>',
		esc_attr__( 'Cerca un testo', 'starter-lingue' ),
		esc_html__( 'Solo quelli da tradurre o aggiornare', 'starter-lingue' )
	);
	printf( '<form method="post" action="%s" id="starter-testi-form">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'starter_lingue_testi' );
	printf( '<input type="hidden" name="action" value="starter_lingue_testi"><input type="hidden" name="lingua" value="%s"><input type="hidden" name="testi" value="">', esc_attr( $lang ) );

	$groups = starter_lingue_text_groups( $lang );

	foreach ( $groups as $id => $group ) {
		// I testi delle immagini si traducono dalla Libreria media: qui solo l'elenco (in fondo), ma restano nel file CSV di Esporta / Importa.
		if ( ! $group[1] || isset( reset( $group[1] )['image'] ) ) {
			continue;
		}

		$rows = '';
		$todo = 0;

		foreach ( $group[1] as $name => $text ) {
			list( $value, $state ) = starter_lingue_text_state( $name, $text, $lang );

			$value = 'ready' === $state ? $text['default'] : $value; // Traduzione pronta: si vede e si corregge da lì; si salva solo se la si cambia.
			$todo += in_array( $state, array( 'missing', 'outdated' ), true ) ? 1 : 0;
			$long   = strlen( $text['source'] ) > 70 || false !== strpos( $text['source'], "\n" );
			$field  = 'testo-' . $name;
			$common = sprintf( 'id="%1$s" data-nome="%2$s" lang="%3$s" placeholder="%4$s"', esc_attr( $field ), esc_attr( $name ), esc_attr( $lang ), esc_attr( $text['default'] ) );
			$before = 'outdated' === $state && isset( $saved[ $name ] ) ? $saved[ $name ][0] : '';
			$rows  .= sprintf(
				'<div class="starter-testi__row" data-stato="%1$s"><label for="%2$s">%3$s<span>%4$s</span></label>%5$s<small class="is-%1$s">%6$s</small></div>',
				esc_attr( $state ),
				esc_attr( $field ),
				'' !== $text['label'] ? '<small>' . esc_html( $text['label'] ) . '</small>' : '',
				nl2br( esc_html( $text['source'] ) ) . ( '' !== $before ? '<del>' . nl2br( esc_html( $before ) ) . '</del>' : '' ),
				$long ? '<textarea rows="' . min( 8, max( 2, substr_count( $text['source'], "\n" ) + 1 ) ) . '" ' . $common . '>' . esc_textarea( $value ) . '</textarea>' : '<input type="text" ' . $common . ' value="' . esc_attr( $value ) . '">',
				esc_html( $labels[ $state ] ) . ( 'outdated' === $state ? '<button type="button" class="button-link" data-conferma>' . esc_html__( 'Va bene così', 'starter-lingue' ) . '</button>' : '' )
			);
		}

		printf(
			'<details class="starter-testi__group" id="gruppo-%1$s"><summary><h2>%2$s</h2><span%3$s>%4$s</span></summary><div>%5$s</div></details>',
			esc_attr( $id ),
			esc_html( $group[0] ),
			$todo ? ' class="is-todo"' : '',
			/* translators: %d: quanti testi. */
			$todo ? esc_html( sprintf( _n( '%d da tradurre', '%d da tradurre', $todo, 'starter-lingue' ), $todo ) ) : esc_html__( 'Completo', 'starter-lingue' ),
			$rows // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	starter_lingue_images_group( $groups, $lang, $labels );

	echo '<p class="starter-testi__save"><button type="submit" class="button button-primary">' . esc_html__( 'Salva le traduzioni', 'starter-lingue' ) . '</button></p></form></div>';
}

/* Salvataggio: arrivano solo i testi cambiati. Un campo svuotato torna alla traduzione pronta (se c'è) o all'originale. */
add_action(
	'admin_post_starter_lingue_testi',
	static function () {
		check_admin_referer( 'starter_lingue_testi' );

		$lang = isset( $_POST['lingua'] ) ? sanitize_key( $_POST['lingua'] ) : '';

		if ( ! current_user_can( 'edit_theme_options' ) || ! in_array( $lang, starter_lingue_others(), true ) ) {
			wp_die( esc_html__( 'Non puoi modificare questi testi.', 'starter-lingue' ), 403 );
		}

		$changes = isset( $_POST['testi'] ) ? json_decode( wp_unslash( $_POST['testi'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		starter_lingue_save_texts( $lang, is_array( $changes ) ? $changes : array() );

		wp_safe_redirect( add_query_arg( array( 'lingua' => $lang, 'salvati' => 1 ), admin_url( 'themes.php?page=' . STARTER_LINGUE_TEXTS_PAGE ) ) );
		exit;
	}
);

/* $changes: nome => traduzione. Si accettano solo i nomi che esistono davvero nell'elenco. */
function starter_lingue_save_texts( $lang, array $changes ) {
	$texts = starter_lingue_texts( $lang );
	$known = array();

	foreach ( starter_lingue_text_groups( $lang ) as $group ) {
		$known += $group[1];
	}

	foreach ( array_intersect_key( $changes, $known ) as $name => $value ) {
		$value = is_string( $value ) ? starter_lingue_text_norm( current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value ) ) : '';

		if ( isset( $known[ $name ]['image'] ) ) {
			foreach ( $known[ $name ]['image'] as $id ) {
				starter_lingue_set_image_text( $id, $known[ $name ]['part'], $lang, $value );
			}
		} elseif ( '' === $value ) {
			unset( $texts[ $name ] );
		} else {
			$texts[ $name ] = array( $known[ $name ]['source'], $value );
		}
	}

	starter_lingue_texts( $lang, $texts );
	do_action( 'starter_lingue_texts_saved', $lang, array_keys( array_intersect_key( $changes, $known ) ) );
	do_action( 'litespeed_purge_all' ); // Header, footer e menu sono in ogni pagina.
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'appearance_page_' . STARTER_LINGUE_TEXTS_PAGE !== $hook ) {
			return;
		}

		wp_enqueue_style( 'starter-lingue', STARTER_LINGUE_URL . 'assets/admin.css', array( 'dashicons' ), (string) filemtime( STARTER_LINGUE_DIR . 'assets/admin.css' ) );
		wp_enqueue_script( 'starter-lingue-testi', STARTER_LINGUE_URL . 'assets/texts.js', array(), (string) filemtime( STARTER_LINGUE_DIR . 'assets/texts.js' ), true );
	}
);
