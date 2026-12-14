<?php
/**
 * Testi delle immagini nelle altre lingue: testo alternativo, titolo, didascalia e descrizione. L'immagine è la stessa; le traduzioni
 * stanno in campi dell'immagine ("_starter_alt_en"…) e si scrivono nella Libreria media oppure in Aspetto → Testi tradotti.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* I quattro testi di un'immagine, nell'ordine della Libreria media: nome => [etichetta, titolo del gruppo]. */
function starter_lingue_image_parts() {
	return array(
		'alt'         => array( __( 'Testo alternativo', 'starter-lingue' ), __( 'Immagini: testo alternativo', 'starter-lingue' ) ),
		'titolo'      => array( __( 'Titolo', 'starter-lingue' ), __( 'Immagini: titolo', 'starter-lingue' ) ),
		'didascalia'  => array( __( 'Didascalia', 'starter-lingue' ), __( 'Immagini: didascalia', 'starter-lingue' ) ),
		'descrizione' => array( __( 'Descrizione', 'starter-lingue' ), __( 'Immagini: descrizione', 'starter-lingue' ) ),
	);
}

function starter_lingue_image_key( $part, $lang ) {
	return '_starter_' . $part . '_' . $lang;
}

/* Testo originale di un'immagine. */
function starter_lingue_image_source( $id, $part ) {
	if ( 'alt' === $part ) {
		$text = starter_lingue_with(
			starter_lingue_default(),
			static function () use ( $id ) {
				return get_post_meta( $id, '_wp_attachment_image_alt', true );
			}
		);
	} else {
		$post = get_post( $id );
		$keys = array(
			'titolo'      => 'post_title',
			'didascalia'  => 'post_excerpt',
			'descrizione' => 'post_content',
		);
		$text = $post ? $post->{ $keys[ $part ] } : '';
	}

	return starter_lingue_text_norm( (string) $text );
}

/* Traduzione di un testo dell'immagine; '' se non c'è. Titolo o didascalia uguali al testo alternativo ne usano la traduzione. */
function starter_lingue_image_text( $id, $part, $lang ) {
	$own = (string) get_post_meta( $id, starter_lingue_image_key( $part, $lang ), true );

	if ( '' !== $own || 'alt' === $part ) {
		return $own;
	}

	$alt = (string) get_post_meta( $id, starter_lingue_image_key( 'alt', $lang ), true );

	return '' !== $alt && starter_lingue_image_source( $id, $part ) === starter_lingue_image_source( $id, 'alt' ) ? $alt : '';
}

/* L'originale è cambiato dopo la traduzione? */
function starter_lingue_image_outdated( $id, $part, $lang ) {
	$base = get_post_meta( $id, '_starter_immagine_base_' . $lang, true );

	return is_array( $base ) && isset( $base[ $part ] ) && md5( starter_lingue_image_source( $id, $part ) ) !== $base[ $part ];
}

function starter_lingue_set_image_text( $id, $part, $lang, $text ) {
	$text = in_array( $part, array( 'alt', 'titolo' ), true ) ? sanitize_text_field( $text ) : trim( current_user_can( 'unfiltered_html' ) ? $text : wp_kses_post( $text ) );
	$base = get_post_meta( $id, '_starter_immagine_base_' . $lang, true );
	$base = is_array( $base ) ? $base : array();

	if ( '' === $text ) {
		delete_post_meta( $id, starter_lingue_image_key( $part, $lang ) );
		unset( $base[ $part ] );
	} else {
		update_post_meta( $id, starter_lingue_image_key( $part, $lang ), wp_slash( $text ) );
		$base[ $part ] = md5( starter_lingue_image_source( $id, $part ) );
	}

	if ( $base ) {
		update_post_meta( $id, '_starter_immagine_base_' . $lang, $base );
	} else {
		delete_post_meta( $id, '_starter_immagine_base_' . $lang );
	}
}

/* ------------------------------------------------------------------ Sul sito */

/* Testo da mostrare adesso al posto di $text, che resta se non è tradotto. */
function starter_lingue_image_now( $id, $part, $text ) {
	if ( ! $id || ! is_string( $text ) || '' === $text || ! starter_lingue_is_foreign() ) {
		return $text;
	}

	$own = starter_lingue_image_text( (int) $id, $part, starter_lingue_current() );

	return '' === $own ? $text : $own;
}

