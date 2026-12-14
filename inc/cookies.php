<?php
/**
 * Banner dei cookie (CookieYes) nelle altre lingue.
 *
 * CookieYes tiene i testi del banner, delle categorie e dei cookie per lingua, ma le lingue le conosce solo da WPML o Polylang.
 * Qui gli si dice in che lingua è la pagina e si scrivono i testi tradotti accanto a quelli originali. Si traducono con tutti gli
 * altri in Aspetto → Testi tradotti; dove manca una traduzione valgono i testi standard di CookieYes in quella lingua.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function starter_lingue_cookie_dir() {
	$dir = WP_PLUGIN_DIR . '/cookie-law-info/lite/admin/modules/';

	return function_exists( 'cky_default_language' ) && is_dir( $dir . 'banners/includes/contents' ) ? $dir : '';
}

/* ------------------------------------------------------------------ Sul sito */

add_filter(
	'cky_current_language',
	static function ( $lang ) {
		return starter_lingue_is_foreign() ? starter_lingue_current() : $lang;
	}
);

/* Lingue di CookieYes: le sue più quelle accese qui. Sempre tutte, perché le sue copie in cache valgono per ogni pagina. */
add_filter(
	'option_cky_settings',
	static function ( $settings ) {
		if ( is_array( $settings ) ) {
			$selected                          = isset( $settings['languages']['selected'] ) ? (array) $settings['languages']['selected'] : array();
			$settings['languages']['selected'] = array_values( array_unique( array_merge( $selected, starter_lingue_others() ) ) );
		}

		return $settings;
	}
);

/* I link a privacy e cookie policy portano alla pagina nella lingua giusta. */
add_filter(
	'do_shortcode_tag',
	static function ( $output, $tag ) {
		return 0 === strpos( $tag, 'cky_' ) && is_string( $output ) && starter_lingue_is_foreign() ? starter_lingue_localize_links( $output ) : $output;
	},
	10,
	2
);

/* ------------------------------------------------------------------ Testi */

/* Testi di un file di CookieYes; array vuoto se la lingua non c'è. */
function starter_lingue_cookie_file( $path, $lang ) {
	static $cache = array();

	if ( ! isset( $cache[ $path . $lang ] ) ) {
		$file                    = starter_lingue_cookie_dir() . $path . $lang . '.json';
		$data                    = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$cache[ $path . $lang ] = is_array( $data ) ? $data : array();
	}

	return $cache[ $path . $lang ];
}

/* Array a più livelli → "notice/elements/title" => testo. */
function starter_lingue_cookie_flat( $data, $prefix = '' ) {
	$out = array();

	foreach ( (array) $data as $key => $value ) {
		if ( is_array( $value ) ) {
			$out += starter_lingue_cookie_flat( $value, $prefix . $key . '/' );
		} elseif ( is_string( $value ) ) {
			$out[ $prefix . $key ] = $value;
		}
	}

	return $out;
}

/* Testo senza gli indirizzi dei link, per riconoscerlo su qualsiasi sito, e gli indirizzi tolti. */
function starter_lingue_cookie_key( $text, &$links = array() ) {
	$links = array();

	return preg_replace_callback(
		'/href="([^"]*)"/',
		static function ( $m ) use ( &$links ) {
			$links[] = $m[1];

			return 'href="{' . count( $links ) . '}"';
		},
		starter_lingue_text_norm( $text )
	);
}

/**
 * Traduzione già pronta di un testo: quella per i testi del tema oppure, se il testo è quello standard di CookieYes, la sua.
 */
