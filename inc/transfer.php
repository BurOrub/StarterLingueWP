<?php
/**
 * Esporta e importa: tutti i testi in un file CSV, l'originale e accanto una colonna per lingua (una sola o tutte insieme).
 *
 * Il file si manda a chi traduce e si ricarica da Personalizza → Opzioni → Traduzioni. Ogni riga ha un codice (ultima colonna) che dice
 * dove sta il testo: "t/nome" = Testi tradotti, "p/12/…" = contenuto 12. L'originale scritto nella riga deve essere ancora quello del
 * sito: se nel frattempo è cambiato la riga si salta, così non finisce mai una traduzione sul testo sbagliato.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ Testi dentro l'HTML */

/* Vero se c'è qualcosa da tradurre: parole, e non solo un indirizzo, uno shortcode o un codice da incorporare. */
function starter_lingue_wordy( $text ) {
	$plain = trim( html_entity_decode( wp_strip_all_tags( preg_replace( '/\[[^\]]*\]|%%[^%]+%%/', '', (string) $text ) ), ENT_QUOTES, 'UTF-8' ) );

	return (bool) preg_match( '/\p{L}/u', $plain ) && ! preg_match( '/^(\S+@\S+\.\S+|(https?:|mailto:|tel:)?\/{0,2}[\w.-]+\.[a-z]{2,}(\/\S*)?|[#\/]\S*)$/i', $plain );
}

/*
 * Divide un pezzo di HTML in parti fisse (stringhe) e testi (array di una stringa), senza perdere un carattere. Grassetti, link e a capo
 * restano dentro il testo; paragrafi, celle e contenitori ne segnano la fine. $free = testo libero: anche una riga vuota è una fine.
 */
function starter_lingue_segments( $html, $free = false ) {
	$inline = '/^<\/?(?:a|abbr|b|br|cite|code|em|i|kbd|mark|q|s|small|span|strong|sub|sup|time|u|del|ins|bdo|wbr)\b/i';
	$tokens = preg_split( '/(<!--.*?-->|<(?:script|style|svg|iframe|textarea)\b.*?<\/(?:script|style|svg|iframe|textarea)>|<[^>]+>' . ( $free ? '|\n[ \t]*\n\s*' : '' ) . ')/is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
	$runs   = array();
	$open   = false;

	foreach ( $tokens ? $tokens : array() as $token ) {
		$text = '<' === $token[0] ? (bool) preg_match( $inline, $token ) : ! ( $free && '' === trim( $token ) && false !== strpos( $token, "\n" ) );

		if ( $text && $open ) {
			$runs[ count( $runs ) - 1 ][1] .= $token;
		} else {
			$runs[] = array( $text, $token );
		}
		$open = $text;
	}

	$out = array();

	foreach ( $runs as list( $text, $run ) ) {
		if ( ! $text || ! starter_lingue_wordy( $run ) ) {
			$out[] = $run;
			continue;
		}

		$before = '';
		$after  = '';

		// Spazi e involucri (il link di un pulsante, uno span con il colore) restano fuori: chi traduce vede solo le parole.
		while ( preg_match( '/^(\s+)(.*)$/s', $run, $m ) || preg_match( '/^(<(a|span|strong|em|b|i|mark|small|cite|u)\b[^>]*>)(.*)(<\/\2>)$/is', $run, $m ) ) {
			if ( 3 === count( $m ) ) {
				$before .= $m[1];
				$run     = $m[2];
				continue;
			}

			if ( preg_match( '/<\/?' . $m[2] . '\b/i', $m[3] ) ) {
				break;
			}

			$before .= $m[1];
			$after   = $m[4] . $after;
			$run     = $m[3];
		}

		$trim  = rtrim( $run );
		$after = substr( $run, strlen( $trim ) ) . $after;

		if ( '' !== $before ) {
			$out[] = $before;
		}
		$out[] = array( $trim );

		if ( '' !== $after ) {
			$out[] = $after;
		}
	}

	return $out;
}

/* Testi di un pezzo di HTML: nome => testo. "2" = terzo testo, "a0" = primo testo alternativo. */
function starter_lingue_html_texts( $html, $free = false ) {
	$out = array();

	foreach ( array_values( array_filter( starter_lingue_segments( $html, $free ), 'is_array' ) ) as $i => $text ) {
		$out[ (string) $i ] = $text[0];
	}

	preg_match_all( '/<img\b[^>]*?\salt="([^"]*)"/i', (string) $html, $m );

	foreach ( $m[1] as $i => $alt ) {
		if ( starter_lingue_wordy( $alt ) ) {
			$out[ 'a' . $i ] = html_entity_decode( $alt, ENT_QUOTES, 'UTF-8' );
		}
	}

	return $out;
}

function starter_lingue_html_put( $html, $name, $value, $free = false ) {
	$n = -1;

	if ( 'a' === $name[0] ) {
		return preg_replace_callback(
			'/(<img\b[^>]*?\salt=")([^"]*)(")/i',
			static function ( $m ) use ( &$n, $name, $value ) {
				return 'a' . ( ++$n ) === $name ? $m[1] . esc_attr( wp_strip_all_tags( $value ) ) . $m[3] : $m[0];
			},
			$html
		);
	}

	$out = '';

	foreach ( starter_lingue_segments( $html, $free ) as $part ) {
		$out .= is_array( $part ) ? ( (string) ( ++$n ) === $name ? $value : $part[0] ) : $part;
	}

	return $out;
}

/* Traduzione che torna da fuori: stessi tag dell'originale, altrimenti si chiudono quelli rimasti aperti. */
function starter_lingue_html_safe( $value, $source ) {
	$tags = static function ( $html ) {
		preg_match_all( '/<\/?[a-z][a-z0-9]*/i', (string) $html, $m );
		$list = array_map( 'strtolower', $m[0] );
		sort( $list );

		return $list;
	};

	$value = current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );
	$value = str_replace( array( '<!--', '-->' ), '', $value ); // Non deve poter chiudere un blocco.

	return $tags( $value ) === $tags( $source ) ? $value : force_balance_tags( $value );
}

