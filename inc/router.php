<?php
/**
 * Indirizzi: /en/contact/ in entrata diventa la pagina originale "Contatti" in inglese; in uscita ogni link ha la sua lingua.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Cartella del sito negli indirizzi ('' se è nella radice del dominio). */
function starter_lingue_base() {
	return untrailingslashit( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ) );
}

/* Percorso della richiesta senza la cartella del sito e senza parametri, es. "/en/contact/". */
function starter_lingue_request_path() {
	$path = (string) strtok( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', '?' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = starter_lingue_base();

	if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}

	return '' === $path ? '/' : $path;
}

/* Lingua dal primo pezzo dell'indirizzo: si decide subito, prima che il sito carichi testi e contenuti. */
function starter_lingue_detect() {
	$path = starter_lingue_request_path();

	// Carrello a blocchi, preferiti e mini carrello: indirizzi uguali per tutte le lingue. La lingua la dice la pagina che li chiama.
	if ( 0 === strpos( $path, '/' . rest_get_url_prefix() . '/wc/store' ) || wp_doing_ajax() ) {
		$lang = isset( $_SERVER['HTTP_X_STARTER_LINGUA'] ) ? sanitize_key( $_SERVER['HTTP_X_STARTER_LINGUA'] ) : ''; // phpcs:ignore WordPress.Security
		$from = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['HTTP_REFERER'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security

		if ( '' === $lang && preg_match( '#^' . preg_quote( starter_lingue_base(), '#' ) . '/([a-z]{2})(/|$)#', $from, $m ) ) {
			$lang = $m[1];
		}

		if ( in_array( $lang, starter_lingue_others(), true ) ) {
			starter_lingue_current( $lang );
		}

		return;
	}

	if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	// Moduli di contatto: /en/wp-json/contact-form-7/… è la normale API di WordPress, ma con le risposte in inglese.
	if ( preg_match( '#^/([a-z]{2})(/' . preg_quote( rest_get_url_prefix(), '#' ) . '/contact-form-7/v1/contact-forms/\d+/feedback(/|$).*)$#', $path, $m ) && in_array( $m[1], starter_lingue_others(), true ) ) {
		$_SERVER['REQUEST_URI'] = preg_replace( '#/' . $m[1] . '/' . preg_quote( rest_get_url_prefix(), '#' ) . '/#', '/' . rest_get_url_prefix() . '/', $_SERVER['REQUEST_URI'], 1 ); // phpcs:ignore WordPress.Security
		starter_lingue_current( $m[1] );

		return;
	}

	if ( preg_match( '#^/([a-z]{2})(/|$)#', $path, $m ) && in_array( $m[1], starter_lingue_others(), true ) ) {
		starter_lingue_current( $m[1] );
	} elseif ( 0 === strpos( $path, '/' . rest_get_url_prefix() . '/starter/v1/search' ) && isset( $_GET['lingua'] ) && in_array( $_GET['lingua'], starter_lingue_others(), true ) ) { // phpcs:ignore WordPress.Security
		starter_lingue_current( sanitize_key( $_GET['lingua'] ) ); // phpcs:ignore WordPress.Security
	}
}
starter_lingue_detect();

/* Testi di WordPress, tema e plugin nella lingua corrente. */
add_filter(
	'locale',
	static function ( $locale ) {
		return starter_lingue_is_foreign() ? starter_lingue_locale( starter_lingue_current() ) : $locale;
	}
);

/* Nelle richieste AJAX WordPress userebbe la lingua di chi è collegato: qui si risponde a una pagina del sito. */
add_filter(
	'determine_locale',
	static function ( $locale ) {
		return wp_doing_ajax() && starter_lingue_is_foreign() ? starter_lingue_locale( starter_lingue_current() ) : $locale;
	},
	5
);

/* ------------------------------------------------------------------ In uscita */

/* Aggiunge o toglie la lingua davanti al percorso di un indirizzo di questo sito. */
add_filter(
	'home_url',
	static function ( $url, $path ) {
		if ( ! starter_lingue_is_foreign() || preg_match( '#^/?(' . preg_quote( rest_get_url_prefix(), '#' ) . '|wp-[a-z-]+(\.php|/)|index\.php|xmlrpc\.php|[^?]*\.(xml|txt|ico)$)#', (string) $path ) ) {
			return $url;
		}

		$home = untrailingslashit( get_option( 'home' ) );
		$rest = (string) preg_replace( '#^https?://[^/?\#]+' . preg_quote( starter_lingue_base(), '#' ) . '#i', '', $url );
		$root = substr( $url, 0, strlen( $url ) - strlen( $rest ) );

		return ( '' !== $root ? $root : $home ) . '/' . starter_lingue_current() . $rest;
	},
	10,
	2
);

/* Pagine: percorso con gli indirizzi tradotti (anche delle pagine madri). */
add_filter(
	'get_page_uri',
	static function ( $uri, $page ) {
		if ( ! starter_lingue_is_foreign() || ! $page instanceof WP_Post || 'page' !== $page->post_type ) {
			return $uri;
		}

		$parts = array();

		foreach ( array_merge( array( $page->ID ), get_post_ancestors( $page ) ) as $id ) {
			$row = starter_lingue_row( $id );
			array_unshift( $parts, $row ? $row->slug : get_post_field( 'post_name', $id, 'raw' ) );
		}

		return implode( '/', $parts );
	},
	10,
	2
);

/* Link a un contenuto: tradotto = il suo indirizzo in questa lingua; non tradotto = la versione nella lingua principale. */
function starter_lingue_filter_link( $url, $post ) {
	$post = get_post( $post );

	if ( ! starter_lingue_is_foreign() || ! $post || 'attachment' === $post->post_type || ! in_array( $post->post_type, starter_lingue_content_types(), true ) ) {
		return $url;
	}

	$row = starter_lingue_row( $post->ID );

	if ( ! $row ) {
		return starter_lingue_with(
			starter_lingue_default(),
			static function () use ( $post ) {
				return get_permalink( $post->ID );
			}
		);
	}

	if ( 'page' !== $post->post_type && $post->post_name ) {
		$url = preg_replace( '#/' . preg_quote( $post->post_name, '#' ) . '(/?)$#', '/' . $row->slug . '$1', $url );
		$url = starter_lingue_swap_base( $url, get_post_type_object( $post->post_type ) );
	}

	return $url;
}
add_filter( 'page_link', 'starter_lingue_filter_link', 5, 2 );
add_filter( 'post_link', 'starter_lingue_filter_link', 5, 2 );
add_filter( 'post_type_link', 'starter_lingue_filter_link', 5, 2 );

/* Indirizzo di un contenuto in una lingua ('' se lì non è tradotto). */
function starter_lingue_permalink( $post_id, $lang ) {
	if ( starter_lingue_default() !== $lang && ! starter_lingue_row( $post_id, $lang ) ) {
		return '';
	}

	return (string) starter_lingue_with(
		$lang,
		static function () use ( $post_id ) {
			return get_permalink( $post_id );
		}
	);
}

/* Home di una lingua ('' se la pagina iniziale non è ancora tradotta). */
function starter_lingue_home( $lang ) {
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;

	if ( $front && starter_lingue_default() !== $lang && ! starter_lingue_row( $front, $lang ) ) {
		return '';
	}

	return (string) starter_lingue_with(
		$lang,
		static function () {
			return home_url( '/' );
		}
	);
}

/* Vero se un link porta a questo sito. */
function starter_lingue_is_internal( $url ) {
	$host = wp_parse_url( (string) $url, PHP_URL_HOST );

	return $host ? strtolower( $host ) === strtolower( (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST ) ) : '' !== (string) $url && '/' === $url[0];
}

/* Porta un link interno scritto nella lingua principale (es. /contatti/) alla pagina nella lingua indicata. */
function starter_lingue_localize_url( $url, $lang = null ) {
	static $cache = array();

	$lang = $lang ? $lang : starter_lingue_current();
	$key  = $lang . ' ' . $url;

	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}

	$cache[ $key ] = $url;

	if ( ! is_string( $url ) || '' === $url || '#' === $url[0] ) {
		return $url;
	}

	$home  = untrailingslashit( get_option( 'home' ) );
	$parts = wp_parse_url( $url );

	if ( ! is_array( $parts ) || isset( $parts['scheme'] ) && ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
		return $url;
	}

	if ( isset( $parts['host'] ) ? strtolower( $parts['host'] ) !== strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ) : '/' !== $url[0] ) {
		return $url; // Altro sito, oppure link relativo.
	}

	$path = isset( $parts['path'] ) ? $parts['path'] : '/';
	$base = starter_lingue_base();

	if ( '' !== $base && 0 === strpos( $path . '/', $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) );
	}

	$path = '' === $path ? '/' : $path;

	// File, aree di WordPress o link che hanno già la lingua: restano come sono.
	if ( preg_match( '#^/(wp-|' . preg_quote( rest_get_url_prefix(), '#' ) . ')|\.[a-z0-9]{2,5}$#i', $path ) || preg_match( '#^/(' . implode( '|', starter_lingue_others() ) . ')(/|$)#', $path ) ) {
		return $url;
	}

	$tail = ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );

	if ( '/' === $path ) {
		$target = starter_lingue_home( $lang );
	} else {
		$id     = starter_lingue_with(
			starter_lingue_default(),
			static function () use ( $home, $path ) {
				$found = url_to_postid( $home . $path );

				if ( $found ) {
					return $found;
				}

				// url_to_postid() non riconosce la pagina del blog, quella del negozio e le pagine sotto un indirizzo usato anche da altri contenuti (/portfolio/…).
				$page = get_page_by_path( trim( rawurldecode( $path ), '/' ) );

				return $page && 'publish' === $page->post_status ? $page->ID : 0;
			}
		);
		$target = $id ? starter_lingue_permalink( $id, $lang ) : starter_lingue_term_url_from( trim( $path, '/' ), $lang );
	}

	if ( '' !== $target ) {
		$cache[ $key ] = $target . $tail;
	}

	return $cache[ $key ];
}

