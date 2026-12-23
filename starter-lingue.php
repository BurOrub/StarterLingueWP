<?php
/**
 * Plugin Name: Orub Lingue
 * Description: Traduzioni del sito per Orub Starter Theme: un solo contenuto, con una versione per ogni lingua (/en/, /de/…). Impostazioni in Personalizza → Opzioni → Traduzioni.
 * Version: 0.5.9
 * Plugin URI: https://github.com/BurOrub/StarterLingueWP
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Denis Burani
 * Author URI: https://buranidenis.com
 * License: GPL-2.0-or-later
 * Text Domain: starter-lingue
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Con WPML attivo questo plugin resta spento: userebbero gli stessi agganci.
if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
	return;
}

define( 'STARTER_LINGUE_VERSION', '0.5.9' );
define( 'STARTER_LINGUE_FILE', __FILE__ );
define( 'STARTER_LINGUE_DIR', plugin_dir_path( __FILE__ ) );
define( 'STARTER_LINGUE_URL', plugin_dir_url( __FILE__ ) );

require_once STARTER_LINGUE_DIR . 'inc/i18n.php';
require_once STARTER_LINGUE_DIR . 'inc/config.php';
require_once STARTER_LINGUE_DIR . 'inc/customizer.php';
require_once STARTER_LINGUE_DIR . 'inc/store.php';
require_once STARTER_LINGUE_DIR . 'inc/updater.php';

Starter_Lingue_Updater::init();

register_activation_hook( __FILE__, 'starter_lingue_install' );

// Senza altre lingue accese si caricano solo le impostazioni: il sito resta com'è.
if ( starter_lingue_enabled() ) {
	require_once STARTER_LINGUE_DIR . 'inc/router.php';
	require_once STARTER_LINGUE_DIR . 'inc/texts.php';
	require_once STARTER_LINGUE_DIR . 'inc/terms.php';
	require_once STARTER_LINGUE_DIR . 'inc/forms.php';
	require_once STARTER_LINGUE_DIR . 'inc/media.php';
	require_once STARTER_LINGUE_DIR . 'inc/content.php';
	require_once STARTER_LINGUE_DIR . 'inc/fields.php';
	require_once STARTER_LINGUE_DIR . 'inc/woocommerce.php';
	require_once STARTER_LINGUE_DIR . 'inc/cookies.php';
	require_once STARTER_LINGUE_DIR . 'inc/head.php';
	require_once STARTER_LINGUE_DIR . 'inc/seo.php';
	require_once STARTER_LINGUE_DIR . 'inc/sync.php';

	if ( is_admin() ) {
		require_once STARTER_LINGUE_DIR . 'inc/admin.php';
		require_once STARTER_LINGUE_DIR . 'inc/admin-bar.php';
		require_once STARTER_LINGUE_DIR . 'inc/texts-admin.php';
		require_once STARTER_LINGUE_DIR . 'inc/csv.php';
		require_once STARTER_LINGUE_DIR . 'inc/transfer.php';
	}
}
