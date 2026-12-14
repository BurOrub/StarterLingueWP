<?php
/**
 * Contact Form 7: un solo modulo per tutte le lingue. Etichette, segnaposto, scelte e messaggi si traducono in Aspetto → Testi tradotti;
 * l'email che arriva al sito resta nella lingua principale (anche le scelte fatte, grazie a "Tradotto|Originale").
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Passa ogni testo visibile di un modulo a $callback( testo, tipo ) e rimette quello che ritorna. Tipi: 'html' (testo tra i campi, con
 * link e grassetti), 'field' (segnaposto, pulsante), 'choice' (opzione di una scelta).
 */
function starter_lingue_form_walk( $form, callable $callback ) {
	$pieces = preg_split(
		'#(<!--.*?-->|<(?:style|script)\b.*?</(?:style|script)>|\[[^\[\]]*\]|<(?!/?(?:a|b|strong|i|em|u|small|br)\b)[^>]*>)#is',
		(string) $form,
		-1,
		PREG_SPLIT_DELIM_CAPTURE
	);

	foreach ( $pieces as $i => $piece ) {
		if ( 0 === $i % 2 ) {
			if ( preg_match( '/\p{L}/u', wp_strip_all_tags( $piece ) ) ) {
				$text         = trim( $piece );
				$pieces[ $i ] = str_replace( $text, $callback( $text, 'html' ), $piece );
			}
			continue;
		}

		if ( ! preg_match( '/^\[(text|email|url|tel|textarea|number|range|date|select|checkbox|radio|submit)\*?\s/', $piece, $m ) ) {
			continue; // Campi nascosti, quiz, consenso…: i loro valori non si vedono o non vanno toccati.
		}

		$choice       = in_array( $m[1], array( 'select', 'checkbox', 'radio' ), true );
		$pieces[ $i ] = preg_replace_callback(
			'/"[^"]*"|\'[^\']*\'/',
			static function ( $q ) use ( $callback, $choice ) {
				list( $text, $value ) = array_pad( explode( '|', substr( $q[0], 1, -1 ), 2 ), 2, null );

				if ( ! $choice && null !== $value ) {
					$text  = substr( $q[0], 1, -1 );
					$value = null;
				}

				if ( ! preg_match( '/\p{L}/u', $text ) ) {
					return $q[0];
				}

				$new = $callback( $text, $choice ? 'choice' : 'field' );

				if ( $new === $text ) {
					return $q[0];
				}

				$new = strtr( $new, array( '"' => '”', '[' => '(', ']' => ')' ) + ( $choice ? array( '|' => '/' ) : array() ) ); // Caratteri che romperebbero il campo.

				return '"' . $new . ( $choice ? '|' . ( null === $value ? $text : $value ) : '' ) . '"';
			},
			$piece
		);
	}

	return implode( '', $pieces );
}

/* Nome nella memoria: lo stesso testo in più moduli si traduce una volta sola. */
function starter_lingue_form_text( $text ) {
	$new = starter_lingue_text( 'modulo_' . md5( starter_lingue_text_norm( $text ) ), $text );

	return null !== $new ? $new : translate( $text, 'slug-theme' ); // phpcs:ignore WordPress.WP.I18n
}

add_filter(
	'wpcf7_contact_form_properties',
	static function ( $properties, $contact_form ) {
		if ( ! starter_lingue_is_foreign() || is_admin() ) {
			return $properties;
		}

		$properties['form'] = starter_lingue_form_walk( $properties['form'], 'starter_lingue_form_text' );

		// Messaggi: la traduzione scritta, altrimenti quella di Contact Form 7 in questa lingua.
		$defaults = wpcf7_messages();

		foreach ( (array) $properties['messages'] as $key => $message ) {
			$own = starter_lingue_text( 'modulo_' . md5( starter_lingue_text_norm( $message ) ), $message );

			$properties['messages'][ $key ] = null !== $own ? $own : ( isset( $defaults[ $key ]['default'] ) ? $defaults[ $key ]['default'] : $message );
		}

		// Seconda email (la ricevuta per chi scrive).
		foreach ( ! empty( $properties['mail_2']['active'] ) ? array( 'subject', 'body' ) : array() as $key ) {
			$properties['mail_2'][ $key ] = starter_lingue_form_text( $properties['mail_2'][ $key ] );
		}

		$contact_form->set_locale( starter_lingue_locale( starter_lingue_current() ) );

		return $properties;
	},
	20,
	2
);

/* Link dentro il modulo (es. la privacy del consenso). */
add_filter( 'wpcf7_form_elements', 'starter_lingue_localize_links', 20 );

/* Invio e controlli dei campi: passano da /en/wp-json/…, così le risposte sono nella lingua della pagina (vedi starter_lingue_detect()). */
add_action(
	'wpcf7_enqueue_scripts',
	static function () {
		if ( starter_lingue_is_foreign() ) {
			$root = untrailingslashit( get_option( 'home' ) ) . '/' . starter_lingue_current() . '/' . rest_get_url_prefix() . '/';

			if ( get_option( 'permalink_structure' ) ) {
				wp_add_inline_script( 'contact-form-7', 'wpcf7.api.root = ' . wp_json_encode( esc_url_raw( $root ) ) . ';', 'before' );
			}
		}
	}
);

/* ------------------------------------------------------------------ Elenco dei testi */

add_filter(
	'starter_lingue_text_groups',
	static function ( $groups, $lang ) {
		if ( ! function_exists( 'wpcf7_messages' ) ) {
			return $groups;
		}

		// I moduli si leggono nella lingua principale: i testi da tradurre sono quelli originali.
		$forms    = WPCF7_ContactForm::find( array( 'posts_per_page' => 50 ) );
		$ready    = array_column( starter_lingue_fixed_list( $lang ), 'default', 'source' );
		$defaults = wpcf7_switch_locale( starter_lingue_locale( $lang ), 'wpcf7_messages' );
		$list     = array();
		$messages = array();

		foreach ( $forms as $form ) {
			$add = static function ( $text, $label, $default = '' ) use ( &$list, $form ) {
				$source = starter_lingue_text_norm( $text );
				$name   = 'modulo_' . md5( $source );

				if ( isset( $list[ $name ] ) || ! preg_match( '/\p{L}/u', $source ) ) {
					return;
				}

				$list[ $name ] = array(
					'label'   => $form->title() . ( '' !== $label ? ' → ' . $label : '' ),
					'source'  => $source,
					'default' => $default,
				);
			};

			starter_lingue_form_walk(
				$form->prop( 'form' ),
				static function ( $text ) use ( $add, $ready ) {
					$add( $text, '', isset( $ready[ $text ] ) ? $ready[ $text ] : '' );

					return $text;
				}
			);

			$mail = $form->prop( 'mail_2' );

			if ( ! empty( $mail['active'] ) ) {
				$add( $mail['subject'], __( 'ricevuta, oggetto', 'starter-lingue' ) );
				$add( $mail['body'], __( 'ricevuta, testo', 'starter-lingue' ) );
			}

			foreach ( (array) $form->prop( 'messages' ) as $key => $message ) {
				$messages[ 'modulo_' . md5( starter_lingue_text_norm( $message ) ) ] = array(
					'label'   => __( 'Messaggi', 'starter-lingue' ),
					'source'  => starter_lingue_text_norm( $message ),
					'default' => isset( $defaults[ $key ]['default'] ) ? $defaults[ $key ]['default'] : '',
				);
			}
		}

		$groups['moduli'] = array( __( 'Moduli di contatto', 'starter-lingue' ), $list + $messages );

		return $groups;
	},
	10,
	2
);
