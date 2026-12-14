<?php
/**
 * Testi sparsi che non stanno in una pagina: opzioni di Personalizza, footer, voci di menu, testi fissi del tema.
 *
 * Ogni lingua ha la sua memoria (opzione "starter_lingue_testi_{lingua}"): nome del testo => [ originale, traduzione ].
 * Tenere anche l'originale serve a due cose: accorgersi se è cambiato e ritrovare la traduzione se il testo cambia posto
 * (per esempio una colonna del footer spostata). Si scrivono in Aspetto → Testi tradotti (texts-admin.php).
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Memoria di una lingua; con $set la salva. */
function starter_lingue_texts( $lang, $set = null ) {
	static $cache = array();

	if ( null !== $set ) {
		update_option( 'starter_lingue_testi_' . $lang, $set, false );
		$cache[ $lang ] = $set;
	} elseif ( ! isset( $cache[ $lang ] ) ) {
		$cache[ $lang ] = (array) get_option( 'starter_lingue_testi_' . $lang, array() );
	}

	return $cache[ $lang ];
}

/* A capo e spazi ai bordi non contano nel confronto. */
function starter_lingue_text_norm( $text ) {
	return trim( str_replace( "\r", '', (string) $text ) );
}

/**
 * Traduzione di un testo, oppure null.
 * 1) stesso nome e stesso originale; 2) stesso originale sotto un altro nome; 3) stesso nome ma originale cambiato: la traduzione resta
 * in uso finché non la si aggiorna (nella pagina dei testi è segnalata).
 */
function starter_lingue_text( $name, $source, $lang = null ) {
	static $by_source = array();

	$lang  = $lang ? $lang : starter_lingue_current();
	$texts = starter_lingue_texts( $lang );

	if ( ! $texts ) {
		return null;
	}

	$source = starter_lingue_text_norm( $source );

	if ( isset( $texts[ $name ] ) && $texts[ $name ][0] === $source ) {
		return $texts[ $name ][1];
	}

	if ( ! isset( $by_source[ $lang ] ) ) {
		$by_source[ $lang ] = array();

		foreach ( $texts as $row ) {
			$by_source[ $lang ] += array( $row[0] => $row[1] );
		}
	}

	if ( isset( $by_source[ $lang ][ $source ] ) ) {
		return $by_source[ $lang ][ $source ];
	}

	return isset( $texts[ $name ] ) ? $texts[ $name ][1] : null;
}

/* Come sopra, ma con un ripiego: la traduzione pronta del tema se il testo è uno di quelli fissi (es. "Contatti"), altrimenti l'originale. */
function starter_lingue_text_or( $name, $source ) {
	$text = starter_lingue_text( $name, $source );

	return null !== $text ? $text : translate( $source, 'slug-theme' ); // phpcs:ignore WordPress.WP.I18n
}

/* ------------------------------------------------------------------ Opzioni di Personalizza e footer (il tema le passa da qui) */

add_filter(
	'wpml_translate_single_string',
	static function ( $value, $domain = '', $name = '' ) {
		if ( ! starter_lingue_is_foreign() || 'Starter Theme' !== $domain || ! is_string( $value ) || '' === trim( $value ) ) {
			return $value;
		}

		return starter_lingue_text_or( $name, $value );
	},
	10,
	3
);

/* Motto del sito. */
add_filter(
	'option_blogdescription',
	static function ( $value ) {
		return '' !== $value && starter_lingue_is_foreign() ? starter_lingue_text_or( 'blogdescription', $value ) : $value;
	}
);

/* Link del footer (pagine legali, immagini, elenchi): portano alla pagina nella lingua giusta. */
add_filter( 'starter_footer_render_component', 'starter_lingue_localize_links', 20 );

/* ------------------------------------------------------------------ Testi fissi del tema */

/* Se per una lingua non c'è il file delle traduzioni del tema, meglio l'inglese dell'italiano. */
function starter_lingue_theme_mo( $locale ) {
	$dir  = get_template_directory() . '/languages/';
	$file = $dir . $locale . '.mo';

	return is_readable( $file ) ? $file : $dir . 'en_US.mo';
}

add_filter(
	'load_textdomain_mofile',
	static function ( $file, $domain ) {
		return 'slug-theme' === $domain && starter_lingue_is_foreign() && ! is_readable( $file ) ? starter_lingue_theme_mo( determine_locale() ) : $file;
	},
	10,
	2
);

/* Nome di un testo fisso nella memoria. $n = forma plurale. */
function starter_lingue_fixed_name( $text, $context = '', $n = 0 ) {
	return 'fisso_' . md5( $context . "\4" . $text ) . ( $n ? '_' . $n : '' );
}