/* ------------------------------------------------------------------ Testi dentro i blocchi */

/* Campi di testo di un blocco Starter: nome => [ testo, etichetta ]. */
function starter_lingue_block_fields( $node ) {
	$out    = array();
	$fields = starter_lingue_fields( $node['name'] );

	foreach ( (array) ( starter_lingue_attrs( $node )->data ?? array() ) as $key => $value ) {
		$field = '_' === substr( $key, 0, 1 ) ? array() : starter_lingue_field( $fields, $key );
		$type  = isset( $field['name'] ) ? ( $field['type'] ?? 'text' ) : '';

		if ( preg_match( '/class[ei]|css|ancora|shortcode/i', $key ) ) {
			continue; // Impostazioni tecniche, non testi.
		}

		if ( 'link' === $type ) {
			$value = is_object( $value ) ? ( $value->title ?? '' ) : '';
		} elseif ( ! in_array( $type, array( 'text', 'textarea', 'wysiwyg' ), true ) ) {
			continue;
		}

		if ( is_string( $value ) && starter_lingue_wordy( $value ) ) {
			$out[ $key ] = array( $value, $field['label'] );
		}
	}

	return $out;
}

/* Tutti i testi di una sezione: lista di [ path, kind (field|html), name, label, text ]. */
function starter_lingue_node_texts( $node, array $path = array() ) {
	$out = array();

	if ( is_string( $node ) ) {
		foreach ( starter_lingue_html_texts( $node, true ) as $name => $text ) {
			$out[] = array( $path, 'html', '0.' . $name, '', $text );
		}

		return $out;
	}

	if ( starter_lingue_has_data( $node ) ) {
		foreach ( starter_lingue_block_fields( $node ) as $key => list( $text, $label ) ) {
			$out[] = array( $path, 'field', $key, $label, $text );
		}
	} elseif ( ! in_array( $node['name'], array( 'shortcode', 'code', 'embed', 'core-embed' ), true ) ) {
		foreach ( $node['parts'] as $p => $part ) {
			if ( is_string( $part ) ) {
				foreach ( starter_lingue_html_texts( $part ) as $name => $text ) {
					$out[] = array( $path, 'html', $p . '.' . $name, starter_lingue_block_title( $node['name'] ), $text );
				}
			}
		}
	}

	foreach ( starter_lingue_kids( $node ) as $i => $kid ) {
		$out = array_merge( $out, starter_lingue_node_texts( $kid, array_merge( $path, array( $i ) ) ) );
	}

	return $out;
}

/* Testo nello stesso posto di un'altra versione della sezione; null se lì la struttura è diversa. */
function starter_lingue_node_text( $node, $like, array $path, $kind, $name ) {
	if ( is_string( $node ) || is_string( $like ) ) {
		$a = is_string( $node ) && is_string( $like ) ? starter_lingue_html_texts( $node, true ) : array();
		$n = substr( $name, 2 );

		return isset( $a[ $n ] ) && array_keys( $a ) === array_keys( starter_lingue_html_texts( $like, true ) ) ? $a[ $n ] : null;
	}

	$mine  = starter_lingue_at( $node, $path, $like );
	$model = starter_lingue_at( $like, $path );

	if ( ! is_array( $mine ) || $mine['name'] !== $model['name'] ) {
		return null;
	}

	if ( 'field' === $kind ) {
		$data  = starter_lingue_attrs( $mine )->data ?? new stdClass();
		$other = starter_lingue_attrs( $model )->data ?? new stdClass();

		if ( preg_match( '/^(.+?)_\d+_/', $name, $m ) && isset( $other->{$m[1]} ) && (int) ( $data->{$m[1]} ?? 0 ) !== (int) $other->{$m[1]} ) {
			return null; // Più o meno voci: il numero non indica più la stessa.
		}

		$value = $data->$name ?? '';

		return is_object( $value ) ? (string) ( $value->title ?? '' ) : ( is_string( $value ) ? $value : null );
	}

	list( $p, $n ) = explode( '.', $name );

	if ( ! isset( $mine['parts'][ $p ], $model['parts'][ $p ] ) || ! is_string( $mine['parts'][ $p ] ) ) {
		return null;
	}

	$a = starter_lingue_html_texts( $mine['parts'][ $p ] );

	return isset( $a[ $n ] ) && array_keys( $a ) === array_keys( starter_lingue_html_texts( $model['parts'][ $p ] ) ) ? $a[ $n ] : null;
}

function starter_lingue_node_write( $node, array $path, $kind, $name, $value ) {
	if ( is_string( $node ) ) {
		return starter_lingue_html_put( $node, substr( $name, 2 ), $value, true );
	}

	$place = starter_lingue_at( $node, $path );

	if ( 'field' === $kind ) {
		$attrs = starter_lingue_attrs( $place );

		if ( isset( $attrs->data->$name ) && is_object( $attrs->data->$name ) ) {
			$attrs->data->$name->title = wp_strip_all_tags( $value );
		} else {
			$attrs->data->$name = $value;
		}

		$place = starter_lingue_with_attrs( $place, $attrs );
	} else {
		list( $p, $n ) = explode( '.', $name );

		$place['parts'][ $p ] = starter_lingue_html_put( $place['parts'][ $p ], $n, $value );
	}

	return starter_lingue_put( $node, $path, $place );
}

