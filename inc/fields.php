<?php
/**
 * Campi dei contenuti nelle altre lingue: schede degli immobili, dettagli dei progetti, note e pulsanti dei prodotti.
 *
 * Nella traduzione c'è un riquadro con i soli campi di testo, originale a sinistra e traduzione a destra; numeri, foto e scelte restano
 * quelli dell'originale. Le traduzioni stanno in un campo della traduzione (_starter_lingue_campi): nome del campo => [ originale,
 * traduzione ]. Tenere l'originale serve a capire se è cambiato e a ritrovare il testo quando le righe si spostano.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_FIELDS = '_starter_lingue_campi';
const STARTER_LINGUE_SEARCH = '_starter_lingue_cerca'; // Testi della scheda in questa lingua, uno dopo l'altro: ci cerca la ricerca degli immobili.

/* Quando è acceso, i campi si leggono originali. */
function starter_lingue_raw( $set = null ) {
	static $raw = false;

	if ( null !== $set ) {
		$raw = $set;
	}

	return $raw;
}

/* ------------------------------------------------------------------ Quali campi */

/* Condizione di un campo ("solo se Da elenco è acceso…"): gruppi in alternativa, regole tutte vere. */
function starter_lingue_field_shown( array $field, array $values ) {
	if ( empty( $field['conditional_logic'] ) || ! is_array( $field['conditional_logic'] ) ) {
		return true;
	}

	foreach ( $field['conditional_logic'] as $rules ) {
		$ok = true;

		foreach ( (array) $rules as $rule ) {
			$value = isset( $values[ $rule['field'] ] ) ? (string) $values[ $rule['field'] ] : '';
			$ok    = $ok && ( '!=' === $rule['operator'] ? $value !== (string) $rule['value'] : $value === (string) $rule['value'] );
		}

		if ( $ok ) {
			return true;
		}
	}

	return false;
}

/* Campi di testo compilati di un contenuto: nome => [ label, source, type (text|textarea|html|link) ]. Sempre quelli originali. */
function starter_lingue_fields_of( $post_id ) {
	static $cache = array();

	if ( isset( $cache[ $post_id ] ) && ! is_admin() ) {
		return $cache[ $post_id ];
	}

	$before = starter_lingue_raw();
	starter_lingue_raw( true );

	$list = array();
	$type = get_post_type( $post_id );
	$all  = array_map(
		static function ( $values ) {
			return maybe_unserialize( $values[0] );
		},
		(array) get_post_meta( $post_id )
	);

	$types = array( 'text' => 'text', 'textarea' => 'textarea', 'wysiwyg' => 'html', 'link' => 'link' );
	$walk  = static function ( $fields, $prefix, $label ) use ( &$walk, &$list, $all, $types ) {
		$values = array();

		foreach ( $fields as $field ) {
			if ( isset( $field['name'], $field['key'] ) ) {
				$values[ $field['key'] ] = isset( $all[ $prefix . $field['name'] ] ) && is_scalar( $all[ $prefix . $field['name'] ] ) ? $all[ $prefix . $field['name'] ] : '';
			}
		}

		foreach ( $fields as $field ) {
			$kind = isset( $field['type'] ) ? $field['type'] : 'text';
			$key  = $prefix . ( isset( $field['name'] ) ? $field['name'] : '' );

			if ( 'repeater' === $kind ) {
				for ( $i = 0, $n = isset( $all[ $key ] ) ? (int) $all[ $key ] : 0; $i < $n; $i++ ) {
					$walk( $field['sub_fields'], $key . '_' . $i . '_', $field['label'] . ' ' . ( $i + 1 ) . ': ' );
				}
				continue;
			}

			if ( ! isset( $types[ $kind ], $all[ $key ] ) || ! starter_lingue_field_shown( $field, $values ) ) {
				continue;
			}

			$source = 'link' === $kind ? ( is_array( $all[ $key ] ) && isset( $all[ $key ]['title'] ) ? $all[ $key ]['title'] : '' ) : $all[ $key ];
			$source = is_scalar( $source ) ? starter_lingue_text_norm( $source ) : '';

			// Solo testi con parole: niente numeri, indirizzi web o codici iframe.
			if ( ! preg_match( '/\p{L}/u', $source ) || preg_match( '#^(https?://\S+$|<iframe)#i', $source ) ) {
				continue;
			}

			$list[ $key ] = array(
				'label'  => $label . $field['label'],
				'source' => $source,
				'type'   => $types[ $kind ],
			);
		}
	};

	if ( function_exists( 'starter_meta_fields_for' ) ) {
		$walk( starter_meta_fields_for( 'post_type', $type ), '', '' );
	}

	/**
	 * Campi traducibili di un contenuto (es. quelli dei prodotti).
	 *
	 * @param array  $list    Campi: nome => [ label, source, type ].
	 * @param int    $post_id Contenuto.
	 * @param string $type    Tipo di contenuto.
	 */
	$list = (array) apply_filters( 'starter_lingue_fields', $list, $post_id, $type );

	starter_lingue_raw( $before );

	$cache[ $post_id ] = $list;

	return $list;
}

