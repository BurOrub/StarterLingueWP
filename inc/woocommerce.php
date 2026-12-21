<?php
/**
 * WooCommerce nelle altre lingue: schede, varianti, carrello, pagamento, ordini ed email.
 *
 * Prodotti, prezzi, scorte e ordini sono uno solo per tutte le lingue. Nell'ordine si salvano i nomi originali (il negozio li legge
 * sempre nella sua lingua) e la lingua del cliente: a lui pagine ed email arrivano nella sua, al negozio in quella principale.
 * In admin i dati restano quelli originali.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_ORDER = '_starter_lingua';

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( 'WooCommerce' ) ) {
			starter_lingue_wc_products();
			starter_lingue_wc_texts();
			starter_lingue_wc_orders();
			starter_lingue_wc_emails();
		}
	}
);

/* ------------------------------------------------------------------ Prodotti */

/* Scelta di un attributo scritto a mano ("Nero", "Taglia unica"…). */
function starter_lingue_wc_option( $value ) {
	return is_string( $value ) && '' !== $value && starter_lingue_is_foreign() ? starter_lingue_text_or( 'opzione_' . md5( starter_lingue_text_norm( $value ) ), $value ) : $value;
}

/* Nome tradotto di un prodotto; per una variante si traducono il nome del prodotto e le scelte ("Cotton T-shirt - S, Black"). */
function starter_lingue_wc_name( $product, $name ) {
	$parent = $product->get_parent_id();
	$post   = starter_lingue_post( $parent ? $parent : $product->get_id() );

	if ( ! $post || ! $product->is_type( 'variation' ) ) {
		return $post && ! $parent ? $post->post_title : $name;
	}

	$title = get_post_field( 'post_title', $parent, 'raw' );

	if ( 0 !== strpos( $name, $title ) ) {
		return $name; // Nome della variante scritto a mano.
	}

	$rest = substr( $name, strlen( $title ) );

	if ( 0 === strpos( $rest, ' - ' ) ) {
		$rest = ' - ' . implode( ', ', array_map( 'starter_lingue_wc_option', explode( ', ', substr( $rest, 3 ) ) ) );
	}

	return $post->post_title . $rest;
}