/* ------------------------------------------------------------------ Righe di un contenuto */

/**
 * Tutti i testi di un contenuto: codice => [ label, source, value ('' = da tradurre), state, e "at" per riscriverlo ].
 * Le sezioni che nella traduzione non ci sono (tolte, o nuove e non ancora pareggiate) non compaiono.
 */
function starter_lingue_post_units( $original, $lang ) {
	$rows  = starter_lingue_rows( $original->ID );
	$row   = isset( $rows[ $lang ] ) && 'trash' !== $rows[ $lang ]->post_status ? $rows[ $lang ] : null;
	$tr    = $row ? get_post( (int) $row->translation_id ) : null;
	$base  = $row ? starter_lingue_memory( $row ) : null;
	$units = array();

	$add = static function ( $code, $label, $source, $value, $before, $at ) use ( &$units, $original, $tr ) {
		$source = starter_lingue_text_norm( $source );
		$value  = starter_lingue_text_norm( $value );

		if ( ! starter_lingue_wordy( $source ) ) {
			return;
		}

		$same  = $tr && '' !== $value && $value === $source;
		$value = $same ? '' : $value;
		$state = '' === $value ? ( $same ? 'same' : 'missing' ) : ( null !== $before && starter_lingue_text_norm( $before ) !== $source ? 'outdated' : 'ok' );

		$units[ "p/{$original->ID}/$code" ] = compact( 'label', 'source', 'value', 'state', 'at' );
	};

	$add( 'titolo', __( 'Titolo', 'starter-lingue' ), $original->post_title, $tr ? $tr->post_title : '', $base ? $base['t'] : null, array( 'post', 'title' ) );
	$add( 'riassunto', __( 'Riassunto', 'starter-lingue' ), $original->post_excerpt, $tr ? $tr->post_excerpt : '', $base ? $base['e'] : null, array( 'post', 'excerpt' ) );

	// Indirizzo (la home non ne ha). Facoltativo: se resta vuoto nasce dal titolo tradotto. Alfabeti non latini: si leggono per esteso.
	$slug = urldecode( $original->post_name );

	if ( (int) get_option( 'page_on_front' ) !== $original->ID && starter_lingue_wordy( $slug ) ) {
		$units[ "p/{$original->ID}/slug" ] = array(
			'label'  => __( 'Indirizzo della pagina (facoltativo: vuoto = dal titolo)', 'starter-lingue' ),
			'source' => $slug,
			'value'  => $row ? urldecode( $row->slug ) : '',
			'state'  => ! $row ? 'missing' : ( $row->slug_auto ? 'ready' : 'ok' ),
			'at'     => array( 'slug' ),
		);
	}

	foreach ( array(
		'starter_eyebrow'       => __( 'Occhiello', 'starter-lingue' ),
		'_yoast_wpseo_title'    => __( 'Titolo SEO', 'starter-lingue' ),
		'_yoast_wpseo_metadesc' => __( 'Meta description', 'starter-lingue' ),
	) as $key => $label ) {
		$add( 'meta/' . $key, $label, (string) get_post_meta( $original->ID, $key, true ), $tr ? (string) get_post_meta( $tr->ID, $key, true ) : '', null, array( 'meta', $key ) );
	}

	// Descrizione di Yoast che manca anche nell'originale: la riga c'è lo stesso, vuota, così si può scrivere dal file.
	$desc = "p/{$original->ID}/meta/_yoast_wpseo_metadesc";

	if ( ! isset( $units[ $desc ] ) && defined( 'WPSEO_VERSION' ) && '' === trim( (string) get_post_meta( $original->ID, '_yoast_wpseo_metadesc', true ) ) ) {
		$value = $tr ? starter_lingue_text_norm( (string) get_post_meta( $tr->ID, '_yoast_wpseo_metadesc', true ) ) : '';

		$units[ $desc ] = array(
			'label'  => __( 'Meta description', 'starter-lingue' ),
			'source' => '',
			'value'  => $value,
			'state'  => '' === $value ? 'empty' : 'ok',
			'at'     => array( 'meta', '_yoast_wpseo_metadesc' ),
		);
	}

	// Campi della scheda.
	$state = $row ? starter_lingue_fields_state( $original->ID, $tr->ID, $lang ) : array();

	foreach ( starter_lingue_fields_of( $original->ID ) as $key => $field ) {
		$mine = isset( $state[ $key ] ) ? $state[ $key ] : array( starter_lingue_ready( $field['source'], $lang ), 'ready' );
		$mine = '' === $mine[0] ? array( '', 'missing' ) : $mine;

		if ( starter_lingue_wordy( $field['source'] ) ) {
			$units[ "p/{$original->ID}/campo/$key" ] = array(
				'label'  => $field['label'],
				'source' => $field['source'],
				'value'  => $mine[0],
				'state'  => 'new' === $mine[1] ? 'missing' : $mine[1],
				'at'     => array( 'campo', $key ),
			);
		}
	}

	// Blocchi.
	$now     = starter_lingue_sections( $original->post_content );
	$compare = $base && $tr ? starter_lingue_compare( $base, $original, $tr->post_content, $tr->post_title, $tr->post_excerpt ) : null;

	if ( ! $now || ( $tr && ! $compare ) ) {
		return $units;
	}

	// Testo libero, senza blocchi: non ha sigle, si accoppia per ordine.
	$loose  = $compare ? array_keys( array_filter( $compare['mine'], 'is_string' ) ) : array();
	$strings = array_keys( array_filter( $now, 'is_string' ) );

	foreach ( $now as $j => $node ) {
		$place = null;
		$old   = null;

		if ( $compare ) {
			$old = isset( $compare['pairs'][ $j ] ) ? $compare['base']['s'][ $compare['pairs'][ $j ] ]['n'] : null;

			if ( is_string( $node ) ) {
				$place = count( $loose ) === count( $strings ) ? $loose[ array_search( $j, $strings, true ) ] : null;
			} elseif ( isset( $compare['keys'][ $j ], $compare['places'][ $compare['keys'][ $j ] ] ) ) {
				$place = $compare['places'][ $compare['keys'][ $j ] ];
			}

			if ( null === $place ) {
				continue;
			}
		}

		$title = is_string( $node ) ? '' : starter_lingue_block_title( $node['name'] ) . ' · ';

		foreach ( starter_lingue_node_texts( $node ) as list( $path, $kind, $name, $label, $text ) ) {
			$value = $compare ? starter_lingue_node_text( $compare['mine'][ $place ], $node, $path, $kind, $name ) : '';

			if ( null === $value ) {
				continue;
			}

			$before = $old ? starter_lingue_node_text( $old, $node, $path, $kind, $name ) : null;
			$label  = trim( rtrim( $title, ' ·' ) === $label ? $label : $title . $label, ' ·' );

			$add( 'b/' . $j . '/' . implode( '.', $path ) . '/' . $name, '' !== $label ? $label : __( 'Testo', 'starter-lingue' ), $text, $value, $before, array( 'b', $place, $path, $kind, $name, $j ) );
		}
	}

	return $units;
}

