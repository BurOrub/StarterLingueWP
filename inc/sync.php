<?php
/**
 * Confronto tra l'originale e la traduzione: che cosa è cambiato dall'ultima volta, "Pareggia le sezioni", "Riporta", "Archivia".
 *
 * Ogni traduzione conserva (meta _starter_lingue_base) l'originale com'era l'ultima volta che le due pagine erano pari: una lista di
 * sezioni (blocchi di primo livello), ognuna con una sigla. La stessa sigla è scritta nel blocco tradotto (attributo metadata), così la
 * coppia si riconosce anche se i testi sono tradotti o le sezioni spostate. I blocchi senza sigla esistono solo nella traduzione: non si
 * toccano mai. L'originale non viene mai modificato.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_BASE = '_starter_lingue_base';

/* ------------------------------------------------------------------ Albero dei blocchi (senza perdere un carattere) */

/*
 * Testo => lista di nodi. Un nodo è array( name, attrs (JSON com'è scritto), void, parts ); il testo fuori dai blocchi resta una stringa.
 * Non si usa parse_blocks(): riscrivendo i blocchi trasforma gli {} vuoti in [].
 */
function starter_lingue_tree( $html ) {
	$pattern = '/<!--\s+(?P<closer>\/)?wp:(?P<name>(?:[a-z][a-z0-9_-]*\/)?[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';
	$stack   = array( array( 'parts' => array() ) );
	$offset  = 0;

	if ( false === preg_match_all( $pattern, $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	foreach ( $found as $m ) {
		$top  = count( $stack ) - 1;
		$text = substr( $html, $offset, $m[0][1] - $offset );

		if ( '' !== $text ) {
			$stack[ $top ]['parts'][] = $text;
		}

		$offset = $m[0][1] + strlen( $m[0][0] );

		if ( '' !== (string) $m['closer'][0] ) {
			if ( $top < 1 ) {
				return null; // Blocchi scritti male: meglio non toccare niente.
			}

			$node                           = array_pop( $stack );
			$stack[ $top - 1 ]['parts'][] = $node;
			continue;
		}

		$node = array(
			'name'  => $m['name'][0],
			'attrs' => trim( (string) ( $m['attrs'][0] ?? '' ) ),
			'void'  => '' !== (string) ( $m['void'][0] ?? '' ),
			'parts' => array(),
		);

		if ( $node['void'] ) {
			$stack[ $top ]['parts'][] = $node;
		} else {
			$stack[] = $node;
		}
	}

	if ( count( $stack ) > 1 ) {
		return null;
	}

	if ( '' !== substr( $html, $offset ) ) {
		$stack[0]['parts'][] = substr( $html, $offset );
	}

	return $stack[0]['parts'];
}

function starter_lingue_untree( $node ) {
	if ( is_string( $node ) ) {
		return $node;
	}

	$open = '<!-- wp:' . $node['name'] . ' ' . ( '' !== $node['attrs'] ? $node['attrs'] . ' ' : '' );

	return $node['void'] ? $open . '/-->' : $open . '-->' . implode( '', array_map( 'starter_lingue_untree', $node['parts'] ) ) . '<!-- /wp:' . $node['name'] . ' -->';
}

/* Le sezioni di una pagina: i blocchi di primo livello. I paragrafi vuoti lasciati dall'editor contano solo se $all. */
function starter_lingue_sections( $html, $all = false ) {
	$tree = starter_lingue_tree( (string) $html );

	if ( null === $tree ) {
		return null;
	}

	return array_values(
		array_filter(
			$tree,
			static function ( $node ) use ( $all ) {
				if ( is_string( $node ) ) {
					return '' !== trim( $node );
				}

				return $all || 'paragraph' !== $node['name'] || '' !== trim( wp_strip_all_tags( implode( '', array_filter( $node['parts'], 'is_string' ) ) ) );
			}
		)
	);
}

function starter_lingue_join( array $nodes ) {
	return implode( "\n\n", array_map( 'trim', array_map( 'starter_lingue_untree', $nodes ) ) );
}

function starter_lingue_attrs( $node ) {
	$attrs = is_array( $node ) && '' !== $node['attrs'] ? json_decode( $node['attrs'] ) : null;

	return $attrs instanceof stdClass ? $attrs : new stdClass();
}

function starter_lingue_with_attrs( $node, $attrs ) {
	$node['attrs'] = (array) $attrs ? serialize_block_attributes( $attrs ) : '';

	return $node;
}

/* Sigla della sezione. */
function starter_lingue_key( $node ) {
	$attrs = starter_lingue_attrs( $node );

	return isset( $attrs->metadata->starterLingue ) && is_string( $attrs->metadata->starterLingue ) ? $attrs->metadata->starterLingue : '';
}

function starter_lingue_set_key( $node, $key ) {
	if ( ! is_array( $node ) || starter_lingue_key( $node ) === $key ) {
		return $node;
	}

	$attrs = starter_lingue_attrs( $node );

	if ( ! isset( $attrs->metadata ) || ! $attrs->metadata instanceof stdClass ) {
		$attrs->metadata = new stdClass();
	}

	$attrs->metadata->starterLingue = $key;

	return starter_lingue_with_attrs( $node, $attrs );
}

function starter_lingue_new_key() {
	return strtolower( wp_generate_password( 10, false ) );
}

function starter_lingue_kids( $node ) {
	return is_array( $node ) ? array_values( array_filter( $node['parts'], 'is_array' ) ) : array();
}

/* Lo stesso contenitore con altri blocchi dentro. */
function starter_lingue_wrap( $node, array $kids ) {
	if ( ! starter_lingue_kids( $node ) && ! $kids ) {
		return $node;
	}

	$first = reset( $node['parts'] );
	$last  = end( $node['parts'] );
	$parts = array( is_string( $first ) ? $first : '' );

	foreach ( $kids as $i => $kid ) {
		if ( $i ) {
			$parts[] = "\n\n";
		}
		$parts[] = $kid;
	}

	$parts[]       = is_string( $last ) && count( $node['parts'] ) > 1 ? $last : '';
	$node['parts'] = $parts;
	$node['void']  = false;

	return $node;
}

/* ------------------------------------------------------------------ Campi dei blocchi Starter */

function starter_lingue_fields( $name ) {
	if ( 'starter-theme/elenco-servizi' === $name && function_exists( 'starter_poc_fields' ) ) {
		return starter_poc_fields(); // Blocco in React, fuori dal registro degli altri.
	}

	$slug     = function_exists( 'starter_blocks_slug' ) ? starter_blocks_slug( $name ) : '';
	$registry = $slug ? starter_blocks_registry() : array();

	return $slug ? (array) ( $registry[ $slug ]['fields'] ?? array() ) : array();
}

/* Da "voci_2_titolo" al campo e alla sua etichetta ("Persone 3 · Titolo"). */
function starter_lingue_field( array $fields, $key, $prefix = '', $label = '' ) {
	foreach ( $fields as $field ) {
		$name = $prefix . ( $field['name'] ?? '' );

		if ( $name === $key ) {
			return array( 'label' => $label . ( $field['label'] ?? $key ) ) + $field;
		}

		if ( ! empty( $field['sub_fields'] ) && preg_match( '/^' . preg_quote( $name, '/' ) . '_(\d+)_/', $key, $m ) ) {
			return starter_lingue_field( $field['sub_fields'], $key, $m[0], $label . ( $field['label'] ?? $field['name'] ) . ' ' . ( $m[1] + 1 ) . ' · ' );
		}
	}

	return array(
		'label' => $label . $key,
		'type'  => 'text',
	);
}

/* Toglie ciò che non cambia niente: valori vuoti, ordine delle chiavi, numeri scritti come testo. */
function starter_lingue_clean( $value ) {
	if ( is_object( $value ) ) {
		$value = (array) $value;
	}

	if ( ! is_array( $value ) ) {
		return is_bool( $value ) ? ( $value ? '1' : '0' ) : trim( (string) $value );
	}

	$value = array_filter(
		array_map( 'starter_lingue_clean', $value ),
		static function ( $item ) {
			return '' !== $item && array() !== $item;
		}
	);

	if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
		ksort( $value );
	}

	return $value;
}

/* Campi di un blocco Starter che contano: senza riferimenti interni e senza i valori predefiniti che l'editor aggiunge da solo. */
function starter_lingue_data( $node ) {
	$attrs  = starter_lingue_attrs( $node );
	$fields = starter_lingue_fields( $node['name'] );
	$out    = array();

	foreach ( (array) ( $attrs->data ?? array() ) as $key => $value ) {
		if ( '_' === substr( $key, 0, 1 ) ) {
			continue;
		}

		$field   = starter_lingue_field( $fields, $key );
		$value   = starter_lingue_clean( $value );
		$default = starter_lingue_clean( $field['default_value'] ?? '' );

		if ( $value !== $default && ! ( ( '' === $value || array() === $value ) && ( '' === $default || array() === $default ) ) ) {
			$out[ $key ] = $value;
		}
	}

	ksort( $out );

	return $out;
}

function starter_lingue_has_data( $node ) {
	return isset( starter_lingue_attrs( $node )->data );
}

/* Attributi del blocco, senza i campi e la sigla. */
function starter_lingue_own( $node ) {
	$attrs = (array) starter_lingue_attrs( $node );

	if ( isset( $attrs['metadata']->starterLingue ) ) {
		$attrs['metadata'] = clone $attrs['metadata'];
		unset( $attrs['metadata']->starterLingue );
	}

	if ( isset( $attrs['data'] ) ) {
		unset( $attrs['data'], $attrs['name'], $attrs['mode'], $attrs['id'] );
	}

	return starter_lingue_clean( $attrs );
}

function starter_lingue_html( $node ) {
	return trim( preg_replace( '/\s+/', ' ', implode( ' ', array_filter( array_map( 'trim', array_filter( $node['parts'], 'is_string' ) ) ) ) ) );
}

/* Forma confrontabile di un blocco. */
function starter_lingue_canon( $node ) {
	if ( is_string( $node ) ) {
		return trim( preg_replace( '/\s+/', ' ', $node ) );
	}

	return array(
		$node['name'],
		starter_lingue_own( $node ),
		starter_lingue_has_data( $node ) ? starter_lingue_data( $node ) : array(),
		starter_lingue_html( $node ),
		array_map( 'starter_lingue_canon', starter_lingue_kids( $node ) ),
	);
}

/* ------------------------------------------------------------------ Accoppiare due liste */

/* Quanto si somigliano due forme, da 0 a 1 (parole in comune). */
function starter_lingue_likeness( $a, $b ) {
	$words = static function ( $value ) {
		$text = '';
		$list = array( $value );
		array_walk_recursive(
			$list,
			static function ( $item ) use ( &$text ) {
				$text .= ' ' . wp_strip_all_tags( str_replace( '<', ' <', $item ) );
			}
		);

		return array_count_values( (array) preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY ) );
	};
	$a     = $words( $a );
	$b     = $words( $b );
	$same  = 0;

	foreach ( $a as $word => $count ) {
		$same += min( $count, $b[ $word ] ?? 0 );
	}

	return 2 * $same / max( 1, array_sum( $a ) + array_sum( $b ) );
}

