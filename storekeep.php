<?php
/**
 * Plugin Name: Storekeep - Task Board for WooCommerce
 * Description: A kanban board for your WooCommerce store. Tasks are created automatically for new orders, low and out-of-stock products, refunds and reviews, and assigned to your shop staff.
 * Version: 1.0.0
 * Author: Taskbuilder Team
 * Author URI: https://taskbuilder.net
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 10.3
 * Text Domain: storekeep
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STOREKEEP_VERSION', '1.0.0' );
define( 'STOREKEEP_FILE', __FILE__ );
define( 'STOREKEEP_DIR', plugin_dir_path( __FILE__ ) );
define( 'STOREKEEP_URL', plugin_dir_url( __FILE__ ) );

require_once STOREKEEP_DIR . 'includes/class-storekeep-install.php';

register_activation_hook( __FILE__, array( 'Storekeep_Install', 'activate' ) );

// Works with WooCommerce's order tables (HPOS).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', 'storekeep_init' );

function storekeep_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'storekeep_requires_woocommerce_notice' );
		return;
	}

	Storekeep_Install::maybe_upgrade();

	require_once STOREKEEP_DIR . 'includes/class-storekeep-settings.php';
	require_once STOREKEEP_DIR . 'includes/class-storekeep-tasks.php';
	require_once STOREKEEP_DIR . 'includes/class-storekeep-automations.php';
	require_once STOREKEEP_DIR . 'includes/class-storekeep-notifications.php';

	Storekeep_Automations::init();
	Storekeep_Notifications::init();

	if ( is_admin() ) {
		require_once STOREKEEP_DIR . 'includes/class-storekeep-ajax.php';
		require_once STOREKEEP_DIR . 'includes/class-storekeep-admin.php';
		Storekeep_Ajax::init();
		Storekeep_Admin::init();
	}
}

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'storekeep', false, dirname( plugin_basename( STOREKEEP_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
	}
);

function storekeep_requires_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Storekeep for WooCommerce needs WooCommerce to be installed and active.', 'storekeep' ) . '</p></div>';
}

/** Who may use Storekeep: shop managers and administrators. */
function storekeep_user_can() {
	return current_user_can( apply_filters( 'storekeep_capability', 'manage_woocommerce' ) );
}
