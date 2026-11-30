<?php
/**
 * Plugin Name:       Block Inserter Filter
 * Plugin URI:        https://github.com/jgorres/block-inserter-filter-plugin
 * Description:       Hides individual Gutenberg blocks and embed variations from the block inserter, site-wide. Configurable per block by administrators, with optional GenerateBlocks integration.
 * Version:           2.2.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Jörn Gorres
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       block-inserter-filter
 * Domain Path:       /languages
 *
 * @package Block_Inserter_Filter
 * @author  Jörn Gorres
 * @version 2.2.0
 */

/*
 * Direkten Datei-Aufruf verhindern. Wird die Datei ausserhalb von
 * WordPress aufgerufen, ist die Konstante ABSPATH nicht definiert
 * und das Skript bricht ab. Pflicht-Schutz fuer alle Plugin-Dateien.
 */
defined( 'ABSPATH' ) || exit;

/*
 * Plugin-Konstanten – erlauben in den Klassen einen einheitlichen
 * Zugriff auf Version, Pfad und URL, ohne staendig __FILE__ und
 * plugin_dir_*() neu auswerten zu muessen.
 */
define( 'JGOR_BIF_VERSION', '2.2.0' );
define( 'JGOR_BIF_PLUGIN_FILE', __FILE__ );
define( 'JGOR_BIF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JGOR_BIF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/*
 * Klassen einbinden.
 *
 * Reihenfolge: zuerst die Hauptklasse (haelt Konstanten und
 * Hilfsfunktionen), danach Filter und Admin-UI, die auf der
 * Hauptklasse aufbauen.
 */
require_once JGOR_BIF_PLUGIN_DIR . 'includes/class-jgor-bif-plugin.php';
require_once JGOR_BIF_PLUGIN_DIR . 'includes/class-jgor-bif-block-filter.php';
require_once JGOR_BIF_PLUGIN_DIR . 'includes/class-jgor-bif-admin-page.php';
require_once JGOR_BIF_PLUGIN_DIR . 'includes/class-jgor-bif-review-notice.php';

/*
 * Review notice (shared module): asks administrators for a review on
 * WordPress.org once the plugin has been active for 14 days. Shown on the
 * dashboard, the plugin list and the plugin's own settings screen only.
 * The class registers its hooks for admin requests itself, so the call
 * stays outside jgor_bif_init().
 */
if ( class_exists( 'JGOR_BIF_Review_Notice' ) ) {
	JGOR_BIF_Review_Notice::init(
		array(
			'name'    => 'Block Inserter Filter',
			'screens' => array( 'settings_page_' . JGOR_BIF_Admin_Page::MENU_SLUG ),
		)
	);
}

/**
 * Plugin starten, sobald alle aktiven Plugins geladen sind. Das
 * stellt sicher, dass GenerateBlocks/GenerateBlocks Pro bereits
 * registriert sind, wenn wir auf den Block-Type-Registry zugreifen.
 *
 * Eigene Funktion ohne Rueckgabewert, weil ein Action-Callback nichts
 * zurueckgeben soll (JGOR_BIF_Plugin::instance() liefert die Instanz).
 *
 * @return void
 */
function jgor_bif_init(): void {
	JGOR_BIF_Plugin::instance();
}
add_action( 'plugins_loaded', 'jgor_bif_init' );

/**
 * Runs on plugin activation.
 *
 * Stores the installation timestamp the review notice counts its
 * waiting period from. An existing timestamp is kept, so deactivating
 * and reactivating the plugin does not restart the period. Sites that
 * update from an earlier version never run this hook; for them the
 * class sets the timestamp when an administrator first opens the
 * dashboard, the plugin list or the settings screen after the update.
 *
 * @return void
 */
function jgor_bif_activate(): void {
	if ( class_exists( 'JGOR_BIF_Review_Notice' ) ) {
		JGOR_BIF_Review_Notice::activate();
	}
}
register_activation_hook( __FILE__, 'jgor_bif_activate' );