/* ------------------------------------------------------------------ Traduzioni */

function starter_lingue_fields_saved( $translation_id ) {
	$saved = get_post_meta( $translation_id, STARTER_LINGUE_FIELDS, true );

	return is_array( $saved ) ? $saved : array();
}

/**
 * Ogni campo con la sua traduzione: nome => [ testo ('' = da tradurre), stato ].
 * Stati: 'ok', 'outdated' (l'originale è cambiato), 'ready' (c'è una traduzione pronta), 'missing' (già visto, lasciato come l'originale), 'new'.
 */
function starter_lingue_fields_state( $original_id, $translation_id, $lang ) {
	$fields = starter_lingue_fields_of( $original_id );
	$saved  = $fields ? starter_lingue_fields_saved( $translation_id ) : array();
	$now    = array();
	$by     = array();
	$out    = array();

	foreach ( $fields as $field ) {
		$now[ $field['source'] ] = true;
	}

	foreach ( $saved as $pair ) {
		if ( '' !== $pair[1] ) {
			$by += array( $pair[0] => $pair[1] );
		}
	}

	foreach ( $fields as $key => $field ) {
		$source = $field['source'];
		$mine   = isset( $saved[ $key ] ) ? $saved[ $key ] : null;

		if ( $mine && $mine[0] === $source && '' !== $mine[1] ) {
			$out[ $key ] = array( $mine[1], 'ok' );
		} elseif ( isset( $by[ $source ] ) ) {
			$out[ $key ] = array( $by[ $source ], 'ok' ); // Riga spostata, oppure stesso testo in un altro campo.
		} elseif ( $mine && '' !== $mine[1] && ! isset( $now[ $mine[0] ] ) ) {
			$out[ $key ] = array( $mine[1], 'outdated' );
		} else {
			$ready = starter_lingue_with(
				$lang,
				static function () use ( $source ) {
					return mb_strlen( $source ) > 60 ? $source : (string) starter_lingue_text( 'campo', $source );
				}
			);
			$ready = '' !== $ready && $ready !== $source ? $ready : starter_lingue_ready( $source, $lang );

			$out[ $key ] = '' !== $ready ? array( $ready, 'ready' ) : array( '', $mine && $mine[0] === $source ? 'missing' : 'new' );
		}
	}

	return $out;
}

/* Traduzione pronta nel file del tema ('' se non c'è): "Trattabile", "Presente"… */
function starter_lingue_ready( $source, $lang ) {
	if ( mb_strlen( $source ) > 60 ) {
		return '';
	}

	if ( starter_lingue_current() === $lang && starter_lingue_is_foreign() ) {
		$text = translate( $source, 'slug-theme' ); // phpcs:ignore WordPress.WP.I18n

		return $text !== $source ? $text : '';
	}

	static $ready = array();

	if ( ! isset( $ready[ $lang ] ) ) {
		$ready[ $lang ] = array_column( starter_lingue_fixed_list( $lang ), 'default', 'source' );
	}

	return isset( $ready[ $lang ][ $source ] ) && $ready[ $lang ][ $source ] !== $source ? $ready[ $lang ][ $source ] : '';
}