function starter_lingue_fixed( $translation, $text, $context = '', $n = 0 ) {
	if ( ! starter_lingue_is_foreign() ) {
		return $translation;
	}

	$texts = starter_lingue_texts( starter_lingue_current() );
	$name  = $texts ? starter_lingue_fixed_name( $text, $context, $n ) : '';

	return $name && isset( $texts[ $name ] ) ? $texts[ $name ][1] : $translation;
}

add_filter(
	'gettext_slug-theme',
	static function ( $translation, $text ) {
		return starter_lingue_fixed( $translation, $text );
	},
	10,
	2
);
add_filter(
	'gettext_with_context_slug-theme',
	static function ( $translation, $text, $context ) {
		return starter_lingue_fixed( $translation, $text, $context );
	},
	10,
	3
);
add_filter(
	'ngettext_slug-theme',
	static function ( $translation, $single, $plural, $number ) {
		return starter_lingue_fixed( $translation, $single, '', 1 === (int) $number ? 0 : 1 );
	},
	10,
	4
);

/* ------------------------------------------------------------------ Elenco dei testi da tradurre (per la pagina nel pannello) */

/* Testi fissi: quelli del file inglese del tema, che contiene solo ciò che si vede sul sito. */
function starter_lingue_fixed_list( $lang ) {
	static $cache = array();

	if ( isset( $cache[ $lang ] ) ) {
		return $cache[ $lang ];
	}

	require_once ABSPATH . WPINC . '/pomo/po.php';

	$english = new PO();
	$own     = new PO();
	$file    = get_template_directory() . '/languages/en_US.po';
	$list    = array();

	if ( ! is_readable( $file ) || ! $english->import_from_file( $file ) ) {
		return $list;
	}

	$mine = preg_replace( '/\.mo$/', '.po', starter_lingue_theme_mo( starter_lingue_locale( $lang ) ) );

	if ( is_readable( $mine ) ) {
		$own->import_from_file( $mine );
	}

	foreach ( $english->entries as $key => $entry ) {
		$forms = $entry->is_plural ? array( $entry->singular, $entry->plural ) : array( $entry->singular );
		$mine  = isset( $own->entries[ $key ] ) ? $own->entries[ $key ]->translations : array();

		foreach ( $forms as $n => $source ) {
			$list[ starter_lingue_fixed_name( $entry->singular, (string) $entry->context, $n ) ] = array(
				'label'   => '',
				'source'  => $source,
				'default' => isset( $mine[ $n ] ) ? $mine[ $n ] : '',
			);
		}
	}

	uasort(
		$list,
		static function ( $a, $b ) {
			return strnatcasecmp( remove_accents( $a['source'] ), remove_accents( $b['source'] ) );
		}
	);

	$cache[ $lang ] = $list;

	return $list;
}

/* Opzioni di Personalizza: nome => [ etichetta, valore ]. Un testo vuoto non si elenca. */
function starter_lingue_option_list() {
	$mod = static function ( $key, $fallback = '' ) {
		return (string) get_theme_mod( $key, $fallback );
	};

	$list = array(
		'blogdescription' => array( __( 'Motto del sito', 'starter-lingue' ), get_option( 'blogdescription' ) ),
		'topbar_text'     => array( __( 'Barra annunci: un annuncio per riga', 'starter-lingue' ), $mod( 'starter_topbar_text' ) ),
		'topbar_label'    => array( __( 'Barra annunci: etichetta', 'starter-lingue' ), $mod( 'starter_topbar_label' ) ),
		'cta_text'        => array( __( 'Pulsante dell\'header', 'starter-lingue' ), $mod( 'starter_cta_text', __( 'Contattami', 'slug-theme' ) ) ), // phpcs:ignore WordPress.WP.I18n
		'whatsapp_text'   => array( __( 'Pulsante WhatsApp', 'starter-lingue' ), function_exists( 'starter_whatsapp_opt' ) ? starter_whatsapp_opt( 'text' ) : '' ),
	);

	if ( function_exists( 'starter_preloader_mode' ) && in_array( starter_preloader_mode(), array( 'dissolvenza', 'tendina' ), true ) ) {
		$list['preloader_text'] = array( __( 'Scritta del caricamento', 'starter-lingue' ), $mod( 'starter_preloader_text', __( 'Caricamento…', 'slug-theme' ) ) ); // phpcs:ignore WordPress.WP.I18n
	}

	if ( in_array( $mod( 'starter_portfolio_single_transition' ), array( 'dissolvenza', 'tendina' ), true ) ) {
		$list['portfolio_single_text'] = array( __( 'Scritta tra un progetto e l\'altro', 'starter-lingue' ), $mod( 'starter_portfolio_single_text', __( 'Caricamento', 'slug-theme' ) ) ); // phpcs:ignore WordPress.WP.I18n
	}

	if ( get_theme_mod( 'starter_shop_test_mode', false ) ) {
		$list['shop_test_text'] = array( __( 'Avviso negozio in prova', 'starter-lingue' ), $mod( 'starter_shop_test_text' ) );
	}

	return $list;
}