function starter_lingue_wc_products() {
	/*
	 * WooCommerce riscrive da solo, anche solo leggendo una variante, il suo nome nel database ("Maglietta - S, Nero"): deve restare quello
	 * originale. Lo stesso vale quando salva un prodotto o un ordine da una pagina in un'altra lingua: durante il salvataggio valgono i testi originali.
	 */
	add_filter(
		'woocommerce_product_variation_title',
		static function ( $title, $product, $base, $suffix ) {
			if ( ! starter_lingue_is_foreign() ) {
				return $title;
			}

			return starter_lingue_with(
				starter_lingue_default(),
				static function () use ( $product, $suffix ) {
					$title = get_post_field( 'post_title', $product->get_parent_id() );

					return '' !== $suffix ? $title . apply_filters( 'woocommerce_product_variation_title_attributes_separator', ' - ', $product ) . wc_get_formatted_variation( $product, true, false ) : $title;
				}
			);
		},
		1,
		4
	);

	$before = array();

	foreach ( array( 'product', 'order', 'order_item' ) as $object ) {
		add_action(
			"woocommerce_before_{$object}_object_save",
			static function () use ( &$before ) {
				$before[] = starter_lingue_current();
				starter_lingue_current( starter_lingue_default() );
			},
			0
		);
		add_action(
			"woocommerce_after_{$object}_object_save",
			static function () use ( &$before ) {
				if ( $before ) {
					starter_lingue_current( array_pop( $before ) );
				}
			},
			999
		);
	}

	// Nome e testi. Questi filtri valgono solo per quello che si mostra: quando WooCommerce salva legge i valori originali.
	foreach ( array( 'woocommerce_product_get_name', 'woocommerce_product_variation_get_name' ) as $hook ) {
		add_filter(
			$hook,
			static function ( $name, $product ) {
				return starter_lingue_is_foreign() ? starter_lingue_wc_name( $product, $name ) : $name;
			},
			5,
			2
		);
	}

	add_filter(
		'woocommerce_product_title',
		static function ( $title, $product ) {
			$post = starter_lingue_is_foreign() && $product->is_type( 'variation' ) ? starter_lingue_post( $product->get_parent_id() ) : null;

			return $post ? $post->post_title : $title;
		},
		5,
		2
	);

	foreach ( array( 'description' => 'post_content', 'short_description' => 'post_excerpt' ) as $prop => $field ) {
		add_filter(
			'woocommerce_product_get_' . $prop,
			static function ( $text, $product ) use ( $field ) {
				$post = starter_lingue_is_foreign() ? starter_lingue_post( $product->get_id() ) : null;

				return $post ? $post->$field : $text;
			},
			5,
			2
		);
	}

	foreach ( array( 'purchase_note' => '_purchase_note', 'button_text' => '_button_text' ) as $prop => $key ) {
		add_filter(
			'woocommerce_product_get_' . $prop,
			static function ( $text, $product ) use ( $key ) {
				$fields = '' !== $text && starter_lingue_is_foreign() ? starter_lingue_fields_now( $product->get_id() ) : array();

				return isset( $fields[ $key ] ) ? $fields[ $key ] : $text;
			},
			5,
			2
		);
	}

	add_filter(
		'woocommerce_product_variation_get_description',
		static function ( $text, $variation ) {
			$fields = '' !== $text && starter_lingue_is_foreign() ? starter_lingue_fields_now( $variation->get_parent_id() ) : array();
			$key    = 'variante_' . $variation->get_id();

			return isset( $fields[ $key ] ) ? $fields[ $key ] : $text;
		},
		5,
		2
	);

	// Campi dei prodotti nel riquadro della traduzione.
	add_filter(
		'starter_lingue_fields',
		static function ( $list, $post_id, $type ) {
			$product = 'product' === $type ? wc_get_product( $post_id ) : null;

			if ( ! $product ) {
				return $list;
			}

			$add = static function ( $key, $label, $text, $kind ) use ( &$list ) {
				$text = starter_lingue_text_norm( $text );

				if ( preg_match( '/\p{L}/u', $text ) ) {
					$list[ $key ] = array(
						'label'  => $label,
						'source' => $text,
						'type'   => $kind,
					);
				}
			};

			if ( $product->is_type( 'external' ) ) {
				$add( '_button_text', __( 'Testo del pulsante', 'starter-lingue' ), $product->get_button_text( 'edit' ), 'text' );
			}

			$add( '_purchase_note', __( 'Nota d\'acquisto', 'starter-lingue' ), $product->get_purchase_note( 'edit' ), 'textarea' );

			foreach ( $product->is_type( 'variable' ) ? $product->get_children() : array() as $id ) {
				$variation = wc_get_product( $id );

				if ( $variation ) {
					/* translators: %s: variante, es. "S, Nero". */
					$add( 'variante_' . $id, sprintf( __( 'Descrizione di «%s»', 'starter-lingue' ), $variation->get_attribute_summary( 'edit' ) ), $variation->get_description( 'edit' ), 'textarea' );
				}
			}

			return $list;
		},
		10,
		3
	);

	// Attributi: etichette ("Taglia") e scelte scritte a mano ("Nero"). Quelle da elenco sono termini (terms.php).
	add_filter(
		'woocommerce_attribute_label',
		static function ( $label ) {
			return starter_lingue_is_foreign() && is_string( $label ) && '' !== $label ? starter_lingue_text_or( 'attributo_' . md5( starter_lingue_text_norm( $label ) ), $label ) : $label;
		}
	);
	add_filter(
		'woocommerce_variation_option_name',
		static function ( $name, $term = null ) {
			return $term ? $name : starter_lingue_wc_option( $name );
		},
		10,
		2
	);
	add_filter(
		'woocommerce_attribute',
		static function ( $html, $attribute, $values ) {
			if ( ! starter_lingue_is_foreign() || ! $attribute instanceof WC_Product_Attribute || $attribute->is_taxonomy() ) {
				return $html;
			}

			return wpautop( wptexturize( implode( ', ', array_map( 'starter_lingue_wc_option', $values ) ) ) );
		},
		5,
		3
	);

	// Solo prodotti tradotti, anche dove WooCommerce li cerca per ID: correlati, consigliati, prodotti di un gruppo.
	$translated = static function ( $ids ) {
		return starter_lingue_is_foreign() && is_array( $ids ) ? array_values( array_filter( $ids, 'starter_lingue_row' ) ) : $ids;
	};

	add_filter( 'woocommerce_related_products', $translated );
	add_filter( 'woocommerce_product_get_upsell_ids', $translated );
	add_filter( 'woocommerce_product_get_cross_sell_ids', $translated );
	add_filter(
		'woocommerce_product_is_visible',
		static function ( $visible, $id ) {
			return $visible && ( ! starter_lingue_is_foreign() || 'product' !== get_post_type( $id ) || starter_lingue_row( $id ) );
		},
		10,
		2
	);
	add_filter(
		'woocommerce_product_get_children',
		static function ( $ids, $product ) use ( $translated ) {
			return $product->is_type( 'grouped' ) ? $translated( $ids ) : $ids;
		},
		10,
		2
	);

	// Mini carrello: la copia che il browser tiene da parte è diversa per ogni lingua.
	add_filter(
		'woocommerce_cart_fragment_name',
		static function ( $name ) {
			return starter_lingue_is_foreign() ? $name . '_' . starter_lingue_current() : $name;
		}
	);

	// Carrello e pagamento a blocchi parlano con l'API di WooCommerce, che ha un indirizzo solo: le si dice la lingua della pagina.
	add_action(
		'wp_enqueue_scripts',
		static function () {
			if ( starter_lingue_is_foreign() ) {
				wp_add_inline_script( 'wp-api-fetch', 'wp.apiFetch.use(function(o,n){if(/wc\/store/.test(o.path||o.url||"")){o=Object.assign({},o,{headers:Object.assign({},o.headers,{"X-Starter-Lingua":' . wp_json_encode( starter_lingue_current() ) . '})})}return n(o)});' );
			}
		}
	);
}