/* Dove il sito legge il testo alternativo di un'immagine della libreria. */
add_filter(
	'get_post_metadata',
	static function ( $value, $id, $key ) {
		if ( null !== $value || '_wp_attachment_image_alt' !== $key || ! starter_lingue_is_foreign() ) {
			return $value;
		}

		$own = starter_lingue_image_text( $id, 'alt', starter_lingue_current() );

		return '' === $own ? $value : array( $own );
	},
	10,
	3
);

/* Immagini dentro i testi: testo alternativo e titolo sono scritti nella pagina. Se sono ancora quelli italiani della libreria si cambiano; se sono stati tradotti a mano restano. */
add_filter(
	'wp_content_img_tag',
	static function ( $html, $context, $id ) {
		if ( ! $id || ! starter_lingue_is_foreign() ) {
			return $html;
		}

		foreach ( array( 'alt' => 'alt', 'title' => 'titolo' ) as $attribute => $part ) {
			if ( ! preg_match( '/\s' . $attribute . '="([^"]+)"/', $html, $m ) ) {
				continue;
			}

			$own = starter_lingue_image_text( $id, $part, starter_lingue_current() );

			if ( '' !== $own && starter_lingue_text_norm( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) === starter_lingue_image_source( $id, $part ) ) {
				$html = str_replace( $m[0], ' ' . $attribute . '="' . esc_attr( $own ) . '"', $html );
			}
		}

		return $html;
	},
	10,
	3
);

/* Didascalie (slider e gallerie). */
add_filter(
	'wp_get_attachment_caption',
	static function ( $caption, $id ) {
		return starter_lingue_image_now( $id, 'didascalia', $caption );
	},
	10,
	2
);

add_filter(
	'the_title',
	static function ( $title, $id = 0 ) {
		return $id && starter_lingue_is_foreign() && 'attachment' === get_post_type( $id ) ? starter_lingue_image_now( $id, 'titolo', $title ) : $title;
	},
	10,
	2
);

/* Foto del prodotto: titolo e didascalia mostrati dallo zoom a tutto schermo. */
add_filter(
	'woocommerce_gallery_image_html_attachment_image_params',
	static function ( $params, $id ) {
		foreach ( array( 'title' => 'titolo', 'data-caption' => 'didascalia' ) as $key => $part ) {
			if ( ! empty( $params[ $key ] ) && starter_lingue_is_foreign() ) {
				$own            = starter_lingue_image_text( $id, $part, starter_lingue_current() );
				$params[ $key ] = '' === $own ? $params[ $key ] : esc_attr( $own );
			}
		}

		return $params;
	},
	10,
	2
);

/* Campi immagine che danno tutti i dati insieme (ACF e blocchi del tema). */
function starter_lingue_image_array( $image ) {
	if ( is_array( $image ) && ! empty( $image['ID'] ) && starter_lingue_is_foreign() ) {
		foreach ( array( 'title' => 'titolo', 'caption' => 'didascalia', 'description' => 'descrizione' ) as $key => $part ) {
			if ( isset( $image[ $key ] ) ) {
				$image[ $key ] = starter_lingue_image_now( $image['ID'], $part, $image[ $key ] );
			}
		}
	}

	return $image;
}
add_filter( 'acf/load_attachment', 'starter_lingue_image_array' );
add_filter( 'starter_blocks_attachment', 'starter_lingue_image_array' );

/* ------------------------------------------------------------------ Libreria media */

add_filter(
	'attachment_fields_to_edit',
	static function ( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post ) ) {
			return $fields;
		}

		foreach ( starter_lingue_others() as $lang ) {
			foreach ( starter_lingue_image_parts() as $part => $names ) {
				$value = (string) get_post_meta( $post->ID, starter_lingue_image_key( $part, $lang ), true );
				$short = in_array( $part, array( 'alt', 'titolo' ), true );

				$fields[ 'starter_' . $part . '_' . $lang ] = array(
					/* translators: 1: nome del campo, 2: lingua. */
					'label' => sprintf( __( '%1$s (%2$s)', 'starter-lingue' ), $names[0], starter_lingue_name( $lang ) ),
					'input' => $short ? 'text' : 'textarea',
					'value' => $short ? $value : esc_textarea( $value ), // WordPress non protegge il contenuto delle caselle grandi.
				);
			}
		}

		return $fields;
	},
	10,
	2
);