/* ------------------------------------------------------------------ In entrata */

/* Originali che in questa lingua hanno questo slug (tipi diversi possono averlo uguale). */
function starter_lingue_ids_by_slug( $slug, $lang ) {
	global $wpdb;

	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT original_id FROM ' . starter_lingue_table() . ' WHERE lang = %s AND slug = %s', $lang, $slug ) ) ); // phpcs:ignore WordPress.DB
}

/* Originale che in questa lingua ha l'indirizzo $path (es. "services/design"), 0 se non c'è. */
function starter_lingue_find( $path, $lang ) {
	foreach ( starter_lingue_ids_by_slug( sanitize_title( basename( $path ) ), $lang ) as $id ) {
		$url = starter_lingue_permalink( $id, $lang );

		if ( '' !== $url && trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' ) === trim( starter_lingue_base() . '/' . $lang . '/' . $path, '/' ) ) {
			return $id;
		}
	}

	return 0;
}

/* WordPress conosce solo gli indirizzi originali: per la durata della ricerca della pagina gli si passa quello. */
add_filter(
	'do_parse_request',
	static function ( $do ) {
		if ( ! starter_lingue_is_foreign() || 0 === strpos( starter_lingue_request_path(), '/' . rest_get_url_prefix() ) ) {
			return $do;
		}

		$lang     = starter_lingue_current();
		$segments = array_values( array_filter( explode( '/', rawurldecode( substr( starter_lingue_request_path(), 3 ) ) ), 'strlen' ) );

		// Dal percorso intero in giù: quello che avanza (es. "page/2") resta in coda.
		for ( $n = count( $segments ); $n > 0; $n-- ) {
			$path     = implode( '/', array_slice( $segments, 0, $n ) );
			$id       = starter_lingue_find( $path, $lang );
			$original = $id ? trim( substr( (string) wp_parse_url( starter_lingue_permalink( $id, starter_lingue_default() ), PHP_URL_PATH ), strlen( starter_lingue_base() ) ), '/' ) : starter_lingue_find_term( $path, $lang );

			if ( '' === $original ) {
				continue;
			}

			$rest     = implode( '/', array_slice( $segments, $n ) );
			$query    = strstr( wp_unslash( $_SERVER['REQUEST_URI'] ), '?' ); // phpcs:ignore WordPress.Security

			$GLOBALS['starter_lingue_uri']     = $_SERVER['REQUEST_URI']; // phpcs:ignore WordPress.Security
			$GLOBALS['starter_lingue_matched'] = true;
			$_SERVER['REQUEST_URI']            = wp_slash( starter_lingue_base() . '/' . $lang . '/' . $original . '/' . ( '' !== $rest ? $rest . '/' : '' ) . $query );
			break;
		}

		return $do;
	}
);