/* ------------------------------------------------------------------ Testi delle impostazioni di WooCommerce */

/* Opzioni con un testo che si vede sul sito; le etichette per il pannello sono in starter_lingue_wc_options(), che si può usare solo dopo "init". */
const STARTER_LINGUE_WC_OPTIONS = array(
	'woocommerce_checkout_privacy_policy_text',
	'woocommerce_registration_privacy_policy_text',
	'woocommerce_checkout_terms_and_conditions_checkbox_text',
	'woocommerce_demo_store_notice',
	'woocommerce_price_display_suffix',
	'woocommerce_email_footer_text',
);

function starter_lingue_wc_options() {
	return array(
		'woocommerce_checkout_privacy_policy_text'     => __( 'Privacy nel pagamento', 'starter-lingue' ),
		'woocommerce_registration_privacy_policy_text' => __( 'Privacy nella registrazione', 'starter-lingue' ),
		'woocommerce_checkout_terms_and_conditions_checkbox_text' => __( 'Casella dei termini', 'starter-lingue' ),
		'woocommerce_demo_store_notice'                => __( 'Avviso del negozio', 'starter-lingue' ),
		'woocommerce_price_display_suffix'             => __( 'Testo dopo il prezzo', 'starter-lingue' ),
		'woocommerce_email_footer_text'                => __( 'Email: testo in fondo', 'starter-lingue' ),
	);
}

/*
 * Molti testi delle impostazioni sono i predefiniti di WooCommerce, salvati in italiano quando si è configurato il negozio. Se il testo
 * è uno di quelli, la traduzione c'è già nei file di WooCommerce: si risale all'inglese e da lì alla lingua che serve.
 */