/* Migliore accoppiamento che rispetta l'ordine: indice in $new => indice in $old. */
function starter_lingue_in_order( array $old, array $new, $score ) {
	$n = count( $old );
	$m = count( $new );
	$t = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
	$w = array();

	for ( $i = $n - 1; $i >= 0; $i-- ) {
		for ( $j = $m - 1; $j >= 0; $j-- ) {
			$w[ $i ][ $j ] = $score( $old[ $i ], $new[ $j ] );
			$t[ $i ][ $j ] = max( $t[ $i + 1 ][ $j ], $t[ $i ][ $j + 1 ], $w[ $i ][ $j ] ? $w[ $i ][ $j ] + $t[ $i + 1 ][ $j + 1 ] : 0 );
		}
	}

	$pairs = array();
	$i     = 0;
	$j     = 0;

	while ( $i < $n && $j < $m ) {
		if ( $w[ $i ][ $j ] && abs( $t[ $i ][ $j ] - $w[ $i ][ $j ] - $t[ $i + 1 ][ $j + 1 ] ) < 1e-9 ) {
			$pairs[ $j++ ] = $i++;
		} elseif ( $t[ $i + 1 ][ $j ] >= $t[ $i ][ $j + 1 ] ) {
			++$i;
		} else {
			++$j;
		}
	}

	return $pairs;
}