/* Campi tradotti di un contenuto nella lingua corrente: nome => testo. Solo quelli che cambiano. */
function starter_lingue_fields_now( $original_id ) {
	static $cache = array();

	$row = starter_lingue_row( $original_id );

	if ( ! $row ) {
		return array();
	}

	$key = $row->translation_id . ' ' . $row->lang;

	if ( ! isset( $cache[ $key ] ) ) {
		$cache[ $key ] = array();

		foreach ( starter_lingue_fields_state( $original_id, (int) $row->translation_id, $row->lang ) as $name => $state ) {
			if ( '' !== $state[0] ) {
				$cache[ $key ][ $name ] = $state[0];
			}
		}
	}

	return $cache[ $key ];
}

/* Quanti campi sono nuovi o cambiati dall'ultima volta che la traduzione è stata salvata. */
function starter_lingue_fields_pending( $row ) {
	return count(
		array_filter(
			starter_lingue_fields_state( (int) $row->original_id, (int) $row->translation_id, $row->lang ),
			static function ( $state ) {
				return in_array( $state[1], array( 'new', 'outdated' ), true );
			}
		)
	);
}

/* Salva i campi: nome => testo. Quelli non passati restano com'erano. */
function starter_lingue_fields_save( $row, array $values ) {
	$fields = starter_lingue_fields_of( (int) $row->original_id );
	$state  = starter_lingue_fields_state( (int) $row->original_id, (int) $row->translation_id, $row->lang );
	$saved  = array();
	$plain  = array();

	foreach ( $fields as $key => $field ) {
		$known = in_array( $state[ $key ][1], array( 'ok', 'outdated' ), true ) ? $state[ $key ][0] : '';
		$value = isset( $values[ $key ] ) && is_string( $values[ $key ] ) ? $values[ $key ] : $known;

		if ( 'html' === $field['type'] || 'textarea' === $field['type'] ) {
			$value = wp_kses_post( $value );
		} else {
			$value = sanitize_text_field( $value );
		}

		$value = starter_lingue_text_norm( $value );
		$value = 'ready' === $state[ $key ][1] && $value === $state[ $key ][0] ? '' : $value; // La traduzione pronta non si copia: se migliora, migliora anche qui.
		// Un campo non toccato e cambiato nell'originale resta "da aggiornare".
		$source        = 'outdated' === $state[ $key ][1] && ! isset( $values[ $key ] ) ? starter_lingue_fields_saved( (int) $row->translation_id )[ $key ][0] : $field['source'];
		$saved[ $key ] = array( $source, $value );

		if ( 'indirizzo' !== $key || 'zona' !== get_post_meta( (int) $row->original_id, 'posizione_tipo', true ) ) { // Indirizzo riservato: non si trova cercando.
			$plain[] = wp_strip_all_tags( '' !== $value ? $value : ( 'ready' === $state[ $key ][1] ? $state[ $key ][0] : $field['source'] ) );
		}
	}

	update_post_meta( (int) $row->translation_id, STARTER_LINGUE_FIELDS, wp_slash( $saved ) );
	update_post_meta( (int) $row->translation_id, STARTER_LINGUE_SEARCH, wp_slash( implode( "\n", $plain ) ) );
}

/* Traduzione appena creata: i campi si considerano visti, così "da aggiornare" comparirà solo per i cambiamenti veri. */
add_action(
	'starter_lingue_created',
	static function ( $translation_id ) {
		$row = starter_lingue_row_of( $translation_id );

		if ( $row && starter_lingue_fields_of( (int) $row->original_id ) ) {
			starter_lingue_fields_save( $row, array() );
		}
	}
);

/* ------------------------------------------------------------------ Sul sito */