/* Footer in uso: i testi di ogni zona, più copyright, contatti e link legali. */
function starter_lingue_footer_list() {
	if ( ! function_exists( 'starter_footer_layout' ) || ! function_exists( 'starter_footer_style' ) ) {
		return array();
	}

	$style      = starter_footer_style();
	$slots      = starter_footer_style_slots();
	$slots      = isset( $slots[ $style ] ) ? $slots[ $style ] : array();
	$components = starter_footer_components();
	$list       = array();

	foreach ( starter_footer_layout( $style ) as $slot => $items ) {
		foreach ( $items as $index => $item ) {
			$type = isset( $item['type'], $components[ $item['type'] ] ) ? $components[ $item['type'] ] : null;

			foreach ( $type ? $type['fields'] : array() as $key => $field ) {
				if ( in_array( $field['type'], array( 'text', 'textarea' ), true ) && isset( $item[ $key ] ) ) {
					$list[ "footer_{$style}_{$slot}_{$index}_{$key}" ] = array( $slots[ $slot ] . ' → ' . $type['label'] . ': ' . strtok( $field['label'], '(,:' ), $item[ $key ] );
				}
			}
		}
	}

	$mod = static function ( $key, $fallback = '' ) {
		return (string) get_theme_mod( $key, $fallback );
	};

	return $list + array(
		'footer_contacts'      => array( __( 'Contatti: una voce per riga', 'starter-lingue' ), $mod( 'starter_footer_contacts' ) ),
		'footer_copyright'     => array( __( 'Copyright', 'starter-lingue' ), $mod( 'starter_footer_copyright', __( '© {anno} {sito}. Tutti i diritti riservati.', 'slug-theme' ) ) ), // phpcs:ignore WordPress.WP.I18n
		'footer_privacy_label' => array( __( 'Link privacy', 'starter-lingue' ), $mod( 'starter_footer_privacy_label' ) ),
		'footer_cookie_label'  => array( __( 'Link cookie', 'starter-lingue' ), $mod( 'starter_footer_cookie_label' ) ),
		'footer_terms_label'   => array( __( 'Link termini', 'starter-lingue' ), $mod( 'starter_footer_terms_label' ) ),
		'footer_credits_label' => array( __( 'Link crediti', 'starter-lingue' ), $mod( 'starter_footer_credits_label' ) ),
	);
}

/* Voci di menu che non prendono il nome dalla loro pagina: link personalizzati, categorie ed etichette cambiate a mano. */
function starter_lingue_menu_list() {
	$list = array();

	foreach ( wp_get_nav_menus() as $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
			if ( 'post_type' !== $item->type || '' !== $item->post_title ) {
				$list[ 'menu_' . $item->ID ] = array( $menu->name, $item->title );
			}
		}
	}

	return $list;
}

/**
 * Tutto quello che si può tradurre, a gruppi: id => [ nome, testi ]. Ogni testo: label, source, default (traduzione già pronta, se c'è).
 */
function starter_lingue_text_groups( $lang ) {
	$switched = switch_to_locale( get_locale() ); // I valori predefiniti del tema vanno letti nella lingua del sito, non in quella di chi è collegato.
	$groups   = array(
		'sito'   => array( __( 'Header, barra annunci e avvisi', 'starter-lingue' ), starter_lingue_option_list() ),
		'footer' => array( __( 'Footer', 'starter-lingue' ), starter_lingue_footer_list() ),
		'menu'   => array( __( 'Menu', 'starter-lingue' ), starter_lingue_menu_list() ),
	);

	if ( $switched ) {
		restore_previous_locale();
	}

	$fixed = starter_lingue_fixed_list( $lang );
	$ready = array_column( $fixed, 'default', 'source' );

	foreach ( $groups as $id => $group ) {
		$list = array();

		foreach ( $group[1] as $name => $text ) {
			$source = starter_lingue_text_norm( $text[1] );

			// Niente righe per testi vuoti, solo shortcode, o senza parole (numeri, simboli).
			if ( ! preg_match( '/\p{L}/u', preg_replace( '/\[[^\]]*\]/', '', $source ) ) ) {
				continue;
			}

			$list[ $name ] = array(
				'label'   => $text[0],
				'source'  => $source,
				'default' => isset( $ready[ $source ] ) ? $ready[ $source ] : '',
			);
		}

		$groups[ $id ][1] = $list;
	}

	$groups = (array) apply_filters( 'starter_lingue_text_groups', $groups, $lang );

	$groups['fissi'] = array( __( 'Testi fissi del tema', 'starter-lingue' ), $fixed );

	return $groups;
}