/* Contenuti da esportare: pubblicati, più quelli che hanno già una traduzione. */
function starter_lingue_transfer_posts( $lang ) {
	global $wpdb;

	$types = starter_lingue_types();
	$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN " . starter_lingue_table() . ' t ON t.original_id = p.ID AND t.lang = %s WHERE p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND ( p.post_status = 'publish' OR ( t.translation_id IS NOT NULL AND p.post_status NOT IN ( 'trash', 'auto-draft' ) ) ) ORDER BY FIELD( p.post_type, 'page', 'post' ) DESC, p.post_type, p.menu_order, p.post_title", // phpcs:ignore WordPress.DB
			array_merge( array( $lang ), $types )
		)
	);

	return array_map( 'intval', $ids );
}

/* ------------------------------------------------------------------ Esporta */

function starter_lingue_export_rows( array $langs, $todo_only ) {
	$labels = array(
		'missing'  => __( 'Da tradurre', 'starter-lingue' ),
		'same'     => __( 'Come l\'originale', 'starter-lingue' ),
		'empty'    => __( 'Da scrivere', 'starter-lingue' ),
		'outdated' => __( 'Da aggiornare', 'starter-lingue' ),
		'ready'    => __( 'Già pronta', 'starter-lingue' ),
		'ok'       => __( 'Tradotto', 'starter-lingue' ),
	);
	$open   = array( 'missing', 'same', 'empty', 'outdated' );
	$names  = array_combine( $langs, array_map( 'starter_lingue_name', $langs ) );

	// Il ✓ si rovina se il file viene salvato senza UTF-8: così l'importazione se ne accorge.
	$rows = array( array_merge( array( __( 'Dove', 'starter-lingue' ), __( 'Stato', 'starter-lingue' ), starter_lingue_name( starter_lingue_default() ) ), array_values( $names ), array( 'starter-lingue:' . implode( ',', $langs ) . ':✓' ) ) );

	// Stesso testo nelle varie lingue = una riga sola. $found: codice e originale => [ codice, dove, originale, lingua => [ traduzione, stato ] ].
	$flush = static function ( array $found ) use ( &$rows, $labels, $open, $names, $todo_only ) {
		foreach ( $found as list( $code, $where, $source, $values ) ) {
			$states = array_column( $values, 1 );
			$todo   = array_filter(
				$values,
				static function ( $value ) use ( $open ) {
					return in_array( $value[1], $open, true );
				}
			);

			if ( ( $todo_only && ! $todo ) || max( array_map( 'strlen', array_merge( array( $source ), array_column( $values, 0 ) ) ) ) >= STARTER_LINGUE_CELL ) {
				continue;
			}

			if ( 1 === count( array_unique( $states ) ) ) {
				$state = $labels[ $states[0] ];
			} elseif ( ! $todo ) {
				$state = $labels['ok'];
			} else {
				$parts = array();

				foreach ( $todo as $lang => $value ) {
					$parts[] = $names[ $lang ] . ': ' . mb_strtolower( $labels[ $value[1] ] );
				}

				$state = implode( ', ', $parts );
			}

			$cells = array();

			foreach ( array_keys( $names ) as $lang ) {
				$cells[] = isset( $values[ $lang ] ) ? $values[ $lang ][0] : '';
			}

			$rows[] = array_merge( array( $where, $state, $source ), $cells, array( $code ) );
		}
	};

	foreach ( array_unique( array_merge( ...array_map( 'starter_lingue_transfer_posts', $langs ) ) ) as $id ) {
		$post  = get_post( $id );
		$type  = get_post_type_object( $post->post_type );
		$name  = ( $type ? $type->labels->singular_name : $post->post_type ) . ' «' . $post->post_title . '» → ';
		$found = array();

		foreach ( $langs as $lang ) {
			foreach ( starter_lingue_post_units( $post, $lang ) as $code => $unit ) {
				$key           = $code . "\n" . $unit['source'];
				$found[ $key ] = isset( $found[ $key ] ) ? $found[ $key ] : array( $code, $name . $unit['label'], $unit['source'], array() );

				$found[ $key ][3][ $lang ] = array( $unit['value'], $unit['state'] );
			}
		}

		$flush( $found );
	}

	$found = array();

	foreach ( $langs as $lang ) {
		foreach ( starter_lingue_text_groups( $lang ) as $group ) {
			foreach ( $group[1] as $name => $text ) {
				list( $value, $state ) = starter_lingue_text_state( $name, $text, $lang );

				$key           = $name . "\n" . $text['source'];
				$found[ $key ] = isset( $found[ $key ] ) ? $found[ $key ] : array( 't/' . $name, $group[0] . ( '' !== $text['label'] ? ' → ' . $text['label'] : '' ), $text['source'], array() );

				$found[ $key ][3][ $lang ] = array( 'ready' === $state ? $text['default'] : $value, $state );
			}
		}
	}

	$flush( $found );

	return $rows;
}

