<?php
/**
 * Plugin Name: SQ User Blocker
 * Plugin URI: https://developer.suspended.pl/sq-user-blocker
 * Description: Block selected WooCommerce customers from adding products to cart with individual messages and configurable time periods.
 * Version: 1.0.2
 * Author: Sławomir Zieliński
 * Author URI: https://developer.suspended.pl
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sq-user-blocker
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SQUB_VERSION', '1.0.2' );
define( 'SQUB_DB_VERSION', '1.0.0' );
define( 'SQUB_PLUGIN_FILE', __FILE__ );
define( 'SQUB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SQUB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SQUB_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

/**
 * Load core dependencies that are needed at activation time.
 */
require_once SQUB_PLUGIN_DIR . 'includes/class-squb-database.php';

/**
 * Activation hook – create database table.
 */
register_activation_hook( __FILE__, function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die(
            esc_html__( 'SQ User Blocker requires WooCommerce to be installed and activated.', 'sq-user-blocker' ),
            'Plugin Activation Error',
            [ 'back_link' => true ]
        );
    }
    SQUB_Database::create_table();
} );

/**
 * Bootstrap the plugin after all plugins are loaded (ensures WooCommerce is available).
 */
add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', 'squb_woocommerce_missing_notice' );
        add_filter( 'plugin_action_links_' . SQUB_PLUGIN_BASENAME, 'squb_plugin_action_links_disabled' );
        return;
    }

    // Run any pending database upgrades.
    SQUB_Database::maybe_upgrade();

    // Load remaining classes.
    require_once SQUB_PLUGIN_DIR . 'includes/class-squb-admin.php';
    require_once SQUB_PLUGIN_DIR . 'includes/class-squb-ajax.php';
    require_once SQUB_PLUGIN_DIR . 'includes/class-squb-blocker.php';

    if ( is_admin() ) {
        new SQUB_Admin();
        new SQUB_Ajax();
    }

    new SQUB_Blocker();
} );

/**
 * Admin notice displayed when WooCommerce is not active.
 */
function squb_woocommerce_missing_notice(): void {
    $install_url = wp_nonce_url(
        admin_url( 'update.php?action=install-plugin&plugin=woocommerce' ),
        'install-plugin_woocommerce'
    );

    echo '<div class="notice notice-error"><p>';
    echo '<strong>' . esc_html__( 'SQ User Blocker', 'sq-user-blocker' ) . '</strong>: ';
    echo esc_html__( 'This plugin requires WooCommerce to be installed and activated.', 'sq-user-blocker' );
    echo ' <a href="' . esc_url( $install_url ) . '">';
    esc_html_e( 'Install WooCommerce', 'sq-user-blocker' );
    echo '</a>';
    echo '</p></div>';
}

/**
 * Show a "Requires WooCommerce" message on the plugin row when WC is missing.
 *
 * @param  string[] $links Existing action links.
 * @return string[]
 */
function squb_plugin_action_links_disabled( array $links ): array {
    array_unshift(
        $links,
        '<span style="color:#dc3232;font-weight:600;">'
        . esc_html__( 'Requires WooCommerce', 'sq-user-blocker' )
        . '</span>'
    );
    return $links;
}