add_filter(
	'attachment_fields_to_save',
	static function ( $post, $data ) {
		if ( ! current_user_can( 'edit_post', $post['ID'] ) ) {
			return $post;
		}

		foreach ( starter_lingue_others() as $lang ) {
			foreach ( array_keys( starter_lingue_image_parts() ) as $part ) {
				$name = 'starter_' . $part . '_' . $lang;

				if ( ! isset( $data[ $name ] ) ) {
					continue;
				}

				$changed = starter_lingue_text_norm( wp_unslash( $data[ $name ] ) ) !== starter_lingue_text_norm( (string) get_post_meta( $post['ID'], starter_lingue_image_key( $part, $lang ), true ) );

				// La Libreria manda sempre tutti i campi: si salva solo quello cambiato. "Aggiorna" nella scheda dell'immagine conferma anche una traduzione rimasta indietro.
				if ( $changed || ( isset( $_POST['action'] ) && 'editpost' === $_POST['action'] && starter_lingue_image_outdated( $post['ID'], $part, $lang ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
					starter_lingue_set_image_text( (int) $post['ID'], $part, $lang, wp_unslash( $data[ $name ] ) );
				}
			}
		}

		return $post;
	},
	10,
	2
);

/* ------------------------------------------------------------------ Elenco dei testi */

/* Il titolo è solo il nome del file, come lo mette WordPress al caricamento: non c'è niente da tradurre. */
function starter_lingue_image_filename( $title, $file ) {
	$name = preg_replace( '/-scaled$/', '', pathinfo( (string) $file, PATHINFO_FILENAME ) );

	return preg_replace( '/-\d+$/', '', sanitize_title( $name ) ) === preg_replace( '/-\d+$/', '', sanitize_title( $title ) );
}

add_filter(
	'starter_lingue_text_groups',
	static function ( $groups, $lang ) {
		global $wpdb;

		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB
			"SELECT p.ID, p.post_title AS titolo, p.post_excerpt AS didascalia, p.post_content AS descrizione, m.meta_value AS alt, f.meta_value AS file FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' ORDER BY p.ID DESC LIMIT 1000"
		);
		$parts = starter_lingue_image_parts();
		$lists = array_fill_keys( array_keys( $parts ), array() );

		update_meta_cache( 'post', wp_list_pluck( $rows, 'ID' ) );

		// Lo stesso testo su più immagini si traduce una volta sola (vale per tutte).
		foreach ( $rows as $row ) {
			foreach ( $lists as $part => $list ) {
				$source = starter_lingue_text_norm( (string) $row->$part );

				$own    = '' !== (string) get_post_meta( $row->ID, starter_lingue_image_key( $part, $lang ), true );

				// Uguale al testo alternativo: ne usa già la traduzione, una riga in più non serve. Così i titoli che sono solo il nome del file.
				if ( '' === $source || ( 'alt' !== $part && ! $own && ( starter_lingue_text_norm( (string) $row->alt ) === $source || ( 'titolo' === $part && starter_lingue_image_filename( $source, $row->file ) ) ) ) ) {
					continue;
				}

				$name = ( 'alt' === $part ? 'alt_' : 'immagine_' . $part . '_' ) . md5( $source );

				if ( ! isset( $list[ $name ] ) ) {
					$lists[ $part ][ $name ] = array(
						'label'   => $row->titolo === $source ? '' : $row->titolo,
						'source'  => $source,
						'default' => '',
						'image'   => array(),
						'part'    => $part,
					);
				}

				$lists[ $part ][ $name ]['image'][] = (int) $row->ID;
			}
		}

		foreach ( $parts as $part => $names ) {
			$groups[ 'alt' === $part ? 'immagini' : 'immagini-' . $part ] = array( $names[1], $lists[ $part ] );
		}

		return $groups;
	},
	20,
	2
);