function starter_lingue_wc_ready( $source, $lang, $from = null ) {
	static $files = array(), $found = array();

	$from = $from ? $from : starter_lingue_default();
	$key  = $from . $lang . ' ' . $source;

	if ( isset( $found[ $key ] ) ) {
		return $found[ $key ];
	}

	$load = static function ( $lang ) use ( &$files ) {
		if ( ! isset( $files[ $lang ] ) ) {
			$file           = WP_LANG_DIR . '/plugins/woocommerce-' . starter_lingue_locale( $lang ) . '.l10n.php';
			$data           = is_readable( $file ) ? include $file : array();
			$files[ $lang ] = isset( $data['messages'] ) ? $data['messages'] : array();
		}

		return $files[ $lang ];
	};

	// "[privacy_policy]" nei file di WooCommerce è "%s".
	if ( false !== strpos( $source, '[privacy_policy]' ) ) {
		$found[ $key ] = str_replace( '%s', '[privacy_policy]', starter_lingue_wc_ready( str_replace( '[privacy_policy]', '%s', $source ), $lang, $from ) );

		return $found[ $key ];
	}

	$english = 'en' === $from ? $source : array_search( $source, $load( $from ), true );
	$text    = '';

	if ( is_string( $english ) ) {
		$mine = 'en' === $lang ? array() : $load( $lang );
		$text = 'en' === $lang ? $english : ( isset( $mine[ $english ] ) && is_string( $mine[ $english ] ) ? $mine[ $english ] : '' );
		$text = false !== strpos( $text, "\4" ) ? substr( strrchr( $text, "\4" ), 1 ) : $text;
	}

	$found[ $key ] = $text;

	return $text;
}

function starter_lingue_wc_text( $name, $source ) {
	if ( ! starter_lingue_is_foreign() || ! is_string( $source ) || ! preg_match( '/\p{L}/u', preg_replace( '/[\[{][^\]}]*[\]}]/', '', $source ) ) ) {
		return $source;
	}

	$text = starter_lingue_text( $name, $source );

	if ( null !== $text ) {
		return $text;
	}

	$ready = starter_lingue_wc_ready( $source, starter_lingue_current() );

	return '' !== $ready ? $ready : translate( $source, 'slug-theme' ); // phpcs:ignore WordPress.WP.I18n
}

function starter_lingue_wc_texts() {
	foreach ( STARTER_LINGUE_WC_OPTIONS as $option ) {
		add_filter(
			'option_' . $option,
			static function ( $value ) use ( $option ) {
				return starter_lingue_wc_text( 'wc_' . $option, $value );
			}
		);
	}

	// Metodi di pagamento: si cambiano le impostazioni già in lettura, così valgono per il pagamento classico e per quello a blocchi.
	add_filter(
		'woocommerce_payment_gateways',
		static function ( $gateways ) {
			static $done = false;

			if ( ! $done ) {
				$done = true;

				foreach ( starter_lingue_wc_gateways() as $id ) {
					add_filter(
						"option_woocommerce_{$id}_settings",
						static function ( $settings ) use ( $id ) {
							return starter_lingue_wc_gateway_settings( $id, $settings );
						}
					);
				}
			}

			return $gateways;
		},
		1
	);
	add_filter(
		'woocommerce_gateway_title',
		static function ( $title, $id ) {
			return starter_lingue_wc_text( "wc_pagamento_{$id}_title", $title );
		},
		5,
		2
	);
	add_filter(
		'woocommerce_gateway_description',
		static function ( $text, $id ) {
			return starter_lingue_wc_text( "wc_pagamento_{$id}_description", $text );
		},
		5,
		2
	);
	add_filter(
		'woocommerce_shipping_rate_label',
		static function ( $label, $rate = null ) {
			return $rate ? starter_lingue_wc_text( 'wc_spedizione_' . str_replace( ':', '_', $rate->get_id() ), $label ) : $label;
		},
		20,
		2
	);

	add_filter( 'starter_lingue_text_groups', 'starter_lingue_wc_groups', 13, 2 );
}

/* Metodi di pagamento con impostazioni salvate. */
function starter_lingue_wc_gateways() {
	global $wpdb;

	$order = get_option( 'woocommerce_gateway_order' );
	$ids   = is_array( $order ) ? array_keys( $order ) : array();

	return array_unique( array_merge( array( 'cod', 'bacs', 'cheque' ), array_filter( $ids, static function ( $id ) {
		return preg_match( '/^[a-z0-9_-]+$/i', $id );
	} ) ) );
}

