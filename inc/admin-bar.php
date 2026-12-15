<?php
/**
 * Bandierine nella barra nera del pannello: si sceglie una lingua e gli elenchi di pagine, articoli, prodotti… mostrano solo le voci
 * che hanno una traduzione in quella lingua, con il titolo tradotto; il clic apre la traduzione. "Tutte le lingue" toglie il filtro.
 * La scelta è di ogni utente e resta finché non la cambia.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_VIEW_META = 'starter_lingue_vista';

/* Lingua scelta dall'utente per gli elenchi, oppure '' (tutte). */
function starter_lingue_admin_view() {
	$lang = (string) get_user_meta( get_current_user_id(), STARTER_LINGUE_VIEW_META, true );

	return in_array( $lang, starter_lingue_others(), true ) ? $lang : '';
}

/* Vero se siamo nell'elenco di un tipo di contenuto traducibile con una lingua scelta. */
function starter_lingue_admin_view_list() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen && 'edit' === $screen->base && in_array( $screen->post_type, starter_lingue_types(), true ) && '' !== starter_lingue_admin_view();
}

/* ------------------------------------------------------------------ Scelta della lingua */

add_action(
	'admin_init',
	static function () {
		if ( ! isset( $_GET['starter_lingue_vista'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		check_admin_referer( 'starter_lingue_vista' );

		$lang = sanitize_key( wp_unslash( $_GET['starter_lingue_vista'] ) );

		if ( in_array( $lang, starter_lingue_others(), true ) ) {
			update_user_meta( get_current_user_id(), STARTER_LINGUE_VIEW_META, $lang );
		} else {
			delete_user_meta( get_current_user_id(), STARTER_LINGUE_VIEW_META );
		}

		wp_safe_redirect( remove_query_arg( array( 'starter_lingue_vista', '_wpnonce', 'paged' ) ) );
		exit;
	}
);

add_action(
	'admin_bar_menu',
	static function ( WP_Admin_Bar $bar ) {
		if ( ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$current = starter_lingue_admin_view();
		$link    = static function ( $lang ) {
			return wp_nonce_url( add_query_arg( 'starter_lingue_vista', '' === $lang ? 'tutte' : $lang ), 'starter_lingue_vista' );
		};
		$all     = '<span class="ab-icon dashicons dashicons-translation" aria-hidden="true"></span>';

		$bar->add_node(
			array(
				'id'    => 'starter-lingue',
				'title' => ( '' === $current ? $all . '<span class="ab-label">' . esc_html__( 'Tutte le lingue', 'starter-lingue' ) . '</span>' : starter_lingue_flag( $current ) . '<span class="ab-label">' . esc_html( starter_lingue_name( $current ) ) . '</span>' ),
				'href'  => false,
				'meta'  => array( 'title' => __( 'Lingua degli elenchi', 'starter-lingue' ) ),
			)
		);

		$bar->add_node(
			array(
				'parent' => 'starter-lingue',
				'id'     => 'starter-lingue-tutte',
				'title'  => $all . esc_html__( 'Tutte le lingue', 'starter-lingue' ),
				'href'   => $link( '' ),
				'meta'   => array( 'class' => '' === $current ? 'is-current' : '' ),
			)
		);

		foreach ( starter_lingue_others() as $code ) {
			$bar->add_node(
				array(
					'parent' => 'starter-lingue',
					'id'     => 'starter-lingue-' . $code,
					'title'  => starter_lingue_flag( $code ) . esc_html( starter_lingue_name( $code ) ),
					'href'   => $link( $code ),
					'meta'   => array( 'class' => $code === $current ? 'is-current' : '' ),
				)
			);
		}
	},
	80
);

add_action(
	'admin_enqueue_scripts',
	static function () {
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-admin-bar-starter-lingue .starter-flag{display:inline-block;width:21px;height:14px;border-radius:2px;box-shadow:0 0 0 1px rgba(255,255,255,.25);vertical-align:middle;margin:-3px 8px 0 0}'
			. '#wpadminbar #wp-admin-bar-starter-lingue > .ab-item .ab-icon:before{top:2px}'
			. '#wpadminbar #wp-admin-bar-starter-lingue .ab-submenu .ab-item{display:flex;align-items:center;gap:0}'
			. '#wpadminbar #wp-admin-bar-starter-lingue .ab-submenu .dashicons{font:normal 20px/1 dashicons;margin:0 9px 0 0;width:20px;color:inherit}'
			. '#wpadminbar #wp-admin-bar-starter-lingue .is-current > .ab-item{font-weight:600;color:#72aee6}'
			. '@media screen and (max-width:782px){#wpadminbar #wp-admin-bar-starter-lingue{display:block}#wpadminbar #wp-admin-bar-starter-lingue > .ab-item .ab-label{display:none}#wpadminbar #wp-admin-bar-starter-lingue > .ab-item{padding:0 12px}#wpadminbar #wp-admin-bar-starter-lingue > .ab-item .starter-flag{margin:15px 0 0}}'
		);
	}
);

/* ------------------------------------------------------------------ Elenchi filtrati */

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ) {
		if ( ! $query->is_main_query() || ! starter_lingue_admin_view_list() ) {
			return;
		}

		$query->set( 'starter_lingue_vista', starter_lingue_admin_view() );
	}
);

add_filter(
	'posts_where',
	static function ( $where, WP_Query $query ) {
		global $wpdb;

		$lang = (string) $query->get( 'starter_lingue_vista' );

		if ( '' === $lang ) {
			return $where;
		}

		return $where . $wpdb->prepare(
			" AND {$wpdb->posts}.ID IN ( SELECT t.original_id FROM " . starter_lingue_table() . " t INNER JOIN {$wpdb->posts} tr ON tr.ID = t.translation_id WHERE t.lang = %s AND tr.post_status <> 'trash' )", // phpcs:ignore WordPress.DB.PreparedSQL
			$lang
		);
	},
	10,
	2
);

/* Titolo e link della voce = quelli della traduzione. */
add_action(
	'current_screen',
	static function () {
		if ( ! starter_lingue_admin_view_list() ) {
			return;
		}

		$lang        = starter_lingue_admin_view();
		$translation = static function ( $id ) use ( $lang ) {
			$rows = starter_lingue_rows( (int) $id );

			return isset( $rows[ $lang ] ) && 'trash' !== $rows[ $lang ]->post_status ? (int) $rows[ $lang ]->translation_id : 0;
		};

		add_filter(
			'the_posts',
			static function ( $posts, WP_Query $query ) {
				if ( $query->get( 'starter_lingue_vista' ) && $posts ) {
					starter_lingue_prime( wp_list_pluck( $posts, 'ID' ) );
				}

				return $posts;
			},
			10,
			2
		);

		add_filter(
			'the_title',
			static function ( $title, $id = 0 ) use ( $translation ) {
				$tr = $id ? $translation( $id ) : 0;

				return $tr ? get_post_field( 'post_title', $tr, 'raw' ) : $title;
			},
			10,
			2
		);

		add_filter(
			'get_edit_post_link',
			static function ( $link, $id, $context ) use ( $translation ) {
				$tr = $translation( $id );

				if ( ! $tr ) {
					return $link;
				}

				$url = admin_url( 'post.php?post=' . $tr . '&action=edit' );

				return 'display' === $context ? esc_url( $url ) : $url;
			},
			10,
			3
		);

		add_action(
			'admin_notices',
			static function () use ( $lang ) {
				printf(
					'<div class="notice notice-info starter-tr-vista"><p>%1$s <strong>%2$s</strong> %3$s <a href="%4$s">%5$s</a></p></div>',
					starter_lingue_flag( $lang ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_html( sprintf( /* translators: %s: lingua */ __( 'Stai vedendo solo le voci tradotte in %s', 'starter-lingue' ), starter_lingue_name( $lang ) ) ),
					esc_html__( '(anche in bozza), con il titolo tradotto: il clic apre la traduzione. I numeri in alto contano tutte le voci.', 'starter-lingue' ),
					esc_url( wp_nonce_url( add_query_arg( 'starter_lingue_vista', 'tutte' ), 'starter_lingue_vista' ) ),
					esc_html__( 'Mostra tutte le lingue', 'starter-lingue' )
				);
			}
		);
	}
);