add_action(
	'admin_post_starter_lingue_esporta',
	static function () {
		check_admin_referer( 'starter_lingue_esporta' );

		// Senza lingua: tutte insieme, una colonna per ognuna.
		$langs = isset( $_GET['lingua'] ) ? array_values( array_intersect( starter_lingue_others(), array( sanitize_key( $_GET['lingua'] ) ) ) ) : starter_lingue_others();

		if ( ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'edit_others_pages' ) || ! $langs ) {
			wp_die( esc_html__( 'Non puoi esportare le traduzioni.', 'starter-lingue' ), 403 );
		}

		wp_raise_memory_limit( 'admin' );
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions

		$todo = ! empty( $_GET['mancanti'] );
		$rows = starter_lingue_with(
			starter_lingue_default(),
			static function () use ( $langs, $todo ) {
				return starter_lingue_export_rows( $langs, $todo );
			}
		);

		if ( count( $rows ) < 2 ) {
			wp_die( esc_html__( 'Non c\'è niente da tradurre o aggiornare: le traduzioni sono complete.', 'starter-lingue' ), esc_html__( 'Traduzioni complete', 'starter-lingue' ), array( 'response' => 200 ) );
		}

		$file = starter_lingue_csv_write( $rows );

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="traduzioni-' . implode( '-', $langs ) . '-' . sanitize_title( get_bloginfo( 'name' ) ) . '-' . wp_date( 'Y-m-d' ) . ( $todo ? '-da-tradurre' : '' ) . '.csv"' );
		header( 'Content-Length: ' . strlen( $file ) );
		echo $file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
);

/* ------------------------------------------------------------------ Importa */

/*
 * Accoppia le righe del file ai testi di adesso. Prima per codice e originale uguali; se una sezione si è spostata, per originale.
 * Restituisce codice di adesso => traduzione, solo dove cambia qualcosa, e quante righe non hanno più un posto.
 */
function starter_lingue_import_pick( array $lines, array $units ) {
	$todo = array();
	$lost = 0;
	$done = array();
	$by   = array();

	// Un indirizzo si accoppia solo con un indirizzo ("contatti" può essere anche un testo).
	$kind = static function ( $code ) {
		return preg_match( '#^p/\d+/slug$#', $code ) ? 'slug|' : '|';
	};

	foreach ( $units as $code => $unit ) {
		if ( '' !== $unit['source'] ) {
			$by[ $kind( $code ) . $unit['source'] ][] = $code;
		}
	}

	foreach ( $lines as $code => list( $source, $value ) ) {
		// Originale vuoto nel file o sul sito (descrizione di Yoast): non c'è niente che possa essere cambiato.
		if ( isset( $units[ $code ] ) && ( $units[ $code ]['source'] === $source || '' === $source || '' === $units[ $code ]['source'] ) ) {
			$done[ $code ] = $value;
			unset( $lines[ $code ] );
		}
	}

	foreach ( $lines as $from => list( $source, $value ) ) {
		$found = false;
		$like  = $kind( $from ) . $source;

		foreach ( isset( $by[ $like ] ) ? $by[ $like ] : array() as $code ) {
			$found = true;

			if ( ! isset( $done[ $code ] ) ) {
				$done[ $code ] = $value;
			}
		}

		$lost += $found ? 0 : 1;
	}

	foreach ( $done as $code => $value ) {
		// Il confronto va fatto col testo come verrebbe salvato, non con quello scritto nel file.
		if ( isset( $units[ $code ]['at'] ) && 'slug' === $units[ $code ]['at'][0] ) {
			$value = urldecode( sanitize_title( $value ) );

			if ( '' === $value || $value === $units[ $code ]['value'] ) {
				continue;
			}

			$todo[ $code ] = $value; // Anche uguale all'originale: un indirizzo può esserlo.
			continue;
		}

		if ( isset( $units[ $code ]['at'] ) && ! in_array( $units[ $code ]['at'][0], array( 'meta', 'campo' ), true ) ) {
			$value = starter_lingue_html_safe( $value, $units[ $code ]['source'] );
		}

		// Già così: niente da fare, a meno che fosse segnato da aggiornare e chi traduce l'abbia confermato cambiandolo.
		if ( $value !== $units[ $code ]['value'] && $value !== $units[ $code ]['source'] ) {
			$todo[ $code ] = $value;
		}
	}

	return array( $todo, $lost );
}

