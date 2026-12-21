<?php
/**
 * Per i motori di ricerca: le versioni della pagina nelle altre lingue (hreflang). Per chi visita: lingua del browser alla prima visita.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Indirizzi della pagina corrente nelle lingue in cui esiste davvero. */
function starter_lingue_alternates() {
	$urls = array();

	foreach ( starter_lingue_all() as $code ) {
		$url = starter_lingue_page_url( $code );

		if ( '' !== $url ) {
			$urls[ $code ] = $url;
		}
	}

	return $urls;
}

/* La pagina che si sta guardando (contenuto, categoria o home) in un'altra lingua; '' se non c'è. */
function starter_lingue_page_url( $lang ) {
	$id   = starter_lingue_current_object();
	$term = $id ? null : starter_lingue_current_term();

	if ( $id ) {
		return starter_lingue_permalink( $id, $lang );
	}

	if ( $term ) {
		return starter_lingue_term_url( $term->term_id, $term->taxonomy, $lang );
	}

	return is_front_page() ? starter_lingue_home( $lang ) : '';
}

add_action(
	'wp_head',
	static function () {
		if ( starter_lingue_previewing() ) {
			echo '<meta name="robots" content="noindex">' . "\n";

			return;
		}

		$urls = starter_lingue_alternates();
		$page = max( 1, (int) get_query_var( 'paged' ) );

		if ( 1 === $page && count( $urls ) > 1 ) {
			foreach ( $urls as $code => $url ) {
				printf( '<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr( $code ), esc_url( $url ) );
			}

			printf( '<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url( $urls[ starter_lingue_default() ] ) );
		}

		if ( ! starter_lingue_setting( 'browser' ) || is_customize_preview() ) {
			return;
		}

		/*
		 * Lingua del browser: lo decide il browser e non il server, così funziona anche con le pagine in cache.
		 * Non tocca i motori di ricerca, chi arriva da un'altra pagina del sito e chi ha già scelto una lingua dal selettore. La scelta
		 * vale per la visita in corso (sessionStorage): alla prossima si torna alla lingua del browser.
		 */
		?>
<script data-no-optimize="1" data-no-defer="1">
(function(u,c,d){var k='starter_lingua',s=null;
try{localStorage.removeItem(k)}catch(x){}
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[hreflang]');if(a){try{sessionStorage.setItem(k,a.hreflang)}catch(x){}}},true);
if(c!==d||/bot|crawl|spider|slurp|lighthouse|facebookexternalhit|preview/i.test(navigator.userAgent))return;
if(document.referrer&&document.referrer.indexOf(location.origin+'/')===0)return;
try{s=sessionStorage.getItem(k)}catch(x){}
var l=s?[s]:(navigator.languages||[navigator.language||'']);
for(var i=0;i<l.length;i++){var g=String(l[i]).slice(0,2).toLowerCase();if(g===d)return;if(u[g]){location.replace(u[g]+location.search+location.hash);return}}
})(<?php echo wp_json_encode( $urls, JSON_HEX_TAG | JSON_HEX_AMP ); ?>,<?php echo wp_json_encode( starter_lingue_current() ); ?>,<?php echo wp_json_encode( starter_lingue_default() ); ?>);
</script>
		<?php
	},
	2
);

/* Lingue da destra a sinistra (arabo). WordPress lo sa dal suo pacchetto della lingua: se non è installato, glielo si dice qui. */
add_action(
	'after_setup_theme',
	static function () {
		if ( 'ar' === starter_lingue_current() && isset( $GLOBALS['wp_locale'] ) ) {
			$GLOBALS['wp_locale']->text_direction = 'rtl';
		}
	}
);
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_rtl() ) {
			wp_enqueue_style( 'starter-lingue-rtl', STARTER_LINGUE_URL . 'assets/rtl.css', array(), (string) filemtime( STARTER_LINGUE_DIR . 'assets/rtl.css' ) );
		}
	},
	99
);