function starter_lingue_wc_gateway_settings( $id, $settings ) {
	if ( ! starter_lingue_is_foreign() || ! is_array( $settings ) ) {
		return $settings;
	}

	foreach ( array( 'title', 'description', 'instructions' ) as $key ) {
		if ( ! empty( $settings[ $key ] ) ) {
			$settings[ $key ] = starter_lingue_wc_text( "wc_pagamento_{$id}_{$key}", $settings[ $key ] );
		}
	}

	return $settings;
}

/* Testi scritti a mano nelle impostazioni di un'email (oggetto, titolo, testo in più); i predefiniti non servono: li traduce WooCommerce. */
function starter_lingue_wc_email_custom( $email ) {
	$saved = (array) get_option( $email->get_option_key(), array() );
	$out   = array();

	foreach ( array( 'subject', 'heading', 'additional_content', 'subject_full', 'subject_partial', 'heading_full', 'heading_partial' ) as $key ) {
		if ( ! empty( $saved[ $key ] ) && is_string( $saved[ $key ] ) ) {
			$out[ $key ] = $saved[ $key ];
		}
	}

	return $out;
}

/* Gruppi "Negozio" e "Attributi" in Testi tradotti. */
function starter_lingue_wc_groups( $groups, $lang ) {
	global $wpdb;

	$list = array();
	$add  = static function ( &$list, $name, $label, $source ) use ( $lang ) {
		$source = starter_lingue_text_norm( $source );

		if ( preg_match( '/\p{L}/u', preg_replace( '/[\[{][^\]}]*[\]}]|<[^>]+>/', '', $source ) ) && ! isset( $list[ $name ] ) ) {
			$list[ $name ] = array(
				'label'   => $label,
				'source'  => $source,
				'default' => starter_lingue_wc_ready( $source, $lang ),
			);
		}
	};

	foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
		if ( 'yes' !== $gateway->enabled ) {
			continue;
		}

		foreach ( array( 'title' => __( 'nome', 'starter-lingue' ), 'description' => __( 'descrizione', 'starter-lingue' ), 'instructions' => __( 'istruzioni', 'starter-lingue' ) ) as $key => $label ) {
			$add( $list, "wc_pagamento_{$gateway->id}_{$key}", $gateway->get_method_title() . ': ' . $label, isset( $gateway->settings[ $key ] ) ? $gateway->settings[ $key ] : '' );
		}
	}

	$zones   = WC_Shipping_Zones::get_zones();
	$zones[] = array( 'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods() );

	foreach ( $zones as $zone ) {
		foreach ( $zone['shipping_methods'] as $method ) {
			$add( $list, "wc_spedizione_{$method->id}_{$method->instance_id}", __( 'Spedizione', 'starter-lingue' ), $method->title );
		}
	}

	foreach ( starter_lingue_wc_options() as $option => $label ) {
		$add( $list, 'wc_' . $option, $label, get_option( $option ) );
	}

	foreach ( WC()->mailer()->get_emails() as $email ) {
		if ( $email->is_customer_email() ) {
			foreach ( starter_lingue_wc_email_custom( $email ) as $key => $text ) {
				$add( $list, "wc_email_{$email->id}_{$key}", __( 'Email', 'starter-lingue' ) . ' «' . $email->get_title() . '»', $text );
			}
		}
	}

	$attributes = array();

	foreach ( wc_get_attribute_taxonomies() as $attribute ) {
		$add( $attributes, 'attributo_' . md5( starter_lingue_text_norm( $attribute->attribute_label ) ), __( 'Attributo', 'starter-lingue' ), $attribute->attribute_label );
	}

	foreach ( $wpdb->get_col( "SELECT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' AND p.post_status <> 'trash' WHERE m.meta_key = '_product_attributes' AND m.meta_value LIKE '%\"is_taxonomy\";i:0%'" ) as $raw ) { // phpcs:ignore WordPress.DB
		foreach ( (array) maybe_unserialize( $raw ) as $attribute ) {
			if ( ! is_array( $attribute ) || ! empty( $attribute['is_taxonomy'] ) ) {
				continue;
			}

			$add( $attributes, 'attributo_' . md5( starter_lingue_text_norm( $attribute['name'] ) ), __( 'Attributo', 'starter-lingue' ), $attribute['name'] );

			foreach ( wc_get_text_attributes( $attribute['value'] ) as $option ) {
				if ( mb_strlen( $option ) > 2 ) { // "S", "M", "A4" sono uguali ovunque.
					$add( $attributes, 'opzione_' . md5( starter_lingue_text_norm( $option ) ), $attribute['name'], $option );
				}
			}
		}
	}

	$groups['negozio']   = array( __( 'Negozio: pagamenti, spedizioni, email', 'starter-lingue' ), $list );
	$groups['attributi'] = array( __( 'Attributi dei prodotti', 'starter-lingue' ), $attributes );

	return $groups;
}