/* Scrive le traduzioni in un contenuto; se la traduzione non c'è la crea in bozza. */
function starter_lingue_import_post( $original, $lang, array $lines ) {
	$rows = starter_lingue_rows( $original->ID );

	if ( ! isset( $rows[ $lang ] ) ) {
		$id = starter_lingue_create( $original->ID, $lang, true );

		if ( is_wp_error( $id ) ) {
			return $id;
		}
	}

	$row   = starter_lingue_rows( $original->ID, true )[ $lang ];
	$tr    = get_post( (int) $row->translation_id );
	$units = starter_lingue_post_units( $original, $lang );

	if ( ! current_user_can( 'edit_post', $tr->ID ) ) {
		return new WP_Error( 'starter_lingue', __( 'Non puoi modificare questa traduzione.', 'starter-lingue' ) );
	}

	list( $todo ) = starter_lingue_import_pick( $lines, $units );

	$post   = array();
	$fields = array();
	$seen   = array(); // Modifiche dell'originale che questa importazione ha recepito.
	$mine   = starter_lingue_sections( $tr->post_content, true );
	$blocks = false;

	foreach ( $todo as $code => $value ) {
		$unit = $units[ $code ];
		$at   = $unit['at'];

		if ( 'post' === $at[0] ) {
			$post[ 'post_' . $at[1] ] = starter_lingue_html_safe( $value, $unit['source'] );
			$seen[]                   = 'post|' . $at[1][0];
		} elseif ( 'meta' === $at[0] ) {
			update_post_meta( $tr->ID, $at[1], wp_slash( sanitize_textarea_field( $value ) ) );
		} elseif ( 'slug' === $at[0] ) {
			starter_lingue_set_slug( $tr->ID, $value, false );
		} elseif ( 'campo' === $at[0] ) {
			$fields[ $at[1] ] = $value;
		} else {
			list( , $place, $path, $kind, $name ) = $at;

			$mine[ $place ] = starter_lingue_node_write( $mine[ $place ], $path, $kind, $name, starter_lingue_html_safe( $value, $unit['source'] ) );
			$seen[]         = '|' . implode( '.', $path ) . '|' . $kind . '|' . ( 'field' === $kind ? $name : '' );
			$blocks         = true;
		}
	}

	if ( $blocks ) {
		$post['post_content'] = starter_lingue_join( $mine );
	}

	if ( $fields ) {
		starter_lingue_fields_save( $row, $fields );
	}

	// Anche con i soli campi: aggiorna la data, svuota la cache della pagina e lascia una revisione.
	$done = wp_update_post( wp_slash( array( 'ID' => $tr->ID ) + $post ), true );

	if ( is_wp_error( $done ) ) {
		return $done;
	}

	// Testi che erano "da aggiornare" e ora sono a posto: si toglie l'avviso, uno per uno.
	$outdated = array_filter(
		array_intersect_key( $units, $todo ),
		static function ( $unit ) {
			return 'outdated' === $unit['state'] && 'campo' !== $unit['at'][0];
		}
	);

	if ( $outdated ) {
		$base = starter_lingue_memory( $row );

		for ( $turn = 0; $turn < 200; $turn++ ) {
			$post    = get_post( $tr->ID );
			$compare = starter_lingue_compare( $base, $original, $post->post_content, $post->post_title, $post->post_excerpt );
			$next    = null;

			foreach ( $compare ? $compare['changes'] : array() as $change ) {
				foreach ( $seen as $end ) {
					if ( 'edit' === $change['type'] && substr( $change['id'], -strlen( $end ) ) === $end ) {
						$next = $change['id'];
						break 2;
					}
				}
			}

			$act = $next ? starter_lingue_act( $compare, 'archivia', $next ) : null;

			if ( ! $act ) {
				break;
			}

			$base = $act['base'];
		}

		starter_lingue_save_base( $tr->ID, $base );
	}

	starter_lingue_pending( starter_lingue_rows( $original->ID, true )[ $lang ] );

	return count( $todo );
}

/**
 * Importa un file esportato, con una o più lingue. Con $dry conta soltanto.
 *
 * @return array|WP_Error Una voce per lingua accesa (vedi starter_lingue_import_lang()), "spente"
 * (le lingue del file che il sito non ha) e "originali" (descrizioni di Yoast aggiunte ai contenuti originali).
 */
function starter_lingue_import( array $rows, $dry ) {
	$head  = array_map( 'trim', isset( $rows[0] ) ? $rows[0] : array() );
	$last  = count( $head ) - 1;
	$langs = preg_match( '/^starter-lingue:([a-z,]+):/', $last > 3 ? $head[ $last ] : '', $m ) ? explode( ',', $m[1] ) : array();

	if ( ! $langs || 3 + count( $langs ) !== $last ) {
		return new WP_Error( 'starter_lingue', __( 'Questo file non viene da "Esporta", oppure sono state tolte la prima riga o delle colonne.', 'starter-lingue' ) );
	}

	$on  = array_intersect( $langs, starter_lingue_others() );
	$out = array(
		'spente'    => array_diff( $langs, $on ),
		'originali' => 0,
	);

	if ( ! $on ) {
		/* translators: %s: lingue. */
		return new WP_Error( 'starter_lingue', sprintf( __( 'Nel file c\'è: %s. Sul sito non è accesa.', 'starter-lingue' ), implode( ', ', array_map( 'starter_lingue_name', $langs ) ) ) );
	}

	// L'importazione non tocca mai gli originali, tranne la descrizione di Yoast dove manca: se nel file è stata scritta, si aggiunge.
	foreach ( array_slice( $rows, 1 ) as $row ) {
		$text = sanitize_textarea_field( $row[2] ?? '' );

		if ( '' === $text || ! preg_match( '#^p/(\d+)/meta/_yoast_wpseo_metadesc$#', trim( $row[ $last ] ?? '' ), $m ) ) {
			continue;
		}

		$post = get_post( (int) $m[1] );

		if ( ! $post || ! in_array( $post->post_type, starter_lingue_types(), true ) || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) || '' !== trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ) ) ) {
			continue;
		}

		++$out['originali'];

		if ( ! $dry ) {
			update_post_meta( $post->ID, '_yoast_wpseo_metadesc', wp_slash( $text ) );
			wp_update_post( array( 'ID' => $post->ID ) ); // Yoast aggiorna i suoi dati solo quando il contenuto si salva.
		}
	}

	foreach ( $on as $i => $lang ) {
		$lines = array();

		foreach ( array_slice( $rows, 1 ) as $row ) {
			$lines[] = array( $row[ $last ] ?? '', $row[2] ?? '', $row[ 3 + $i ] ?? '' );
		}

		$out[ $lang ] = starter_lingue_import_lang( $lang, $lines, $dry );
	}

	if ( ! $dry && ( $out['originali'] || array_sum( array_column( array_intersect_key( $out, array_flip( $on ) ), 'testi' ) ) ) ) {
		do_action( 'litespeed_purge_all' );
	}

	return $out;
}