/* Vecchia e nuova versione della stessa lista (forme): uguali, poi spostate, poi simili, poi dello stesso tipo nello stesso punto. */
function starter_lingue_match( array $old, array $new, array $old_types, array $new_types ) {
	$pairs = starter_lingue_in_order(
		$old,
		$new,
		static function ( $a, $b ) {
			return $a === $b ? 1 : 0;
		}
	);

	foreach ( $new as $j => $item ) {
		if ( ! isset( $pairs[ $j ] ) ) {
			foreach ( $old as $i => $other ) {
				if ( $item === $other && ! in_array( $i, $pairs, true ) ) {
					$pairs[ $j ] = $i;
					break;
				}
			}
		}
	}

	$scores = array();

	foreach ( $new as $j => $item ) {
		foreach ( $old as $i => $other ) {
			if ( ! isset( $pairs[ $j ] ) && ! in_array( $i, $pairs, true ) && $new_types[ $j ] === $old_types[ $i ] ) {
				$like = starter_lingue_likeness( $other, $item );

				if ( $like >= 0.4 ) {
					$scores[] = array( $like - abs( $i - $j ) / 1000, $i, $j );
				}
			}
		}
	}

	rsort( $scores );

	foreach ( $scores as list( , $i, $j ) ) {
		if ( ! isset( $pairs[ $j ] ) && ! in_array( $i, $pairs, true ) ) {
			$pairs[ $j ] = $i;
		}
	}

	foreach ( array_keys( $new ) as $j ) {
		if ( isset( $pairs[ $j ] ) ) {
			continue;
		}

		$from = -1;
		$to   = count( $old );

		for ( $k = $j - 1; $k >= 0; $k-- ) {
			if ( isset( $pairs[ $k ] ) ) {
				$from = $pairs[ $k ];
				break;
			}
		}

		for ( $k = $j + 1, $end = count( $new ); $k < $end; $k++ ) {
			if ( isset( $pairs[ $k ] ) ) {
				$to = $pairs[ $k ];
				break;
			}
		}

		for ( $i = $from + 1; $i < $to; $i++ ) {
			if ( $old_types[ $i ] === $new_types[ $j ] && ! in_array( $i, $pairs, true ) ) {
				$pairs[ $j ] = $i;
				break;
			}
		}
	}

	ksort( $pairs );

	return $pairs;
}

function starter_lingue_match_nodes( array $old, array $new ) {
	$type = static function ( $node ) {
		return is_string( $node ) ? '' : $node['name'];
	};

	return starter_lingue_match( array_map( 'starter_lingue_canon', $old ), array_map( 'starter_lingue_canon', $new ), array_map( $type, $old ), array_map( $type, $new ) );
}

/* ------------------------------------------------------------------ Elenchi dentro i blocchi (ripetitori) */

/* Voci di un ripetitore: lista di array( chiave senza numero => valore ); i riferimenti interni hanno "_" davanti. */
function starter_lingue_items( $data, $name ) {
	$items = array_fill( 0, max( 0, (int) ( $data->$name ?? 0 ) ), array() );

	foreach ( (array) $data as $key => $value ) {
		if ( preg_match( '/^(_?)' . preg_quote( $name, '/' ) . '_(\d+)_(.+)$/', $key, $m ) && isset( $items[ (int) $m[2] ] ) ) {
			$items[ (int) $m[2] ][ $m[1] . $m[3] ] = $value;
		}
	}

	return $items;
}

function starter_lingue_set_items( $data, $name, array $items ) {
	foreach ( array_keys( (array) $data ) as $key ) {
		if ( preg_match( '/^_?' . preg_quote( $name, '/' ) . '_\d+_/', $key ) ) {
			unset( $data->$key );
		}
	}

	$data->$name = count( $items );

	foreach ( $items as $i => $item ) {
		foreach ( $item as $key => $value ) {
			$ref        = '_' === substr( $key, 0, 1 );
			$full       = ( $ref ? '_' : '' ) . $name . '_' . $i . '_' . ( $ref ? substr( $key, 1 ) : $key );
			$data->$full = $value;
		}
	}

	return $data;
}

function starter_lingue_item_forms( array $items ) {
	return array_map(
		static function ( $item ) {
			$out = array();

			foreach ( $item as $key => $value ) {
				$value = starter_lingue_clean( $value );

				if ( '_' !== substr( $key, 0, 1 ) && '' !== $value && array() !== $value && 'auto' !== $value ) {
					$out[ $key ] = $value;
				}
			}
			ksort( $out );

			return $out;
		},
		$items
	);
}

function starter_lingue_match_items( array $old, array $new ) {
	$old = starter_lingue_item_forms( $old );
	$new = starter_lingue_item_forms( $new );

	return starter_lingue_match( $old, $new, array_fill( 0, count( $old ), 'x' ), array_fill( 0, count( $new ), 'x' ) );
}

/* Vero se le voci sono state aggiunte, tolte o spostate (e non solo ritoccate). */
function starter_lingue_items_moved( array $old, array $new ) {
	if ( count( $old ) !== count( $new ) ) {
		return true;
	}

	$old = starter_lingue_item_forms( $old );

	foreach ( starter_lingue_item_forms( $new ) as $i => $item ) {
		if ( $item !== $old[ $i ] && $item && in_array( $item, $old, true ) ) {
			return true;
		}
	}

	return false;
}

/* ------------------------------------------------------------------ Differenze dentro una sezione */

function starter_lingue_short( $text ) {
	$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', (string) $text ) ), ENT_QUOTES, 'UTF-8' ) ) );

	return mb_strlen( $text ) > 140 ? mb_substr( $text, 0, 140 ) . '…' : $text;
}