/* ------------------------------------------------------------------ Ordini */

/* Lingua in cui è stato fatto un ordine. */
function starter_lingue_order_lang( $order ) {
	$lang = $order instanceof WC_Abstract_Order ? (string) $order->get_meta( STARTER_LINGUE_ORDER ) : '';

	if ( '' === $lang && $order instanceof WC_Order_Refund ) {
		$parent = wc_get_order( $order->get_parent_id() );
		$lang   = $parent ? (string) $parent->get_meta( STARTER_LINGUE_ORDER ) : '';
	}

	return in_array( $lang, starter_lingue_others(), true ) ? $lang : starter_lingue_default();
}

function starter_lingue_wc_orders() {
	// Lingua del cliente e nome originale del pagamento. Vale per il pagamento classico e per quello a blocchi (che poi salva da solo).
	$keep = static function ( $order ) {
		$order->update_meta_data( STARTER_LINGUE_ORDER, starter_lingue_current() );

		if ( starter_lingue_is_foreign() && $order->get_payment_method() ) {
			$title = starter_lingue_with(
				starter_lingue_default(),
				static function () use ( $order ) {
					$settings = get_option( 'woocommerce_' . $order->get_payment_method() . '_settings' );

					return is_array( $settings ) && ! empty( $settings['title'] ) ? $settings['title'] : '';
				}
			);
			// Mai cambiato nelle impostazioni: è quello predefinito di WooCommerce, letto nella lingua della pagina.
			$title = '' !== $title ? $title : starter_lingue_wc_ready( $order->get_payment_method_title( 'edit' ), starter_lingue_default(), starter_lingue_current() );

			if ( '' !== $title ) {
				$order->set_payment_method_title( $title );
			}
		}
	};

	add_action( 'woocommerce_checkout_create_order', $keep, 99 );
	add_action(
		'woocommerce_store_api_checkout_update_order_meta',
		static function ( $order ) use ( $keep ) {
			$keep( $order );
			$order->save();
		},
		99
	);
	// Il pagamento a blocchi scrive il nome del metodo dopo: si ricontrolla appena prima di elaborare l'ordine.
	add_action(
		'woocommerce_store_api_checkout_order_processed',
		static function ( $order ) use ( $keep ) {
			$keep( $order );
			$order->save();
		},
		1
	);
	add_action(
		'woocommerce_checkout_create_order_line_item',
		static function ( $item, $key, $values ) {
			if ( starter_lingue_is_foreign() && ! empty( $values['data'] ) && $values['data'] instanceof WC_Product ) {
				$item->set_name(
					starter_lingue_with(
						starter_lingue_default(),
						static function () use ( $values ) {
							$class = 'Automattic\\WooCommerce\\Internal\\ProductVariations\\SelectedVariationName';
							$maker = class_exists( $class ) ? wc_get_container()->get( $class ) : null; // Nome con le scelte lasciate libere dalla variante.

							return $maker && method_exists( $maker, 'get_product_name' ) ? $maker->get_product_name( $values['data'], is_array( $values['variation'] ?? null ) ? $values['variation'] : array() ) : $values['data']->get_name();
						}
					)
				);
			}
		},
		99,
		3
	);
	add_action(
		'woocommerce_checkout_create_order_shipping_item',
		static function ( $item, $key, $package ) {
			$rates = isset( $package['rates'] ) ? $package['rates'] : array();

			foreach ( starter_lingue_is_foreign() ? $rates : array() as $rate ) {
				if ( (int) $rate->get_instance_id() === (int) $item->get_instance_id() && $rate->get_method_id() === $item->get_method_id() ) {
					$item->set_method_title(
						starter_lingue_with(
							starter_lingue_default(),
							static function () use ( $rate ) {
								return $rate->get_label();
							}
						)
					);
				}
			}
		},
		99,
		3
	);

	// Mostrando l'ordine al cliente (pagina dell'ordine, account, email) i nomi salvati si traducono.
	add_filter(
		'woocommerce_order_item_get_name',
		static function ( $name, $item ) {
			if ( ! starter_lingue_is_foreign() || ! $item instanceof WC_Order_Item_Product ) {
				return $name;
			}

			$product = $item->get_product();

			return $product && 0 === strpos( $name, get_post_field( 'post_title', $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(), 'raw' ) ) ? starter_lingue_wc_name( $product, $name ) : $name;
		},
		5,
		2
	);
	add_filter(
		'woocommerce_order_item_get_method_title',
		static function ( $title, $item ) {
			return $item instanceof WC_Order_Item_Shipping ? starter_lingue_wc_text( 'wc_spedizione_' . $item->get_method_id() . '_' . $item->get_instance_id(), $title ) : $title;
		},
		5,
		2
	);
	add_filter(
		'woocommerce_order_get_payment_method_title',
		static function ( $title, $order ) {
			return starter_lingue_wc_text( 'wc_pagamento_' . $order->get_payment_method() . '_title', $title );
		},
		5,
		2
	);
	add_filter(
		'woocommerce_order_item_display_meta_value',
		static function ( $value, $meta = null ) {
			$key = $meta && isset( $meta->key ) ? (string) $meta->key : '';

			return 0 === strpos( $key, 'pa_' ) ? $value : starter_lingue_wc_option( $value );
		},
		5,
		2
	);

	// "Colour: Black" non si ripete sotto a un nome che lo contiene già, anche tradotto.
	add_filter(
		'woocommerce_is_attribute_in_product_name',
		static function ( $in, $attribute, $name ) {
			return $in || ( starter_lingue_is_foreign() && '' !== (string) $attribute && false !== stripos( $name, starter_lingue_wc_option( $attribute ) ) );
		},
		10,
		3
	);

	// Chi si registra dal sito in un'altra lingua riceverà così anche le email dell'account.
	add_action(
		'woocommerce_created_customer',
		static function ( $user_id ) {
			if ( starter_lingue_is_foreign() ) {
				update_user_meta( $user_id, STARTER_LINGUE_ORDER, starter_lingue_current() );
			}
		},
		1
	);

	add_action(
		'woocommerce_admin_order_data_after_billing_address',
		static function ( $order ) {
			$lang = starter_lingue_order_lang( $order );

			if ( $lang !== starter_lingue_default() ) {
				echo '<p><strong>' . esc_html__( 'Lingua del cliente:', 'starter-lingue' ) . '</strong> ' . starter_lingue_flag( $lang ) . ' ' . esc_html( starter_lingue_name( $lang ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	);
}

/* ------------------------------------------------------------------ Email */

/* Lingua di un'email al cliente: quella dell'ordine, dell'utente, o della pagina da cui parte. */
function starter_lingue_wc_email_lang( $object, $page ) {
	if ( $object instanceof WC_Abstract_Order ) {
		return starter_lingue_order_lang( $object );
	}

	$lang = $object instanceof WP_User ? (string) get_user_meta( $object->ID, STARTER_LINGUE_ORDER, true ) : '';

	return in_array( $page, starter_lingue_others(), true ) || ! in_array( $lang, starter_lingue_others(), true ) ? $page : $lang;
}

/* WooCommerce avvisa quando comincia e quando finisce di preparare un'email. $step: 'start', 'customer', 'end'. */
function starter_lingue_wc_email_step( $step, $lang = '' ) {
	static $stack = array();

	$go = static function ( $lang ) {
		$done = switch_to_locale( starter_lingue_locale( $lang ) ) ? 1 : 0; // Prima i testi, poi la lingua: al contrario WordPress crederebbe di essere già a posto.
		starter_lingue_current( $lang );

		return $done;
	};

	if ( 'start' === $step ) {
		$page    = starter_lingue_current();
		$stack[] = array( $page, $go( starter_lingue_default() ) ); // Finché non si sa a chi va, la lingua è quella del negozio.
	} elseif ( 'page' === $step ) {
		return $stack ? $stack[ count( $stack ) - 1 ][0] : null;
	} elseif ( 'customer' === $step && $stack && starter_lingue_current() !== $lang ) {
		$stack[ count( $stack ) - 1 ][1] += $go( $lang );
	} elseif ( 'end' === $step && $stack ) {
		list( $page, $switched ) = array_pop( $stack );

		starter_lingue_current( $page ); // Prima la lingua, poi i testi: tornando indietro si ricaricano in quella della pagina.

		while ( $switched-- > 0 ) {
			restore_previous_locale();
		}
	}

	return null;
}

function starter_lingue_wc_emails() {
	add_filter(
		'woocommerce_allow_switching_email_locale',
		static function () {
			starter_lingue_wc_email_step( 'start' );

			return false; // Al posto del cambio di lingua di WooCommerce, che conosce solo quella del sito.
		},
		99
	);
	add_filter(
		'woocommerce_allow_restoring_email_locale',
		static function () {
			starter_lingue_wc_email_step( 'end' );

			return false;
		},
		99
	);

	add_filter(
		'woocommerce_email_classes',
		static function ( $emails ) {
			foreach ( $emails as $email ) {
				// Il destinatario è la prima cosa che WooCommerce chiede quando sa già di quale ordine si tratta.
				add_filter(
					'woocommerce_email_recipient_' . $email->id,
					static function ( $recipient, $object = null ) use ( $email ) {
						$page = $object && $email->is_customer_email() ? starter_lingue_wc_email_step( 'page' ) : null;

						if ( null !== $page ) {
							starter_lingue_wc_email_step( 'customer', starter_lingue_wc_email_lang( $object, $page ) );
						}

						return $recipient;
					},
					1,
					2
				);

				foreach ( array( 'subject', 'heading', 'additional_content' ) as $part ) {
					add_filter(
						"woocommerce_email_{$part}_{$email->id}",
						static function ( $text ) use ( $email, $part ) {
							return starter_lingue_is_foreign() ? starter_lingue_wc_email_text( $email, $part, $text ) : $text;
						},
						5
					);
				}
			}

			return $emails;
		},
		99
	);

	// Istruzioni di pagamento nell'email: il metodo le ha lette quando si è caricato, forse in un'altra lingua.
	add_action(
		'woocommerce_email_before_order_table',
		static function () {
			foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
				if ( isset( $gateway->instructions ) ) {
					$settings = get_option( $gateway->get_option_key() );

					if ( is_array( $settings ) && isset( $settings['instructions'] ) ) {
						$gateway->instructions = $settings['instructions'];
					} elseif ( $gateway->instructions ) {
						$gateway->init_form_fields(); // Mai salvate: vale il testo predefinito, riletto nella lingua di adesso.
						$gateway->instructions = isset( $gateway->form_fields['instructions']['default'] ) ? $gateway->form_fields['instructions']['default'] : $gateway->instructions;
					}
				}
			}
		},
		1
	);
}

/* Oggetto, titolo e testo in più di un'email. Se sono stati personalizzati e c'è la traduzione vale quella, altrimenti il testo standard di WooCommerce nella lingua giusta. */
function starter_lingue_wc_email_text( $email, $part, $text ) {
	$custom = starter_lingue_wc_email_custom( $email );

	if ( isset( $custom[ $part ] ) ) {
		$own = starter_lingue_wc_text( "wc_email_{$email->id}_{$part}", $custom[ $part ] );

		if ( $own !== $custom[ $part ] ) {
			return $email->format_string( $own );
		}
	} elseif ( 'additional_content' !== $part ) {
		return $text; // Già il testo standard, letto adesso.
	}

	$method = 'get_default_' . $part;

	return $email->format_string( $email->$method() );
}