/* Una lingua. $lines: [ codice, originale, traduzione ]. Restituisce testi, contenuti, nuovi, persi, errori. */
function starter_lingue_import_lang( $lang, array $lines, $dry ) {
	$posts = array();
	$texts = array();
	$out   = array(
		'testi'     => 0,
		'contenuti' => 0,
		'nuovi'     => 0,
		'persi'     => 0,
		'errori'    => array(),
	);

	foreach ( $lines as list( $code, $source, $value ) ) {
		$code = trim( $code );
		$line = array( starter_lingue_text_norm( $source ), starter_lingue_text_norm( $value ) );

		if ( '' === $code || '' === $line[1] ) {
			continue; // Casella lasciata vuota: resta tutto com'è.
		}

		if ( preg_match( '#^p/(\d+)/#', $code, $m ) ) {
			$posts[ (int) $m[1] ][ $code ] = $line;
		} elseif ( 0 === strpos( $code, 't/' ) ) {
			$texts[ $code ] = $line;
		}
	}

	foreach ( $posts as $id => $mine ) {
		$original = get_post( $id );

		if ( ! $original || ! in_array( $original->post_type, starter_lingue_types(), true ) || 'trash' === $original->post_status ) {
			$out['persi'] += count( $mine );
			continue;
		}

		$has                 = isset( starter_lingue_rows( $id )[ $lang ] );
		list( $todo, $lost ) = starter_lingue_import_pick( $mine, starter_lingue_post_units( $original, $lang ) );
		$out['persi']       += $lost;

		if ( ! $todo ) {
			continue;
		}

		if ( ! $dry ) {
			$done = starter_lingue_import_post( $original, $lang, $mine );

			if ( is_wp_error( $done ) ) {
				$out['errori'][] = $original->post_title . ': ' . $done->get_error_message();
				continue;
			}
		}

		$out['testi'] += count( $todo );
		++$out['contenuti'];
		$out['nuovi'] += $has ? 0 : 1;
	}

	if ( $texts ) {
		$units = array();

		foreach ( starter_lingue_text_groups( $lang ) as $group ) {
			foreach ( $group[1] as $name => $text ) {
				list( $value, $state ) = starter_lingue_text_state( $name, $text, $lang );

				$units[ 't/' . $name ] = array(
					'source' => starter_lingue_text_norm( $text['source'] ),
					'value'  => starter_lingue_text_norm( 'ready' === $state ? $text['default'] : $value ),
				);
			}
		}

		list( $todo, $lost ) = starter_lingue_import_pick( $texts, $units );
		$out['persi']       += $lost;
		$out['testi']       += count( $todo );

		if ( $todo && ! $dry ) {
			$changes = array();

			foreach ( $todo as $code => $value ) {
				$changes[ substr( $code, 2 ) ] = starter_lingue_html_safe( $value, $units[ $code ]['source'] );
			}

			starter_lingue_save_texts( $lang, $changes );
		}
	}

	return $out;
}

add_action(
	'wp_ajax_starter_lingue_importa',
	static function () {
		check_ajax_referer( 'starter_lingue_importa' );

		if ( ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'edit_others_pages' ) ) {
			wp_send_json_error( __( 'Non puoi importare traduzioni.', 'starter-lingue' ), 403 );
		}

		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( __( 'Il file non è arrivato: forse è troppo grande per questo server.', 'starter-lingue' ), 400 );
		}

		wp_raise_memory_limit( 'admin' );
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions

		$rows = starter_lingue_csv_read( $file['tmp_name'] );
		$dry  = empty( $_POST['conferma'] );
		$done = is_wp_error( $rows ) ? $rows : starter_lingue_with(
			starter_lingue_default(),
			static function () use ( $rows, $dry ) {
				return starter_lingue_import( $rows, $dry );
			}
		);

		if ( is_wp_error( $done ) ) {
			wp_send_json_error( $done->get_error_message(), 400 );
		}

		$off  = $done['spente'];
		$base = $done['originali'];
		$done = array_diff_key( $done, array( 'spente' => 0, 'originali' => 0 ) );
		$sum  = static function ( $key ) use ( $done ) {
			return array_sum( array_column( $done, $key ) );
		};
		$say  = $sum( 'testi' ) + $base ? array() : array( __( 'Niente da importare: il sito ha già questi testi.', 'starter-lingue' ) );

		foreach ( $done as $lang => $result ) {
			if ( $result['testi'] ) {
				/* translators: 1: quanti testi, 2: lingua. */
				$say[] = sprintf( $dry ? _n( '%1$d testo da aggiornare in %2$s.', '%1$d testi da aggiornare in %2$s.', $result['testi'], 'starter-lingue' ) : _n( '%1$d testo importato in %2$s.', '%1$d testi importati in %2$s.', $result['testi'], 'starter-lingue' ), $result['testi'], mb_strtolower( starter_lingue_name( $lang ) ) );
			}
		}

		if ( $base ) {
			/* translators: 1: quante descrizioni, 2: lingua principale. */
			$say[] = sprintf( _n( '%1$d descrizione di Yoast che mancava in %2$s.', '%1$d descrizioni di Yoast che mancavano in %2$s.', $base, 'starter-lingue' ), $base, mb_strtolower( starter_lingue_name( starter_lingue_default() ) ) );
		}

		if ( $sum( 'nuovi' ) ) {
			/* translators: %d: quante traduzioni. */
			$say[] = sprintf( _n( '%d pagina nuova, in bozza: la pubblichi tu quando vuoi.', '%d pagine nuove, in bozza: le pubblichi tu quando vuoi.', $sum( 'nuovi' ), 'starter-lingue' ), $sum( 'nuovi' ) );
		}

		if ( $sum( 'persi' ) ) {
			/* translators: %d: quante righe. */
			$say[] = sprintf( _n( '%d testo saltato: l\'originale nel frattempo è cambiato o non c\'è più.', '%d testi saltati: l\'originale nel frattempo è cambiato o non c\'è più.', $sum( 'persi' ), 'starter-lingue' ), $sum( 'persi' ) );
		}

		if ( $off ) {
			/* translators: %s: lingue. */
			$say[] = sprintf( __( 'Colonne saltate, lingua non accesa: %s.', 'starter-lingue' ), implode( ', ', array_map( 'starter_lingue_name', $off ) ) );
		}

		wp_send_json_success(
			array(
				'testo' => implode( ' ', array_merge( $say, ...array_values( array_column( $done, 'errori' ) ) ) ),
				'testi' => $sum( 'testi' ) + $base,
			)
		);
	}
);