/* Chi legge un campo dell'originale nella pagina in un'altra lingua riceve la traduzione. Vale anche quando si leggono tutti insieme. */
add_filter(
	'get_post_metadata',
	static function ( $value, $id, $key, $single ) {
		if ( null !== $value || starter_lingue_raw() || ! starter_lingue_is_foreign() || ( '' !== $key && '_' === $key[0] ) || ! in_array( get_post_type( $id ), starter_lingue_types(), true ) ) {
			return $value;
		}

		$mine = starter_lingue_fields_now( $id );

		if ( ! $mine || ( '' !== $key && ! isset( $mine[ $key ] ) ) ) {
			return $value;
		}

		starter_lingue_raw( true );
		$all = get_post_meta( $id );
		starter_lingue_raw( false );

		foreach ( '' === $key ? $mine : array( $key => $mine[ $key ] ) as $name => $text ) {
			if ( ! isset( $all[ $name ][0] ) ) {
				continue;
			}

			$old = maybe_unserialize( $all[ $name ][0] );

			if ( is_array( $old ) ) { // Link: cambia il nome, e l'indirizzo se è di questo sito.
				$old['title'] = $text;
				$old['url']   = isset( $old['url'] ) ? starter_lingue_localize_url( $old['url'] ) : '';
				$text         = '' === $key ? serialize( $old ) : $old; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- con la chiave vuota WordPress restituisce i valori come nel database.
			}

			$all[ $name ] = array( $text );
		}

		if ( '' === $key ) {
			return $single ? array( $all ) : $all;
		}

		return $all[ $key ];
	},
	12,
	4
);

/* Ricerca degli immobili (filtro del tema): titolo, campi e categorie nella lingua corrente. */
add_filter(
	'starter_imm_search_word',
	static function ( $sql, $word ) {
		global $wpdb;

		if ( ! starter_lingue_is_foreign() ) {
			return $sql;
		}

		$like  = '%' . $wpdb->esc_like( $word ) . '%';
		$terms = array();

		foreach ( array( 'tipologia', 'contratto', 'zona', 'stato_lavori' ) as $taxonomy ) {
			$found = taxonomy_exists( $taxonomy ) ? get_terms( array( 'taxonomy' => $taxonomy ) ) : array();

			foreach ( is_array( $found ) ? $found : array() as $term ) {
				if ( false !== mb_stripos( remove_accents( $term->name ), remove_accents( $word ) ) ) {
					$terms[] = (int) $term->term_id;
				}
			}
		}

		return $wpdb->prepare(
			"( {$wpdb->posts}.ID IN ( SELECT slt.original_id FROM " . starter_lingue_table() . " slt INNER JOIN {$wpdb->posts} slq ON slq.ID = slt.translation_id LEFT JOIN {$wpdb->postmeta} slm ON slm.post_id = slq.ID AND slm.meta_key = %s WHERE slt.lang = %s AND ( slq.post_title LIKE %s OR slm.meta_value LIKE %s ) )", // phpcs:ignore WordPress.DB
			STARTER_LINGUE_SEARCH,
			starter_lingue_current(),
			$like,
			$like
		) . ( $terms ? " OR {$wpdb->posts}.ID IN ( SELECT sr.object_id FROM {$wpdb->term_relationships} sr INNER JOIN {$wpdb->term_taxonomy} st ON st.term_taxonomy_id = sr.term_taxonomy_id WHERE st.term_id IN (" . implode( ',', $terms ) . ') )' : '' ) . ' )';
	},
	10,
	2
);

/* ------------------------------------------------------------------ Riquadro nella traduzione */

add_action(
	'add_meta_boxes_starter_tr',
	static function ( $post ) {
		$row = starter_lingue_row_of( $post->ID );

		if ( $row && starter_lingue_fields_of( (int) $row->original_id ) ) {
			add_meta_box( 'starter_lingue_campi', __( 'Campi della scheda', 'starter-lingue' ), 'starter_lingue_fields_box', 'starter_tr', 'normal', 'high' );
		}
	}
);