add_action(
	'parse_request',
	static function () {
		if ( isset( $GLOBALS['starter_lingue_uri'] ) ) {
			$_SERVER['REQUEST_URI'] = $GLOBALS['starter_lingue_uri'];
			unset( $GLOBALS['starter_lingue_uri'] );
		}
	},
	0
);

/* Contenuto che si sta guardando (pagina singola, pagina del blog o dello shop); 0 se è un elenco o una ricerca. */
function starter_lingue_current_object() {
	if ( is_singular() ) {
		return (int) get_queried_object_id();
	}

	if ( is_home() && ! is_front_page() ) {
		return (int) get_option( 'page_for_posts' );
	}

	if ( function_exists( 'is_shop' ) && is_shop() ) {
		return max( 0, (int) wc_get_page_id( 'shop' ) );
	}

	return 0;
}

/* Non tradotto → versione principale. Indirizzo originale o vecchio con /en/ davanti → indirizzo tradotto. */
add_action(
	'template_redirect',
	static function () {
		if ( ! starter_lingue_is_foreign() ) {
			return;
		}

		if ( is_404() ) {
			$slug = sanitize_title( basename( starter_lingue_request_path() ) );
			$old  = get_posts(
				array(
					'post_type'   => 'starter_tr',
					'post_status' => 'publish',
					'numberposts' => 20,
					'meta_key'    => '_starter_old_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'  => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);

			foreach ( $old as $translation ) {
				$row = starter_lingue_row_of( $translation->ID );

				if ( $row && starter_lingue_current() === $row->lang ) {
					wp_safe_redirect( starter_lingue_permalink( (int) $row->original_id, $row->lang ), 301 );
					exit;
				}
			}

			// La parte fissa dell'indirizzo è cambiata (es. /en/prodotto/ → /en/product/), oppure è cambiato lo slug di una categoria.
			if ( false !== strpos( trim( starter_lingue_request_path(), '/' ), '/' ) ) {
				$ids = starter_lingue_ids_by_slug( $slug, starter_lingue_current() );
				$url = 1 === count( $ids ) ? starter_lingue_permalink( $ids[0], starter_lingue_current() ) : starter_lingue_old_term_url( $slug, starter_lingue_current() );

				if ( '' !== $url && trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) !== trim( starter_lingue_base() . starter_lingue_request_path(), '/' ) ) {
					wp_safe_redirect( $url, 301 );
					exit;
				}
			}

			return;
		}

		$id = starter_lingue_current_object();

		if ( ! $id ) {
			return;
		}

		if ( ! starter_lingue_row( $id ) ) {
			wp_safe_redirect( starter_lingue_permalink( $id, starter_lingue_default() ), 302 );
			exit;
		}

		if ( empty( $GLOBALS['starter_lingue_matched'] ) && ! is_front_page() && ! starter_lingue_previewing() && is_singular() ) {
			wp_safe_redirect( starter_lingue_permalink( $id, starter_lingue_current() ), 301 );
			exit;
		}
	},
	1
);