/* ------------------------------------------------------------------ Personalizza → Opzioni → Traduzioni */

add_action(
	'customize_register',
	static function ( $wp_customize ) {
		class Starter_Lingue_Transfer_Control extends WP_Customize_Control {
			public $type = 'starter_lingue_transfer';

			public function render_content() {
				echo '<div class="starter-lingue-io" style="border-top:1px solid #dcdcde;margin-top:8px;padding-top:14px"><span class="customize-control-title">' . esc_html__( 'Esporta', 'starter-lingue' ) . '</span>';
				echo '<span class="description customize-control-description">' . esc_html__( 'Un file CSV con tutti i testi del sito e le traduzioni che ci sono già, da mandare a chi traduce.', 'starter-lingue' ) . '</span>';
				echo '<p style="margin:8px 0"><label><input type="checkbox" data-mancanti> ' . esc_html__( 'Solo quelli da tradurre o aggiornare', 'starter-lingue' ) . '</label></p>';

				if ( count( starter_lingue_others() ) > 1 ) {
					printf(
						'<p style="margin:0 0 8px"><a class="button button-primary" data-esporta href="%s">%s</a></p>',
						esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=starter_lingue_esporta' ), 'starter_lingue_esporta' ) ),
						esc_html__( 'Tutte le lingue', 'starter-lingue' )
					);
				}

				foreach ( starter_lingue_others() as $code ) {
					printf(
						'<a class="button" style="display:inline-flex;align-items:center;gap:8px;margin:0 6px 6px 0" data-esporta href="%s">%s %s</a>',
						esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=starter_lingue_esporta&lingua=' . $code ), 'starter_lingue_esporta' ) ),
						starter_lingue_flag( $code ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						esc_html( starter_lingue_name( $code ) )
					);
				}

				echo '<p class="description" style="margin:8px 0 0"><strong>' . esc_html__( 'Importante:', 'starter-lingue' ) . '</strong> ' . esc_html__( 'chi traduce compila la colonna della sua lingua e salva il file come "CSV UTF-8". Con gli altri formati accenti e alfabeti diversi si rovinano.', 'starter-lingue' ) . '</p>';
				echo '<span class="customize-control-title" style="margin-top:16px">' . esc_html__( 'Importa', 'starter-lingue' ) . '</span>';
				echo '<span class="description customize-control-description">' . esc_html__( 'Ricarica il file compilato: le pagine che mancano si creano in bozza, le altre si aggiornano. Prima di cambiare qualcosa ti dico che cosa ho trovato.', 'starter-lingue' ) . '</span>';
				echo '<p style="margin:8px 0"><label><span class="screen-reader-text">' . esc_html__( 'File CSV da importare', 'starter-lingue' ) . '</span><input type="file" accept=".csv,text/csv" data-file style="max-width:100%"></label></p>';
				echo '<p data-esito role="status" style="margin:8px 0"></p>';
				echo '<button type="button" class="button button-primary" data-conferma hidden>' . esc_html__( 'Importa', 'starter-lingue' ) . '</button></div>';
			}
		}

		if ( starter_lingue_enabled() ) {
			$wp_customize->add_control(
				new Starter_Lingue_Transfer_Control(
					$wp_customize,
					'starter_lingue_transfer',
					array(
						'section'  => 'starter_lingue',
						'settings' => array(),
						'priority' => 50,
					)
				)
			);
		}
	},
	31
);

add_action(
	'customize_controls_enqueue_scripts',
	static function () {
		wp_enqueue_script( 'starter-lingue-transfer', STARTER_LINGUE_URL . 'assets/transfer.js', array( 'customize-controls' ), (string) filemtime( STARTER_LINGUE_DIR . 'assets/transfer.js' ), true );
		wp_localize_script(
			'starter-lingue-transfer',
			'starterLingueTransfer',
			array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'starter_lingue_importa' ),
				'attesa' => __( 'Leggo il file…', 'starter-lingue' ),
				'importo' => __( 'Importo…', 'starter-lingue' ),
				'errore' => __( 'Qualcosa è andato storto. Riprova.', 'starter-lingue' ),
			)
		);
	}
);
