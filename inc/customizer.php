<?php
/**
 * Personalizza → Opzioni → Traduzioni.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function starter_lingue_sanitize_codes( $value ) {
	$codes = array_map( 'sanitize_key', explode( ',', (string) $value ) );

	return implode( ',', array_unique( array_intersect( $codes, array_keys( starter_lingue_catalog() ) ) ) );
}

add_action(
	'customize_register',
	static function ( $wp_customize ) {
		/* Elenco di lingue con bandierina e casella: il valore salvato è "en,de". */
		class Starter_Lingue_Languages_Control extends WP_Customize_Control {
			public $type = 'starter_lingue_languages';

			public function render_content() {
				$active = explode( ',', (string) $this->value() );

				echo '<span class="customize-control-title">' . esc_html( $this->label ) . '</span>';
				echo '<span class="description customize-control-description">' . esc_html( $this->description ) . '</span>';

				foreach ( array_keys( starter_lingue_catalog() ) as $code ) {
					if ( starter_lingue_default() === $code ) {
						continue;
					}

					printf(
						'<label style="display:flex;align-items:center;gap:8px;margin:7px 0"><input type="checkbox" data-starter-lingua value="%1$s"%2$s onchange="var b=this.closest(\'li\'),h=b.querySelector(\'[data-starter-lingue]\');h.value=Array.prototype.map.call(b.querySelectorAll(\'[data-starter-lingua]:checked\'),function(i){return i.value}).join(\',\');jQuery(h).trigger(\'change\')">%3$s %4$s <code style="margin-left:auto">/%1$s/</code></label>',
						esc_attr( $code ),
						checked( in_array( $code, $active, true ), true, false ),
						starter_lingue_flag( $code ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						esc_html( starter_lingue_name( $code ) )
					);
				}

				echo '<input type="hidden" data-starter-lingue value="' . esc_attr( $this->value() ) . '" ';
				$this->link();
				echo '>';
			}
		}

		$args = array(
			'title'    => __( 'Traduzioni', 'starter-lingue' ),
			'priority' => 13,
		);

		if ( $wp_customize->get_panel( 'starter_options' ) ) {
			$args['panel'] = 'starter_options';
		}

		$wp_customize->add_section( 'starter_lingue', $args );

		$settings = array(
			'languages' => array( '', 'starter_lingue_sanitize_codes' ),
			'switcher'  => array(
				'page',
				static function ( $value ) {
					return 'home' === $value ? 'home' : 'page';
				},
			),
			'browser'   => array( false, 'rest_sanitize_boolean' ),
		);

		foreach ( $settings as $key => $setting ) {
			$wp_customize->add_setting(
				'starter_lingue[' . $key . ']',
				array(
					'type'              => 'option',
					'capability'        => 'edit_theme_options',
					'default'           => $setting[0],
					'sanitize_callback' => $setting[1],
				)
			);
		}

		$wp_customize->add_control(
			new Starter_Lingue_Languages_Control(
				$wp_customize,
				'starter_lingue_languages',
				array(
					'section'     => 'starter_lingue',
					'settings'    => 'starter_lingue[languages]',
					'label'       => __( 'Lingue del sito', 'starter-lingue' ),
					/* translators: %s: lingua principale. */
					'description' => sprintf( __( 'Lingua principale: %s. Scegli le altre.', 'starter-lingue' ), starter_lingue_name( starter_lingue_default() ) ),
				)
			)
		);

		$wp_customize->add_control(
			'starter_lingue_switcher',
			array(
				'section'  => 'starter_lingue',
				'settings' => 'starter_lingue[switcher]',
				'type'     => 'select',
				'label'    => __( 'Il selettore di lingua porta', 'starter-lingue' ),
				'choices'  => array(
					'page' => __( 'Alla stessa pagina tradotta', 'starter-lingue' ),
					'home' => __( 'Alla home della lingua', 'starter-lingue' ),
				),
			)
		);

		$wp_customize->add_control(
			'starter_lingue_browser',
			array(
				'section'  => 'starter_lingue',
				'settings' => 'starter_lingue[browser]',
				'type'     => 'checkbox',
				'label'    => __( 'Alla prima visita apri il sito nella lingua del browser', 'starter-lingue' ),
			)
		);

		if ( starter_lingue_enabled() ) {
			$wp_customize->add_control(
				'starter_lingue_texts',
				array(
					'section'     => 'starter_lingue',
					'settings'    => array(),
					'type'        => 'hidden',
					'description' => sprintf( '<a class="button" style="font-style:normal" href="%s" target="_blank">%s</a>', esc_url( admin_url( 'themes.php?page=starter-lingue-testi' ) ), esc_html__( 'Traduci menu, footer e moduli', 'starter-lingue' ) ),
				)
			);
		}
	},
	30
);

/* Lingue appena accese: si scaricano i testi di WordPress in quella lingua (date, messaggi…). */
add_action(
	'customize_save_after',
	static function () {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		foreach ( starter_lingue_others() as $code ) {
			$locale = starter_lingue_locale( $code );

			if ( 'en_US' !== $locale && ! in_array( $locale, get_available_languages(), true ) && wp_can_install_language_pack() ) {
				wp_download_language_pack( $locale );
			}
		}
	}
);

/* Icona accanto al nome della sezione, come le altre Opzioni del tema. */
add_filter(
	'starter_customize_section_icons',
	static function ( $icons ) {
		$icons['starter_lingue'] = 'f326';

		return $icons;
	}
);