function starter_lingue_fields_box( $post ) {
	$row    = starter_lingue_row_of( $post->ID );
	$states = starter_lingue_fields_state( (int) $row->original_id, $post->ID, $row->lang );
	$saved  = starter_lingue_fields_saved( $post->ID );
	$labels = array(
		'new'      => __( 'Da tradurre', 'starter-lingue' ),
		'missing'  => __( 'Come l\'originale', 'starter-lingue' ),
		'outdated' => __( 'Da aggiornare', 'starter-lingue' ),
		'ready'    => __( 'Già pronta', 'starter-lingue' ),
		'ok'       => __( 'Tradotto', 'starter-lingue' ),
	);

	wp_nonce_field( 'starter_lingue_campi', 'starter_lingue_campi_nonce' );
	echo '<div class="starter-testi starter-testi--campi"><p class="description">' . esc_html__( 'Un campo lasciato vuoto mostra il testo originale. Numeri, foto e scelte da elenco si cambiano solo nell\'originale.', 'starter-lingue' ) . '</p>';

	foreach ( starter_lingue_fields_of( (int) $row->original_id ) as $key => $field ) {
		list( $value, $state ) = $states[ $key ];

		$id     = 'starter-campo-' . $key;
		$before = 'outdated' === $state ? $saved[ $key ][0] : '';

		printf(
			'<div class="starter-testi__row" data-stato="%1$s"><label for="%2$s"><small>%3$s</small><span>%4$s</span></label>',
			esc_attr( $state ),
			esc_attr( $id ),
			esc_html( $field['label'] ),
			( 'html' === $field['type'] ? wp_kses_post( $field['source'] ) : nl2br( esc_html( $field['source'] ) ) ) . ( '' !== $before ? '<del>' . esc_html( wp_strip_all_tags( $before ) ) . '</del>' : '' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);

		if ( 'html' === $field['type'] ) {
			echo '<div lang="' . esc_attr( $row->lang ) . '">';
			wp_editor(
				$value,
				preg_replace( '/[^a-z0-9_]/', '_', strtolower( $id ) ),
				array(
					'textarea_name' => 'starter_lingue_campi[' . $key . ']',
					'textarea_rows' => 8,
					'media_buttons' => false,
					'teeny'         => true,
				)
			);
			echo '</div>';
		} elseif ( 'textarea' === $field['type'] || mb_strlen( $field['source'] ) > 70 ) {
			printf( '<textarea id="%1$s" name="starter_lingue_campi[%2$s]" lang="%3$s" rows="%4$d">%5$s</textarea>', esc_attr( $id ), esc_attr( $key ), esc_attr( $row->lang ), (int) min( 8, max( 2, ceil( mb_strlen( $field['source'] ) / 70 ) ) ), esc_textarea( $value ) );
		} else {
			printf( '<input type="text" id="%1$s" name="starter_lingue_campi[%2$s]" lang="%3$s" value="%4$s">', esc_attr( $id ), esc_attr( $key ), esc_attr( $row->lang ), esc_attr( $value ) );
		}

		printf( '<small class="is-%1$s">%2$s</small></div>', esc_attr( 'new' === $state ? 'missing' : ( 'missing' === $state ? 'ready' : $state ) ), esc_html( $labels[ $state ] ) );
	}

	echo '</div>';
}

add_action(
	'save_post_starter_tr',
	static function ( $post_id ) {
		if ( ! isset( $_POST['starter_lingue_campi'], $_POST['starter_lingue_campi_nonce'] ) || ! is_array( $_POST['starter_lingue_campi'] ) || ! wp_verify_nonce( sanitize_key( $_POST['starter_lingue_campi_nonce'] ), 'starter_lingue_campi' ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$row = starter_lingue_row_of( $post_id );

		if ( $row ) {
			starter_lingue_fields_save( $row, wp_unslash( $_POST['starter_lingue_campi'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- ripulito campo per campo.
		}
	},
	20
);

/* Rifà i testi in cui cerca la ricerca, per ogni lingua di un contenuto. */
function starter_lingue_search_index( $post_id ) {
	$raw  = starter_lingue_fields_of( $post_id );
	$zone = 'zona' === get_post_meta( $post_id, 'posizione_tipo', true );

	foreach ( $raw ? starter_lingue_rows( $post_id ) : array() as $row ) {
		$plain = array();

		foreach ( starter_lingue_fields_state( $post_id, (int) $row->translation_id, $row->lang ) as $key => $state ) {
			if ( 'indirizzo' !== $key || ! $zone ) { // Indirizzo riservato: non si trova cercando.
				$plain[] = wp_strip_all_tags( '' !== $state[0] ? $state[0] : $raw[ $key ]['source'] );
			}
		}

		update_post_meta( (int) $row->translation_id, STARTER_LINGUE_SEARCH, wp_slash( implode( "\n", $plain ) ) );
	}
}

/* Cambia l'originale: la copia usata dalla ricerca si rifà, e le traduzioni si vedono "da aggiornare" se serve. */
add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( ! in_array( $post->post_type, starter_lingue_types(), true ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		starter_lingue_search_index( $post_id );
	},
	99,
	2
);

/* ------------------------------------------------------------------ Editor delle traduzioni di schede e prodotti */

/* Originale di una traduzione, solo se il suo tipo non usa l'editor a blocchi (immobili, prodotti). */
function starter_lingue_classic_original( $post ) {
	$row = $post instanceof WP_Post && 'starter_tr' === $post->post_type ? starter_lingue_row_of( $post->ID ) : null;

	return $row && in_array( get_post_type( (int) $row->original_id ), array( 'immobile', 'product' ), true ) ? get_post( (int) $row->original_id ) : null;
}

add_filter(
	'use_block_editor_for_post',
	static function ( $use, $post ) {
		return $use && ! starter_lingue_classic_original( $post );
	},
	20,
	2
);

add_action(
	'load-post.php',
	static function () {
		$original = isset( $_GET['post'] ) ? starter_lingue_classic_original( get_post( absint( $_GET['post'] ) ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification

		if ( $original && 'immobile' === $original->post_type ) { // La scheda è fatta solo di campi.
			remove_post_type_support( 'starter_tr', 'editor' );
			remove_post_type_support( 'starter_tr', 'excerpt' );
		}
	}
);

add_action(
	'add_meta_boxes_starter_tr',
	static function ( $post ) {
		$original = starter_lingue_classic_original( $post );

		if ( ! $original ) {
			return;
		}

		foreach ( array( 'postcustom', 'slugdiv', 'authordiv' ) as $box ) { // L'indirizzo si scrive nel riquadro "Traduzione".
			remove_meta_box( $box, 'starter_tr', 'normal' );
		}

		if ( 'product' === $original->post_type ) {
			remove_meta_box( 'postexcerpt', 'starter_tr', 'normal' );
			add_meta_box(
				'postexcerpt',
				__( 'Descrizione breve del prodotto', 'starter-lingue' ),
				static function ( $post ) {
					wp_editor(
						htmlspecialchars_decode( $post->post_excerpt, ENT_QUOTES ),
						'excerpt',
						array(
							'textarea_rows' => 6,
							'media_buttons' => false,
						)
					);
				},
				'starter_tr',
				'normal',
				'high'
			);
		}

		// Che cosa è cambiato nei testi dell'originale: qui non c'è l'editor a blocchi, quindi si mostra nella pagina.
		$row     = starter_lingue_row_of( $post->ID );
		$base    = starter_lingue_memory( $row );
		$compare = $base && starter_lingue_pending_text( $row ) ? starter_lingue_compare( $base, $original, $post->post_content, $post->post_title, $post->post_excerpt ) : null;

		if ( $compare && $compare['changes'] ) {
			add_meta_box(
				'starter_lingue_cambiato',
				__( 'L\'originale è cambiato', 'starter-lingue' ),
				static function () use ( $compare ) {
					wp_nonce_field( 'starter_lingue_fatto', 'starter_lingue_fatto_nonce' );

					foreach ( $compare['changes'] as $change ) {
						printf(
							'<div class="starter-testi__row"><label><small>%1$s</small></label><div>%2$s<ins>%3$s</ins></div></div>',
							esc_html( isset( $change['label'] ) ? $change['label'] : '' ),
							! empty( $change['before'] ) ? '<del>' . esc_html( $change['before'] ) . '</del> ' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							esc_html( isset( $change['after'] ) ? $change['after'] : '' )
						);
					}

					echo '<p><label><input type="checkbox" name="starter_lingue_fatto" value="1"> ' . esc_html__( 'Ho aggiornato la traduzione: togli l\'avviso quando salvo', 'starter-lingue' ) . '</label></p>';
				},
				'starter_tr',
				'normal',
				'high'
			);
		}
	},
	30
);

add_action(
	'save_post_starter_tr',
	static function ( $post_id ) {
		if ( empty( $_POST['starter_lingue_fatto'] ) || ! isset( $_POST['starter_lingue_fatto_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['starter_lingue_fatto_nonce'] ), 'starter_lingue_fatto' ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$row  = starter_lingue_row_of( $post_id );
		$post = get_post( $post_id );
		$base = $row ? starter_lingue_memory( $row ) : null;
		$diff = $base ? starter_lingue_compare( $base, get_post( (int) $row->original_id ), $post->post_content, $post->post_title, $post->post_excerpt ) : null;
		$done = $diff ? starter_lingue_act( $diff, 'archivia-tutto' ) : null;

		if ( $done ) {
			starter_lingue_save_base( $post_id, $done['base'] );
			starter_lingue_pending_text( $row );
		}
	},
	30
);

/* ------------------------------------------------------------------ Starter Live */

/*
 * Campi e categorie modificati dalla pagina in un'altra lingua: si salvano nella traduzione. Quello che è uguale in tutte le lingue
 * (prezzi, foto, scelte) si cambia solo dalla pagina principale. Restituisce quante modifiche ha salvato, oppure un errore.
 */
function starter_lingue_live_change( array $change, $lang ) {
	$error = new WP_Error( 'starter_lingue', __( 'Questo dato è uguale in tutte le lingue: modificalo dalla pagina nella lingua principale.', 'starter-lingue' ), array( 'status' => 400 ) );
	$value = isset( $change['value'] ) ? $change['value'] : '';

	if ( in_array( $change['src'], array( 'term', 'termmeta' ), true ) ) {
		$term  = get_term( absint( isset( $change['term'] ) ? $change['term'] : 0 ) );
		$field = isset( $change['key'] ) ? (string) $change['key'] : '';

		if ( ! $term instanceof WP_Term || ! current_user_can( 'edit_term', $term->term_id ) || ! is_string( $value ) || ! array_key_exists( $field, starter_lingue_term_fields( $term->taxonomy ) ) ) {
			return $error;
		}

		$texts = starter_lingue_texts( $lang );
		$name  = "term_{$term->term_id}_{$field}";
		$value = starter_lingue_text_norm( 'description' === $field ? wp_kses_post( $value ) : sanitize_text_field( $value ) );

		if ( '' === $value ) {
			unset( $texts[ $name ] );
		} else {
			$texts[ $name ] = array( starter_lingue_term_source( $term, $field ), $value );
		}

		starter_lingue_texts( $lang, $texts );
		do_action( 'starter_lingue_texts_saved', $lang, array( $name ) );

		return 1;
	}

	$rows  = starter_lingue_rows( isset( $change['post'] ) ? (int) $change['post'] : 0 );
	$field = isset( $change['field'] ) ? (string) $change['field'] : '';
	$list  = isset( $rows[ $lang ] ) ? starter_lingue_fields_of( (int) $change['post'] ) : array();

	if ( ! isset( $list[ $field ] ) || ! current_user_can( 'edit_post', (int) $rows[ $lang ]->translation_id ) ) {
		return $error;
	}

	$value = is_array( $value ) && 'link' === $list[ $field ]['type'] ? ( isset( $value['title'] ) ? $value['title'] : '' ) : $value;

	if ( ! is_string( $value ) ) {
		return $error;
	}

	starter_lingue_fields_save( $rows[ $lang ], array( $field => $value ) );
	wp_update_post( array( 'ID' => (int) $rows[ $lang ]->translation_id ) );

	return 1;
}
