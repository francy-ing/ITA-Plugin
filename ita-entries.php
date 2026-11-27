<?php
/**
 * Plugin Name: ITA Entries
 * Description: Iscrizioni, prodotti e prezzi per International Taste Awards.
 * Version: 0.12.0
 * Requires PHP: 8.0
 * Text Domain: ita-entries
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'ITA_ENTRIES_VERSION', '0.12.0' );
define( 'ITA_ENTRIES_FILE', __FILE__ );
define( 'ITA_ENTRIES_DIR', plugin_dir_path( __FILE__ ) );

require_once ITA_ENTRIES_DIR . 'includes/class-pricing.php';
require_once ITA_ENTRIES_DIR . 'includes/class-confirmation.php';
require_once ITA_ENTRIES_DIR . 'includes/class-windows.php';
require_once ITA_ENTRIES_DIR . 'includes/class-category-list.php';
require_once ITA_ENTRIES_DIR . 'includes/class-countries.php';
require_once ITA_ENTRIES_DIR . 'includes/class-validator.php';
require_once ITA_ENTRIES_DIR . 'includes/class-messages.php';
require_once ITA_ENTRIES_DIR . 'includes/class-form.php';
require_once ITA_ENTRIES_DIR . 'includes/class-data.php';
require_once ITA_ENTRIES_DIR . 'includes/class-guard.php';
require_once ITA_ENTRIES_DIR . 'includes/class-registration.php';
require_once ITA_ENTRIES_DIR . 'includes/class-entries.php';
require_once ITA_ENTRIES_DIR . 'includes/class-orders.php';
require_once ITA_ENTRIES_DIR . 'includes/class-account.php';
require_once ITA_ENTRIES_DIR . 'includes/class-admin.php';
require_once ITA_ENTRIES_DIR . 'includes/class-mailer.php';
require_once ITA_ENTRIES_DIR . 'includes/class-samples.php';
require_once ITA_ENTRIES_DIR . 'includes/class-rules.php';
require_once ITA_ENTRIES_DIR . 'includes/class-plugin.php';

// Compatibile con l'archivio ordini di WooCommerce in tabelle dedicate (HPOS).
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'ITA_Entries\Plugin', 'activate' ) );

// Alla disattivazione si toglie il controllo giornaliero (gratuità scaduta); si ripianifica da solo alla riattivazione.
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'ita_entries_daily' );
	}
);

ITA_Entries\Plugin::init();