/* Valore di un campo in parole semplici. */
function starter_lingue_show( array $field, $value ) {
	$type = $field['type'] ?? 'text';

	if ( is_object( $value ) ) {
		$value = (array) $value;
	}

	if ( in_array( $type, array( 'image', 'file', 'gallery' ), true ) ) {
		$ids   = isset( $value['id'] ) || isset( $value['ID'] ) ? array( $value['id'] ?? $value['ID'] ) : (array) $value;
		$names = array();

		foreach ( array_filter( $ids, 'is_numeric' ) as $id ) {
			$names[] = wp_basename( (string) get_attached_file( (int) $id ) );
		}

		return starter_lingue_short( implode( ', ', array_filter( $names ) ) );
	}

	if ( is_array( $value ) ) {
		return isset( $value['url'] ) ? trim( starter_lingue_short( $value['title'] ?? '' ) . ' → ' . $value['url'], ' →' ) : starter_lingue_short( wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	if ( 'true_false' === $type ) {
		return $value && '0' !== (string) $value ? __( 'Sì', 'starter-lingue' ) : __( 'No', 'starter-lingue' );
	}

	return starter_lingue_short( $field['choices'][ (string) $value ] ?? $value );
}

function starter_lingue_block_title( $name ) {
	$type = WP_Block_Type_Registry::get_instance()->get_registered( false === strpos( $name, '/' ) ? 'core/' . $name : $name );

	return $type && $type->title ? $type->title : $name;
}

/* Nome della sezione con le prime parole, per distinguere due blocchi uguali. */
function starter_lingue_section_title( $node ) {
	if ( is_string( $node ) ) {
		return __( 'Testo', 'starter-lingue' ) . ' «' . mb_substr( starter_lingue_short( $node ), 0, 40 ) . '»';
	}

	$text = '';

	if ( starter_lingue_has_data( $node ) ) {
		$data = starter_lingue_data( $node );

		foreach ( array( 'titolo', 'occhiello', 'voci_0_titolo', 'voci_0_occhiello', 'testo' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				$text = starter_lingue_short( $data[ $key ] );
				break;
			}
		}
	}

	if ( '' === $text ) {
		$text = starter_lingue_short( preg_replace( '/<!--.*?-->/s', ' ', starter_lingue_untree( $node ) ) );
	}

	$text = mb_strlen( $text ) > 40 ? mb_substr( $text, 0, 40 ) . '…' : $text;

	return starter_lingue_block_title( $node['name'] ) . ( '' !== $text ? ' «' . $text . '»' : '' );
}

/* Elenco delle differenze tra la sezione di prima e quella di adesso: array( path, kind, name, label, before, after ). */
function starter_lingue_node_diff( $old, $new, array $path = array() ) {
	$out = array();
	$add = static function ( $kind, $name, $label, $before, $after ) use ( &$out, $path ) {
		$out[] = compact( 'path', 'kind', 'name', 'label', 'before', 'after' );
	};

	if ( is_string( $old ) || is_string( $new ) ) {
		if ( starter_lingue_canon( $old ) !== starter_lingue_canon( $new ) ) {
			$add( 'html', '', __( 'Testo', 'starter-lingue' ), starter_lingue_short( starter_lingue_untree( $old ) ), starter_lingue_short( starter_lingue_untree( $new ) ) );
		}

		return $out;
	}

	$old_own = starter_lingue_own( $old );
	$new_own = starter_lingue_own( $new );

	if ( starter_lingue_has_data( $old ) || starter_lingue_has_data( $new ) ) {
		$fields  = starter_lingue_fields( $new['name'] );
		$a       = starter_lingue_data( $old );
		$b       = starter_lingue_data( $new );
		$raw_a   = starter_lingue_attrs( $old )->data ?? new stdClass();
		$raw_b   = starter_lingue_attrs( $new )->data ?? new stdClass();
		$skipped = array();

		foreach ( $fields as $field ) {
			if ( 'repeater' === ( $field['type'] ?? '' ) ) {
				$items_a = starter_lingue_items( $raw_a, $field['name'] );
				$items_b = starter_lingue_items( $raw_b, $field['name'] );

				if ( starter_lingue_items_moved( $items_a, $items_b ) ) {
					/* translators: %d: numero di voci. */
					$count     = __( 'Voci: %d', 'starter-lingue' );
					$skipped[] = $field['name'];
					$add( 'items', $field['name'], $field['label'] ?? $field['name'], sprintf( $count, count( $items_a ) ), count( $items_a ) === count( $items_b ) ? __( 'Ordine cambiato', 'starter-lingue' ) : sprintf( $count, count( $items_b ) ) );
				}
			}
		}

		foreach ( array_unique( array_merge( array_keys( $b ), array_keys( $a ) ) ) as $key ) {
			if ( ( $a[ $key ] ?? null ) === ( $b[ $key ] ?? null ) ) {
				continue;
			}

			foreach ( $skipped as $name ) {
				if ( $key === $name || preg_match( '/^' . preg_quote( $name, '/' ) . '_\d+_/', $key ) ) {
					continue 2;
				}
			}

			$field = starter_lingue_field( $fields, $key );
			$add( 'field', $key, $field['label'], starter_lingue_show( $field, $raw_a->$key ?? ( $field['default_value'] ?? '' ) ), starter_lingue_show( $field, $raw_b->$key ?? ( $field['default_value'] ?? '' ) ) );
		}

		$labels = array(
			'className' => __( 'Classi CSS', 'starter-lingue' ),
			'align'     => __( 'Larghezza', 'starter-lingue' ),
			'anchor'    => __( 'Ancora', 'starter-lingue' ),
		);

		foreach ( array_unique( array_merge( array_keys( $new_own ), array_keys( $old_own ) ) ) as $key ) {
			if ( ( $old_own[ $key ] ?? null ) !== ( $new_own[ $key ] ?? null ) ) {
				$add( 'attr', $key, $labels[ $key ] ?? $key, starter_lingue_show( array(), $old_own[ $key ] ?? '' ), starter_lingue_show( array(), $new_own[ $key ] ?? '' ) );
			}
		}
	} elseif ( $old_own !== $new_own || starter_lingue_html( $old ) !== starter_lingue_html( $new ) ) {
		$before = starter_lingue_short( starter_lingue_html( $old ) );
		$after  = starter_lingue_short( starter_lingue_html( $new ) );
		$link   = static function ( $node ) {
			return preg_match( '/\s(?:href|src)="([^"]+)"/', starter_lingue_html( $node ), $m ) ? html_entity_decode( $m[1] ) : '';
		};

		if ( $before === $after ) { // Stesso testo: è cambiato il link, il file o l'aspetto.
			$before = $link( $old );
			$after  = $link( $new );

			if ( $before === $after ) {
				$before = '';
				$after  = __( 'Aspetto del blocco', 'starter-lingue' );
			}
		}

		$add( 'html', '', starter_lingue_block_title( $new['name'] ), $before, $after );
	}

	$names = static function ( $node ) {
		return array_column( starter_lingue_kids( $node ), 'name' );
	};

	$old_kids = starter_lingue_kids( $old );
	$new_kids = starter_lingue_kids( $new );

	if ( $names( $old ) === $names( $new ) ) {
		foreach ( $new_kids as $i => $kid ) {
			$out = array_merge( $out, starter_lingue_node_diff( $old_kids[ $i ], $kid, array_merge( $path, array( $i ) ) ) );
		}
	} else {
		$list = static function ( $node ) use ( $names ) {
			return implode( ', ', array_map( 'starter_lingue_block_title', $names( $node ) ) );
		};
		$add( 'inner', '', __( 'Blocchi interni', 'starter-lingue' ), $list( $old ), $list( $new ) );
	}

	return $out;
}

/* Blocco interno seguendo un percorso; null se la traduzione lì dentro è fatta diversamente da $like. */
function starter_lingue_at( $node, array $path, $like = null ) {
	foreach ( $path as $i ) {
		$kids = starter_lingue_kids( $node );

		if ( $like && count( starter_lingue_kids( $like ) ) !== count( $kids ) ) {
			return null;
		}

		if ( ! isset( $kids[ $i ] ) ) {
			return null;
		}

		$node = $kids[ $i ];
		$like = $like ? starter_lingue_kids( $like )[ $i ] : null;

		if ( $like && $like['name'] !== $node['name'] ) {
			return null;
		}
	}

	return $node;
}

function starter_lingue_put( $node, array $path, $value ) {
	if ( ! $path ) {
		return $value;
	}

	$i = array_shift( $path );
	$n = 0;

	foreach ( $node['parts'] as $p => $part ) {
		if ( is_array( $part ) && $n++ === $i ) {
			$node['parts'][ $p ] = starter_lingue_put( $part, $path, $value );
		}
	}

	return $node;
}

/*
 * Porta una differenza dentro $target, che può essere la traduzione oppure la copia di prima ($old). $old e $new sono i blocchi originali
 * allo stesso percorso. Ciò che non fa parte della differenza resta com'è. Null = non si può fare da soli.
 */
function starter_lingue_bring( array $change, $target, $old, $new ) {
	if ( is_string( $target ) || is_string( $new ) || is_string( $old ) ) {
		return 'html' === $change['kind'] ? $new : null;
	}

	if ( $target['name'] !== $new['name'] ) {
		return null;
	}

	$name  = $change['name'];
	$attrs = starter_lingue_attrs( $target );
	$from  = starter_lingue_attrs( $new );

	switch ( $change['kind'] ) {
		case 'field':
			$data     = $attrs->data ?? new stdClass();
			$old_data = starter_lingue_attrs( $old )->data ?? new stdClass();

			if ( preg_match( '/^(.+?)_\d+_/', $name, $m ) && isset( $old_data->{$m[1]} ) && (int) ( $data->{$m[1]} ?? 0 ) !== (int) $old_data->{$m[1]} ) {
				return null; // La traduzione ha più o meno voci: il numero non indica più la stessa.
			}

			foreach ( array( $name, '_' . $name ) as $key ) {
				if ( isset( $from->data->$key ) ) {
					$data->$key = $from->data->$key;
				} else {
					unset( $data->$key );
				}
			}
			$attrs->data = $data;

			return starter_lingue_with_attrs( $target, $attrs );

		case 'attr':
			if ( isset( $from->$name ) ) {
				$attrs->$name = $from->$name;
			} else {
				unset( $attrs->$name );
			}

			return starter_lingue_with_attrs( $target, $attrs );

		case 'items':
			$data  = $attrs->data ?? new stdClass();
			$mine  = starter_lingue_items( $data, $name );
			$olds  = starter_lingue_items( starter_lingue_attrs( $old )->data ?? new stdClass(), $name );
			$news  = starter_lingue_items( $from->data ?? new stdClass(), $name );
			$pairs = starter_lingue_match_items( $olds, $news );

			if ( count( $mine ) !== count( $olds ) ) {
				return null;
			}

			foreach ( $news as $i => $item ) {
				$news[ $i ] = isset( $pairs[ $i ] ) ? $mine[ $pairs[ $i ] ] : $item;
			}

			if ( isset( $from->data->{ '_' . $name } ) ) {
				$data->{ '_' . $name } = $from->data->{ '_' . $name };
			}
			$attrs->data = starter_lingue_set_items( $data, $name, $news );

			return starter_lingue_with_attrs( $target, $attrs );

		case 'html':
			$kids = starter_lingue_kids( $target );
			$out  = $kids || starter_lingue_kids( $new ) ? starter_lingue_wrap( $new, $kids ) : $new;
			$key  = starter_lingue_key( $target );

			return $key ? starter_lingue_set_key( $out, $key ) : $out;

		case 'inner':
			$mine = starter_lingue_kids( $target );
			$olds = starter_lingue_kids( $old );
			$news = starter_lingue_kids( $new );

			if ( array_column( $mine, 'name' ) !== array_column( $olds, 'name' ) ) {
				return null;
			}

			$pairs = starter_lingue_match_nodes( $olds, $news );

			foreach ( $news as $i => $kid ) {
				$news[ $i ] = isset( $pairs[ $i ] ) ? $mine[ $pairs[ $i ] ] : $kid;
			}

			$shell = $mine ? $target : array_merge( $target, array( 'parts' => $new['parts'] ) );

			return starter_lingue_wrap( $shell, $news );
	}

	return null;
}

/* ------------------------------------------------------------------ Confronto di una pagina */

/* Fotografia dell'originale: titolo, riassunto, sezioni con sigla. $keys = sigle da riusare (indice => sigla). */
function starter_lingue_snapshot( $post, array $keys = array() ) {
	$nodes = starter_lingue_sections( $post->post_content );

	if ( null === $nodes ) {
		return null;
	}

	foreach ( $nodes as $i => $node ) {
		$nodes[ $i ] = array(
			'k' => $keys[ $i ] ?? starter_lingue_new_key(),
			'n' => $node,
		);
	}

	return array(
		't' => $post->post_title,
		'e' => $post->post_excerpt,
		's' => $nodes,
	);
}

function starter_lingue_encode( array $base ) {
	foreach ( $base['s'] as $i => $section ) {
		$base['s'][ $i ] = array(
			'k' => $section['k'],
			'r' => starter_lingue_untree( $section['n'] ),
		);
	}

	return wp_json_encode( $base, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

function starter_lingue_decode( $json ) {
	$base = json_decode( (string) $json, true );

	if ( ! is_array( $base ) || ! isset( $base['t'], $base['e'], $base['s'] ) || ! is_array( $base['s'] ) ) {
		return null;
	}

	$sections = array();

	foreach ( $base['s'] as $section ) {
		$node = starter_lingue_sections( (string) ( $section['r'] ?? '' ), true );

		if ( $node && ! empty( $section['k'] ) ) {
			$sections[] = array(
				'k' => (string) $section['k'],
				'n' => $node[0],
			);
		}
	}

	return array(
		't' => (string) $base['t'],
		'e' => (string) $base['e'],
		's' => $sections,
	);
}

/* Sigla => posizione nella traduzione. Se nessun blocco ha la sigla (pagina fatta da zero) si accoppiano per tipo e ordine. */
function starter_lingue_places( array $base, array $mine ) {
	$known  = array_column( $base['s'], 'k' );
	$places = array();

	foreach ( $mine as $i => $node ) {
		$key = starter_lingue_key( $node );

		if ( $key && in_array( $key, $known, true ) && ! isset( $places[ $key ] ) ) {
			$places[ $key ] = $i;
		}
	}

	if ( $places ) {
		return $places;
	}

	$pairs = starter_lingue_in_order(
		array_column( $base['s'], 'n' ),
		$mine,
		static function ( $a, $b ) {
			return is_array( $a ) && is_array( $b ) && $a['name'] === $b['name'] ? 1 + starter_lingue_likeness( starter_lingue_canon( $a ), starter_lingue_canon( $b ) ) : 0;
		}
	);

	foreach ( $pairs as $j => $i ) {
		$places[ $known[ $i ] ] = $j;
	}

	return $places;
}

/* Tutto il confronto. $content, $title, $excerpt = traduzione (anche non ancora salvata). Null se i blocchi sono scritti male. */
function starter_lingue_compare( array $base, $original, $content, $title, $excerpt ) {
	$now  = starter_lingue_sections( $original->post_content );
	$mine = starter_lingue_sections( $content, true );

	if ( null === $now || null === $mine ) {
		return null;
	}

	$pairs   = starter_lingue_match_nodes( array_column( $base['s'], 'n' ), $now );
	$places  = starter_lingue_places( $base, $mine );
	$changes = array();
	$keys    = array(); // Posizione nell'originale di oggi => sigla.

	foreach ( $pairs as $j => $i ) {
		$keys[ $j ] = $base['s'][ $i ]['k'];
	}

	foreach ( $now as $j => $node ) {
		if ( ! isset( $keys[ $j ] ) ) {
			$changes[] = array(
				'id'    => 'add|' . $j . '|' . md5( starter_lingue_untree( $node ) ),
				'type'  => 'add',
				'title' => starter_lingue_section_title( $node ),
				'at'    => null,
			);
		}
	}

	foreach ( $base['s'] as $i => $section ) {
		if ( ! in_array( $i, $pairs, true ) && isset( $places[ $section['k'] ] ) ) {
			$changes[] = array(
				'id'    => 'remove|' . $section['k'],
				'type'  => 'remove',
				'title' => starter_lingue_section_title( $mine[ $places[ $section['k'] ] ] ),
				'at'    => $places[ $section['k'] ],
			);
		}
	}

	// Ordine: conta solo ciò che c'è in entrambe, e solo se la traduzione non è già a posto.
	$shared = array_filter(
		$pairs,
		static function ( $i ) use ( $base, $places ) {
			return isset( $places[ $base['s'][ $i ]['k'] ] );
		}
	);
	$wanted = array_values( $shared );
	$sorted = $wanted;
	sort( $sorted );
	$spots = array_map(
		static function ( $i ) use ( $base, $places ) {
			return $places[ $base['s'][ $i ]['k'] ];
		},
		$wanted
	);
	$in_row = $spots;
	sort( $in_row );

	if ( $wanted !== $sorted && $spots !== $in_row ) {
		$still     = starter_lingue_in_order(
			$sorted,
			$wanted,
			static function ( $a, $b ) {
				return $a === $b ? 1 : 0;
			}
		);
		$moved     = array_diff_key( $wanted, $still );
		$changes[] = array(
			'id'    => 'move',
			'type'  => 'move',
			'title' => implode(
				', ',
				array_map(
					static function ( $i ) use ( $base, $places, $mine ) {
						return starter_lingue_section_title( $mine[ $places[ $base['s'][ $i ]['k'] ] ] );
					},
					$moved
				)
			),
			'at'    => $places[ $base['s'][ reset( $moved ) ]['k'] ],
		);
	}

	foreach ( array(
		't' => array( $original->post_title, __( 'Titolo', 'starter-lingue' ) ),
		'e' => array( $original->post_excerpt, __( 'Riassunto', 'starter-lingue' ) ),
	) as $part => list( $value, $label ) ) {
		if ( trim( $base[ $part ] ) !== trim( $value ) ) {
			$changes[] = array(
				'id'     => 'post|' . $part,
				'type'   => 'edit',
				'title'  => __( 'Pagina', 'starter-lingue' ),
				'label'  => $label,
				'before' => starter_lingue_short( $base[ $part ] ),
				'after'  => starter_lingue_short( $value ),
				'can'    => true,
				'at'     => null,
			);
		}
	}

	foreach ( $pairs as $j => $i ) {
		$section = $base['s'][ $i ];

		if ( ! isset( $places[ $section['k'] ] ) ) {
			continue; // Sezione tolta apposta nella traduzione.
		}

		$target = $mine[ $places[ $section['k'] ] ];

		foreach ( starter_lingue_node_diff( $section['n'], $now[ $j ] ) as $change ) {
			$place     = starter_lingue_at( $target, $change['path'], $section['n'] );
			$changes[] = array(
				'id'     => 'edit|' . $section['k'] . '|' . implode( '.', $change['path'] ) . '|' . $change['kind'] . '|' . $change['name'],
				'type'   => 'edit',
				'title'  => starter_lingue_section_title( $target ),
				'label'  => $change['label'],
				'before' => $change['before'],
				'after'  => $change['after'],
				'can'    => null !== $place && null !== starter_lingue_bring( $change, $place, starter_lingue_at( $section['n'], $change['path'] ), starter_lingue_at( $now[ $j ], $change['path'] ) ),
				'at'     => $places[ $section['k'] ],
				'_'      => $change + array(
					'i' => $i,
					'j' => $j,
				),
			);
		}
	}

	return compact( 'base', 'now', 'mine', 'pairs', 'places', 'keys', 'changes', 'title', 'excerpt', 'original' );
}

/* Sezioni di prima nell'ordine di oggi; quelle non accoppiate restano dopo la loro precedente. */
function starter_lingue_reorder( array $sections, array $order ) {
	$out = array();

	foreach ( $order as $i ) {
		$out[] = $i;
	}

	foreach ( array_keys( $sections ) as $i ) {
		if ( ! in_array( $i, $out, true ) ) {
			$at = $i ? array_search( $i - 1, $out, true ) : false;
			array_splice( $out, false === $at ? 0 : $at + 1, 0, array( $i ) );
		}
	}

	return array_map(
		static function ( $i ) use ( $sections ) {
			return $sections[ $i ];
		},
		$out
	);
}

/*
 * Esegue un'azione sul confronto e restituisce base, sezioni, titolo e riassunto nuovi.
 * 'pareggia' = sezioni nuove, tolte e spostate; 'riporta' = una modifica; 'archivia' = toglie un avviso; 'archivia-tutto'.
 */
function starter_lingue_act( array $c, $action, $id = '' ) {
	$base = $c['base'];
	$mine = $c['mine'];
	$out  = array(
		'title'   => $c['title'],
		'excerpt' => $c['excerpt'],
	);

	foreach ( $c['places'] as $key => $i ) { // Le coppie trovate per somiglianza diventano stabili.
		$mine[ $i ] = starter_lingue_set_key( $mine[ $i ], $key );
	}

	$change = null;

	foreach ( $c['changes'] as $item ) {
		if ( $item['id'] === $id ) {
			$change = $item;
		}
	}

	if ( 'archivia-tutto' === $action ) {
		$base = starter_lingue_snapshot( $c['original'], $c['keys'] );
	} elseif ( 'pareggia' === $action ) {
		$moved   = in_array( 'move', array_column( $c['changes'], 'type' ), true );
		$next    = array();
		$removed = array();
		$heads   = array(); // Sezioni nuove prima di tutte.
		$after   = array(); // Sigla => sezioni nuove che la seguono.
		$last    = '';

		foreach ( $c['now'] as $j => $node ) {
			$key = $c['keys'][ $j ] ?? '';

			if ( $key ) {
				$next[] = $base['s'][ $c['pairs'][ $j ] ];

				if ( isset( $c['places'][ $key ] ) ) {
					$last = $key;
				}
				continue;
			}

			$key    = starter_lingue_new_key();
			$next[] = array(
				'k' => $key,
				'n' => $node,
			);
			$node   = starter_lingue_set_key( $node, $key );

			if ( $last ) {
				$after[ $last ][] = $node;
			} else {
				$heads[] = $node;
			}
		}

		foreach ( $base['s'] as $i => $section ) {
			if ( ! in_array( $i, $c['pairs'], true ) && isset( $c['places'][ $section['k'] ] ) ) {
				$removed[] = $c['places'][ $section['k'] ];
			}
		}

		// Ogni sezione accoppiata si porta dietro quelle che esistono solo nella traduzione e la seguono.
		$at     = array_flip( $c['places'] );
		$groups = array( '' => array() );
		$group  = '';

		foreach ( $mine as $i => $node ) {
			if ( in_array( $i, $removed, true ) ) {
				continue;
			}

			if ( isset( $at[ $i ] ) && in_array( $at[ $i ], $c['keys'], true ) ) {
				$group            = $at[ $i ];
				$groups[ $group ] = array( $node );
			} else {
				$groups[ $group ][] = $node;
			}
		}

		$order = array_map( 'strval', array_keys( $groups ) );

		if ( $moved ) {
			$order = array_merge( array( '' ), array_values( array_intersect( $c['keys'], $order ) ) );
		}

		$mine = array();

		foreach ( $order as $key ) {
			$nodes = $groups[ $key ];

			if ( '' === $key ) {
				$mine = array_merge( $mine, $nodes, $heads );
				continue;
			}

			// La sezione nuova va subito dopo la sua precedente; se questa ha in coda blocchi solo della traduzione, dopo di lei.
			$mine = array_merge( $mine, array( array_shift( $nodes ) ), $after[ $key ] ?? array(), $nodes );
		}

		$base['s'] = $next;
	} elseif ( $change ) {
		$type = $change['type'];

		if ( 'edit' !== $type && 'archivia' !== $action ) {
			return null;
		}

		if ( 'add' === $type ) {
			$j     = (int) explode( '|', $id )[1];
			$after = 0;

			for ( $k = $j - 1; $k >= 0; $k-- ) {
				if ( isset( $c['pairs'][ $k ] ) ) {
					$after = $c['pairs'][ $k ] + 1;
					break;
				}
			}

			array_splice(
				$base['s'],
				$after,
				0,
				array(
					array(
						'k' => starter_lingue_new_key(),
						'n' => $c['now'][ $j ],
					),
				)
			);
		} elseif ( 'remove' === $type ) {
			$key       = substr( $id, 7 );
			$base['s'] = array_values(
				array_filter(
					$base['s'],
					static function ( $section ) use ( $key ) {
						return $section['k'] !== $key;
					}
				)
			);
		} elseif ( 'move' === $type ) {
			$base['s'] = starter_lingue_reorder( $base['s'], $c['pairs'] );
		} elseif ( 'post|t' === $id || 'post|e' === $id ) {
			$part          = substr( $id, 5 );
			$value         = 't' === $part ? $c['original']->post_title : $c['original']->post_excerpt;
			$base[ $part ] = $value;

			if ( 'riporta' === $action ) {
				$out[ 't' === $part ? 'title' : 'excerpt' ] = $value;
			}
		} else {
			$d    = $change['_'];
			$old  = $base['s'][ $d['i'] ]['n'];
			$here = starter_lingue_at( $old, $d['path'] );
			$new  = starter_lingue_at( $c['now'][ $d['j'] ], $d['path'] );

			if ( 'riporta' === $action ) {
				if ( ! $change['can'] ) {
					return null;
				}

				$place                    = starter_lingue_at( $mine[ $change['at'] ], $d['path'], $old );
				$mine[ $change['at'] ] = starter_lingue_put( $mine[ $change['at'] ], $d['path'], starter_lingue_bring( $d, $place, $here, $new ) );
			}

			$base['s'][ $d['i'] ]['n'] = starter_lingue_put( $old, $d['path'], starter_lingue_bring( $d, $here, $here, $new ) );
		}
	} else {
		return null;
	}

	return $out + array(
		'base' => $base,
		'mine' => $mine,
	);
}

/* ------------------------------------------------------------------ Salvataggi */

/* La fotografia salvata di una traduzione; se manca (traduzioni nate prima di questa funzione) si ricava dalle revisioni. */
function starter_lingue_memory( $row ) {
	$base = starter_lingue_decode( get_post_meta( (int) $row->translation_id, STARTER_LINGUE_BASE, true ) );

	if ( $base ) {
		return $base;
	}

	$original    = get_post( (int) $row->original_id );
	$translation = get_post( (int) $row->translation_id );

	if ( ! $original || ! $translation ) {
		return null;
	}

	$source = $original;

	if ( $row->source_hash && starter_lingue_hash( $original->ID ) !== $row->source_hash ) {
		foreach ( wp_get_post_revisions( $original->ID ) as $revision ) {
			if ( md5( $revision->post_title . "\n" . $revision->post_excerpt . "\n" . $revision->post_content ) === $row->source_hash ) {
				$source = $revision;
				break;
			}
		}
	}

	$base = starter_lingue_snapshot( $source );
	$mine = starter_lingue_sections( $translation->post_content, true );

	if ( ! $base || null === $mine ) {
		return null;
	}

	// Ciò che nella traduzione non c'è va segnalato come nuovo: prima non c'era modo di dire "non mi serve".
	$places    = starter_lingue_places( $base, $mine );
	$base['s'] = array_values(
		array_filter(
			$base['s'],
			static function ( $section ) use ( $places ) {
				return isset( $places[ $section['k'] ] );
			}
		)
	);

	starter_lingue_save_base( (int) $row->translation_id, $base );

	return $base;
}

function starter_lingue_save_base( $translation_id, array $base ) {
	update_post_meta( $translation_id, STARTER_LINGUE_BASE, wp_slash( starter_lingue_encode( $base ) ) );
}

/*
 * Quante cose sono cambiate nell'originale (contenuti salvati). Se non c'è niente da segnalare la fotografia si aggiorna da sola e la
 * prossima volta basta confrontare l'impronta.
 */
function starter_lingue_pending( $row ) {
	return starter_lingue_pending_text( $row ) + starter_lingue_fields_pending( $row );
}

/* Solo titolo, riassunto e contenuto. */
function starter_lingue_pending_text( $row ) {
	global $wpdb;
	static $seen = array();

	$hash = starter_lingue_hash( $row->original_id );

	if ( $hash === $row->source_hash && metadata_exists( 'post', (int) $row->translation_id, STARTER_LINGUE_BASE ) ) {
		return 0;
	}

	$translation = get_post( (int) $row->translation_id );
	$memo        = $row->translation_id . $hash . md5( $translation->post_content . get_post_meta( $translation->ID, STARTER_LINGUE_BASE, true ) );

	if ( isset( $seen[ $memo ] ) ) {
		return $seen[ $memo ];
	}

	$base    = starter_lingue_memory( $row );
	$compare = $base ? starter_lingue_compare( $base, get_post( (int) $row->original_id ), $translation->post_content, $translation->post_title, $translation->post_excerpt ) : null;

	if ( ! $compare ) {
		return $hash === $row->source_hash ? 0 : 1;
	}

	$count = count( $compare['changes'] );

	if ( ! $count ) {
		$done = starter_lingue_act( $compare, 'archivia-tutto' );
		starter_lingue_save_base( $translation->ID, $done['base'] );
	}

	$new = $count ? '' : $hash;

	if ( $new !== $row->source_hash ) {
		$wpdb->update( starter_lingue_table(), array( 'source_hash' => $new ), array( 'translation_id' => $translation->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		starter_lingue_rows( $row->original_id, true );
	}

	$seen[ $memo ] = $count;

	return $count;
}

/* Traduzioni nate prima di questa funzione: fotografia e sigle si preparano una volta sola. Cambia solo l'attributo dei blocchi. */
function starter_lingue_upgrade_base() {
	global $wpdb;

	foreach ( $wpdb->get_results( 'SELECT * FROM ' . starter_lingue_table() ) as $row ) { // phpcs:ignore WordPress.DB
		if ( metadata_exists( 'post', (int) $row->translation_id, STARTER_LINGUE_BASE ) ) {
			continue;
		}

		$base = starter_lingue_memory( $row );
		$post = get_post( (int) $row->translation_id );
		$mine = $base && $post ? starter_lingue_sections( $post->post_content, true ) : null;

		if ( ! $mine ) {
			continue;
		}

		foreach ( starter_lingue_places( $base, $mine ) as $key => $i ) {
			$mine[ $i ] = starter_lingue_set_key( $mine[ $i ], $key );
		}

		$wpdb->update( $wpdb->posts, array( 'post_content' => starter_lingue_join( $mine ) ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $post->ID );
		starter_lingue_pending( $row );
	}
}

add_action(
	'init',
	static function () {
		register_post_meta(
			'starter_tr',
			STARTER_LINGUE_BASE,
			array(
				'type'          => 'string',
				'single'        => true,
				'default'       => '',
				'show_in_rest'  => true, // Si salva insieme alla pagina e segue "Annulla" dell'editor.
				'auth_callback' => static function ( $allowed, $key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);

		if ( (int) get_option( 'starter_lingue_db' ) < 2 ) {
			update_option( 'starter_lingue_db', 2 );
			starter_lingue_upgrade_base();
		}

		// Fino alla 0.5.7 la ricerca trovava anche l'indirizzo degli immobili che mostrano solo la zona: si rifanno una volta i loro testi.
		if ( (int) get_option( 'starter_lingue_db' ) < 3 ) {
			update_option( 'starter_lingue_db', 3 );

			global $wpdb;

			array_map( 'starter_lingue_search_index', $wpdb->get_col( 'SELECT DISTINCT t.original_id FROM ' . starter_lingue_table() . " t INNER JOIN {$wpdb->postmeta} m ON m.post_id = t.original_id AND m.meta_key = 'posizione_tipo' AND m.meta_value = 'zona'" ) ); // phpcs:ignore WordPress.DB
		}
	},
	20
);

add_action(
	'rest_after_insert_starter_tr',
	static function ( $post ) {
		$row = starter_lingue_row_of( $post->ID );

		if ( $row ) {
			starter_lingue_pending( $row );
		}
	}
);

/* ------------------------------------------------------------------ Richieste dell'editor */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'starter-lingue/v1',
			'/confronto/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( $request ) {
					return 'starter_tr' === get_post_type( (int) $request['id'] ) && current_user_can( 'edit_post', (int) $request['id'] );
				},
				'callback'            => 'starter_lingue_rest',
				'args'                => array(
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
					'title'   => array( 'type' => 'string' ),
					'excerpt' => array( 'type' => 'string' ),
					'base'    => array( 'type' => 'string' ),
					'action'  => array(
						'type'    => 'string',
						'enum'    => array( 'guarda', 'pareggia', 'riporta', 'archivia', 'archivia-tutto' ),
						'default' => 'guarda',
					),
					'change'  => array( 'type' => 'string' ),
				),
			)
		);
	}
);

function starter_lingue_rest( $request ) {
	$row      = starter_lingue_row_of( (int) $request['id'] );
	$original = $row ? get_post( (int) $row->original_id ) : null;

	if ( ! $original ) {
		return new WP_Error( 'starter_lingue', __( 'Questa traduzione non è collegata a nessun contenuto.', 'starter-lingue' ), array( 'status' => 404 ) );
	}

	$stored  = starter_lingue_memory( $row );
	$sent    = starter_lingue_decode( $request['base'] );
	$base    = $sent ? $sent : $stored;
	$compare = $base ? starter_lingue_compare( $base, $original, $request['content'], (string) $request['title'], (string) $request['excerpt'] ) : null;

	if ( ! $compare ) {
		return new WP_Error( 'starter_lingue', __( 'Non riesco a confrontare le due pagine: un blocco è scritto male.', 'starter-lingue' ), array( 'status' => 422 ) );
	}

	$out = array();

	if ( 'guarda' !== $request['action'] ) {
		$done = starter_lingue_act( $compare, $request['action'], (string) $request['change'] );

		if ( ! $done ) {
			return new WP_Error( 'starter_lingue', __( 'L\'originale è cambiato di nuovo: riguarda l\'elenco e riprova.', 'starter-lingue' ), array( 'status' => 409 ) );
		}

		$content = starter_lingue_join( $done['mine'] );
		$out     = array(
			'base'    => starter_lingue_encode( $done['base'] ),
			'content' => $content,
			'title'   => $done['title'],
			'excerpt' => $done['excerpt'],
		);
		$compare = starter_lingue_compare( $done['base'], $original, $content, $done['title'], $done['excerpt'] );
	}

	$out['changes'] = array_map(
		static function ( $change ) {
			unset( $change['_'] );

			return $change;
		},
		$compare['changes']
	);

	return $out;
}
