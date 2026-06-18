<?php
/**
 * Plugin Name: GBP Store Locator
 * Plugin URI:  https://github.com/
 * Description: Complete store locator with Google Business Profile synchronization (Places API). Interactive map, search by address, radius, geolocation, filters, individual store pages, Google reviews, real-time open/closed status. Translated into multiple languages ​​(French, English, Spanish, German, Italian).
 * Version:     1.0.0
 * Author:      Alexandre ALAIMO
 * Text Domain: gbp-store-locator
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

// ── Constantes ────────────────────────────────────────────────────────────────

define( 'WSL_VERSION',    '1.0.0' );
define( 'WSL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WSL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// ── Internationalisation ──────────────────────────────────────────────────────
// Langue source du plugin : français. Traductions fournies : en, es, de, it.
// Depuis WordPress 4.6, les traductions des plugins hébergés sur WordPress.org
// sont chargées automatiquement : aucun appel à load_plugin_textdomain() requis.

// ── Chargement des classes ────────────────────────────────────────────────────

require_once WSL_PLUGIN_DIR . 'includes/class-post-type.php';
require_once WSL_PLUGIN_DIR . 'includes/class-gmb-api.php';
require_once WSL_PLUGIN_DIR . 'includes/class-gmb-sync.php';
require_once WSL_PLUGIN_DIR . 'includes/class-gmb-cron.php';
require_once WSL_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once WSL_PLUGIN_DIR . 'admin/class-admin.php';
require_once WSL_PLUGIN_DIR . 'admin/class-meta-boxes.php';
require_once WSL_PLUGIN_DIR . 'frontend/class-locator.php';
require_once WSL_PLUGIN_DIR . 'frontend/class-single.php';
require_once WSL_PLUGIN_DIR . 'frontend/class-manager-dashboard.php';

// ── Activation / Désactivation ────────────────────────────────────────────────

register_activation_hook( __FILE__, function () {
    WSL_Post_Type::register(); // enregistre le CPT avant flush
    flush_rewrite_rules();
    WSL_Cron::schedule();
    // Déclenche la redirection vers l'écran de bienvenue au prochain chargement
    // de l'admin (consommé par WSL_Admin::maybe_redirect_welcome()).
    set_transient( 'wsl_activation_redirect', true, 30 );
} );

register_deactivation_hook( __FILE__, function () {
    flush_rewrite_rules();
    WSL_Cron::unschedule();
} );

// ── Bootstrap ─────────────────────────────────────────────────────────────────

add_action( 'init', [ 'WSL_Post_Type', 'register' ] );
WSL_Cron::init();
WSL_REST_API::init();
WSL_Admin::init();
WSL_Meta_Boxes::init();
WSL_Locator::init();
WSL_Single::init();
WSL_Manager_Dashboard::init();