function starter_lingue_cookie_ready( $source, $lang, $standard = '', $translated = '' ) {
	static $own = array();

	if ( ! isset( $own[ $lang ] ) ) {
		$file         = STARTER_LINGUE_DIR . 'data/cookie-' . $lang . '.php';
		$own[ $lang ] = is_readable( $file ) ? include $file : array();
	}

	$key = starter_lingue_cookie_key( $source, $links );

	if ( 'it' === starter_lingue_default() && isset( $own[ $lang ][ $key ] ) ) {
		$text = $own[ $lang ][ $key ];

		foreach ( $links as $i => $link ) {
			$text = str_replace( '{' . ( $i + 1 ) . '}', $link, $text );
		}

		return $text;
	}

	$polish   = function_exists( 'starter_cookieyes_polish' ) ? json_decode( starter_cookieyes_polish( (string) wp_json_encode( $standard, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ) : $standard;
	$standard = array_map( 'starter_lingue_text_norm', array( $standard, (string) $polish ) );

	return in_array( starter_lingue_text_norm( $source ), $standard, true ) ? $translated : '';
}

/**
 * Tutti i testi del banner in uso: nome => [ label, source, default, e dove sta: table, id, column, path ].
 */
function starter_lingue_cookie_list( $lang ) {
	global $wpdb;

	static $cache = array();

	if ( isset( $cache[ $lang ] ) ) {
		return $cache[ $lang ];
	}

	$from = cky_default_language();
	$list = array();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$banners    = (array) $wpdb->get_results( "SELECT banner_id, settings, contents FROM {$wpdb->prefix}cky_banners WHERE status = 1" );
	$categories = (array) $wpdb->get_results( "SELECT category_id, slug, name, description, visibility FROM {$wpdb->prefix}cky_cookie_categories" );
	$cookies    = (array) $wpdb->get_results( "SELECT cookie_id, name, description, duration FROM {$wpdb->prefix}cky_cookies" );
	// phpcs:enable

	foreach ( $banners as $row ) {
		$settings = json_decode( (string) $row->settings, true );
		$contents = json_decode( (string) $row->contents, true );
		$law      = isset( $settings['settings']['applicableLaw'] ) ? $settings['settings']['applicableLaw'] : 'gdpr';
		$source   = starter_lingue_cookie_file( 'banners/includes/contents/', $from );
		$source   = starter_lingue_cookie_flat( isset( $source[ $law ] ) ? $source[ $law ] : array() );
		$ready    = starter_lingue_cookie_file( 'banners/includes/contents/', $lang );
		$ready    = starter_lingue_cookie_flat( isset( $ready[ $law ] ) ? $ready[ $law ] : array() );
		$texts    = starter_lingue_cookie_flat( isset( $contents[ $from ] ) ? $contents[ $from ] : array() ) + $source;
		$labels   = array(
			'notice'           => __( 'Banner', 'starter-lingue' ),
			'categoryPreview'  => __( 'Banner', 'starter-lingue' ),
			'preferenceCenter' => __( 'Finestra delle preferenze', 'starter-lingue' ),
			'optoutPopup'      => __( 'Finestra di rinuncia', 'starter-lingue' ),
			'revisitConsent'   => __( 'Icona dei cookie', 'starter-lingue' ),
			'auditTable'       => __( 'Elenco dei cookie', 'starter-lingue' ),
			'videoPlaceholder' => __( 'Contenuto bloccato', 'starter-lingue' ),
		);

		foreach ( $texts as $path => $text ) {
			$part = strtok( $path, '/' );

			if ( 'gdpr' === $law && ( 'optoutPopup' === $part || false !== strpos( $path, 'donotSell' ) ) ) {
				continue; // Testi della legge californiana: con questo banner non si vedono.
			}

			$list[ 'cookie_' . $row->banner_id . '_' . str_replace( array( 'elements/', '/' ), array( '', '_' ), $path ) ] = array(
				'label'   => isset( $labels[ $part ] ) ? $labels[ $part ] : $part,
				'source'  => $text,
				'default' => starter_lingue_cookie_ready( $text, $lang, isset( $source[ $path ] ) ? $source[ $path ] : '', isset( $ready[ $path ] ) ? $ready[ $path ] : '' ),
				'at'      => array( 'cky_banners', 'banner_id', (int) $row->banner_id, 'contents', $path ),
			);
		}
	}

	$source = starter_lingue_cookie_file( 'cookies/includes/contents/categories/', $from );
	$ready  = starter_lingue_cookie_file( 'cookies/includes/contents/categories/', $lang );

	foreach ( $categories as $row ) {
		if ( ! $row->visibility ) {
			continue;
		}

		foreach ( array( 'name' => __( 'Categoria', 'starter-lingue' ), 'description' => __( 'Categoria: descrizione', 'starter-lingue' ) ) as $column => $label ) {
			$data     = json_decode( (string) $row->$column, true );
			$standard = isset( $source[ $row->slug ][ $column ] ) ? $source[ $row->slug ][ $column ] : '';
			$text     = ! empty( $data[ $from ] ) ? $data[ $from ] : $standard;

			$list[ "cookie_cat_{$row->slug}_{$column}" ] = array(
				'label'   => $label,
				'source'  => $text,
				'default' => starter_lingue_cookie_ready( $text, $lang, $standard, isset( $ready[ $row->slug ][ $column ] ) ? $ready[ $row->slug ][ $column ] : '' ),
				'at'      => array( 'cky_cookie_categories', 'category_id', (int) $row->category_id, $column, '' ),
			);
		}
	}

	foreach ( $cookies as $row ) {
		foreach ( array( 'description' => '', 'duration' => ': ' . __( 'durata', 'starter-lingue' ) ) as $column => $label ) {
			$data = json_decode( (string) $row->$column, true );
			$text = isset( $data[ $from ] ) ? (string) $data[ $from ] : '';

			$list[ "cookie_voce_{$row->cookie_id}_{$column}" ] = array(
				'label'   => 'Cookie ' . $row->name . $label,
				'source'  => $text,
				'default' => starter_lingue_cookie_ready( $text, $lang ),
				'at'      => array( 'cky_cookies', 'cookie_id', (int) $row->cookie_id, $column, '' ),
			);
		}
	}

	foreach ( $list as $name => $text ) {
		$list[ $name ]['source'] = starter_lingue_text_norm( $text['source'] );

		if ( ! preg_match( '/\p{L}/u', wp_strip_all_tags( $text['source'] ) ) ) {
			unset( $list[ $name ] );
		}
	}

	$cache[ $lang ] = $list;

	return $list;
}

add_filter(
	'starter_lingue_text_groups',
	static function ( $groups, $lang ) {
		if ( starter_lingue_cookie_dir() ) {
			$groups['cookie'] = array( __( 'Banner dei cookie', 'starter-lingue' ), starter_lingue_cookie_list( $lang ) );
		}

		return $groups;
	},
	30,
	2
);

/* ------------------------------------------------------------------ Scrittura in CookieYes */

/* Riporta nelle tabelle di CookieYes le traduzioni di tutte le lingue accese. L'originale non si tocca. */
function starter_lingue_cookie_sync() {
	global $wpdb;

	if ( ! starter_lingue_cookie_dir() ) {
		return;
	}

	$rows = array();

	foreach ( starter_lingue_others() as $lang ) {
		if ( cky_default_language() === $lang ) {
			continue;
		}

		foreach ( starter_lingue_cookie_list( $lang ) as $name => $text ) {
			list( $table, $key, $id, $column, $path ) = $text['at'];

			$value = starter_lingue_text( $name, $text['source'], $lang );
			$value = null !== $value ? $value : $text['default'];
			$cell  = "$table|$key|$id|$column";

			if ( ! isset( $rows[ $cell ] ) ) {
				$data          = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT `$column` FROM `{$wpdb->prefix}$table` WHERE `$key` = %d", $id ) ), true ); // phpcs:ignore WordPress.DB
				$rows[ $cell ] = is_array( $data ) ? $data : array();
			}

			if ( '' === $path ) {
				$rows[ $cell ][ $lang ] = $value;
				continue;
			}

			// Banner: si parte dai testi standard della lingua, così non resta mai un buco.
			if ( ! isset( $rows[ $cell ]['nuovo'][ $lang ] ) ) {
				$settings = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT settings FROM {$wpdb->prefix}cky_banners WHERE banner_id = %d", $id ) ), true ); // phpcs:ignore WordPress.DB
				$law      = isset( $settings['settings']['applicableLaw'] ) ? $settings['settings']['applicableLaw'] : 'gdpr';
				$standard = starter_lingue_cookie_file( 'banners/includes/contents/', $lang );
				$standard = $standard ? $standard : starter_lingue_cookie_file( 'banners/includes/contents/', 'en' );

				$rows[ $cell ]['nuovo'][ $lang ] = isset( $standard[ $law ] ) ? $standard[ $law ] : array();
			}

			if ( '' !== $value ) {
				$node =& $rows[ $cell ]['nuovo'][ $lang ];

				foreach ( explode( '/', $path ) as $step ) {
					$node =& $node[ $step ];
				}

				$node = $value;
				unset( $node );
			}
		}
	}

	foreach ( $rows as $cell => $data ) {
		list( $table, $key, $id, $column ) = explode( '|', $cell );

		if ( isset( $data['nuovo'] ) ) {
			$new = $data['nuovo'];
			unset( $data['nuovo'] );
			$data = array_merge( $data, $new );
		}

		$wpdb->update( $wpdb->prefix . $table, array( $column => wp_json_encode( $data ) ), array( $key => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	starter_lingue_cookie_clear();
	update_option( 'starter_lingue_cookie', starter_lingue_cookie_stamp(), false );
}

/* Copie già pronte del banner: si rifanno alla prossima visita. */
function starter_lingue_cookie_clear() {
	if ( ! starter_lingue_cookie_dir() ) {
		return;
	}

	delete_option( 'cky_banner_template' );

	if ( class_exists( '\CookieYes\Lite\Includes\Cache' ) ) {
		foreach ( array( 'banners', 'categories', 'cookies', 'banner_template' ) as $group ) {
			\CookieYes\Lite\Includes\Cache::delete( $group );
		}
	}
}

/* Cambia quando si accende una lingua o si aggiorna uno dei due plugin: allora i testi vanno riportati di nuovo. */
function starter_lingue_cookie_stamp() {
	return STARTER_LINGUE_VERSION . '|' . ( defined( 'CLI_VERSION' ) ? CLI_VERSION : '' ) . '|' . implode( ',', starter_lingue_others() );
}

add_action(
	'admin_init',
	static function () {
		if ( starter_lingue_cookie_dir() && ! wp_doing_ajax() && get_option( 'starter_lingue_cookie' ) !== starter_lingue_cookie_stamp() ) {
			starter_lingue_cookie_sync();
		}
	},
	50
);

/* Salvando dal suo pannello CookieYes riscrive i testi solo nelle lingue che conosce: si rimettono le altre (una volta, a fine richiesta). */
foreach ( array( 'cky_after_update_banner', 'cky_after_update_cookie_category', 'cky_after_update_cookie', 'starter_cookieyes_updated' ) as $starter_lingue_hook ) {
	add_action(
		$starter_lingue_hook,
		static function () {
			if ( ! has_action( 'shutdown', 'starter_lingue_cookie_sync' ) ) {
				add_action( 'shutdown', 'starter_lingue_cookie_sync' );
			}
		}
	);
}
unset( $starter_lingue_hook );

add_action(
	'starter_lingue_texts_saved',
	static function ( $lang, $names ) {
		if ( preg_grep( '/^cookie_/', (array) $names ) ) {
			starter_lingue_cookie_sync();
		}
	},
	10,
	2
);

/* Pagina legale tradotta, o con un indirizzo nuovo: i link del banner si rileggono. */
add_action( 'save_post_starter_tr', 'starter_lingue_cookie_clear' );
