<?php
/**
 * Plugin Name: Papyron PDF
 * Plugin URI: https://wpheroes.gr/plugins/papyron-pdf/
 * Description: Display PDFs as page-turning books and organize them in searchable libraries.
 * Version: 1.0.0
 * Author: WP Heroes
 * Author URI: https://wpheroes.gr/
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: papyron-pdf
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

define('PAPYRON_PDF_VERSION', '1.0.0');
// Internal build/schema identifiers let test installs upgrade safely while the public release remains 1.0.0.
define('PAPYRON_PDF_BUILD', '10015');
define('PAPYRON_PDF_FILE', __FILE__);
define('PAPYRON_PDF_URL', plugin_dir_url(__FILE__));
define('PAPYRON_PDF_PATH', plugin_dir_path(__FILE__));

require_once __DIR__ . '/includes/stoa/class-workspace.php';
\WPHeroes\Stoa\Admin\Workspace::register( 'papyron', PAPYRON_PDF_URL );

if (!class_exists('\\WPHeroes\\Stoa\\Admin\\Registry')) {
    require_once PAPYRON_PDF_PATH . 'includes/stoa/class-registry.php';
}

require_once PAPYRON_PDF_PATH . 'includes/class-papyron-pdf.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-theme-compat.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-lifecycle.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-admin-experience.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-migration.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-settings.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-covers.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-global-settings.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-categories.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-inserter.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-blocks.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-settings-transfer.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-external-migration.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-plugin-details.php';
require_once PAPYRON_PDF_PATH . 'includes/class-papyron-elementor.php';

add_action('save_post', array('Papyron_Covers', 'clear_linked_article_cover_cache'), 10, 0);
add_action('added_post_meta', array('Papyron_Covers', 'clear_linked_article_cover_cache'), 10, 0);
add_action('updated_post_meta', array('Papyron_Covers', 'clear_linked_article_cover_cache'), 10, 0);
add_action('deleted_post_meta', array('Papyron_Covers', 'clear_linked_article_cover_cache'), 10, 0);
add_action('added_option', array('Papyron_Migration', 'clear_source_ids_cache'));
add_action('updated_option', array('Papyron_Migration', 'clear_source_ids_cache'));
add_action('deleted_option', array('Papyron_Migration', 'clear_source_ids_cache'));
add_action('added_post_meta', array('Papyron_Migration', 'bump_cover_cache_generation'), 10, 3);
add_action('updated_post_meta', array('Papyron_Migration', 'bump_cover_cache_generation'), 10, 3);
add_action('deleted_post_meta', array('Papyron_Migration', 'bump_cover_cache_generation'), 10, 3);

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'papyron-pdf', false, dirname( plugin_basename( PAPYRON_PDF_FILE ) ) . '/languages' );
	},
	0
);
add_action('init', array('Papyron_PDF', 'register'));
add_action('plugins_loaded', array('Papyron_Lifecycle', 'maybe_upgrade'), 5);
register_activation_hook(__FILE__, array('Papyron_Lifecycle', 'activate'));
add_action('admin_notices', array('Papyron_Admin_Experience', 'first_run_guide'));
add_action('admin_post_papyron_dismiss_guide', array('Papyron_Admin_Experience', 'dismiss_guide'));
add_action( 'admin_enqueue_scripts', array( 'Papyron_PDF', 'enqueue_stoa_navigation' ) );
add_action('all_admin_notices', array('Papyron_PDF', 'render_stoa_local_navigation'));
add_filter('parent_file', array('Papyron_PDF', 'highlight_stoa_parent'), 999);
add_filter('submenu_file', array('Papyron_PDF', 'highlight_stoa_submenu'));
add_action('template_redirect', array('Papyron_PDF', 'redirect_legacy_page_link'), 0);
add_action('init', array('Papyron_Categories', 'register'));
add_action('init', array('Papyron_Blocks', 'register'));
add_action('plugins_loaded', array('Papyron_Elementor', 'register'), 20);
add_action('init', array('Papyron_Categories', 'maybe_flush_rewrite'), 20);
add_action('add_meta_boxes_papyron_pdf', array('Papyron_Settings', 'add_meta_box'));
add_action('save_post_papyron_pdf', array('Papyron_Settings', 'save'));
add_action('admin_enqueue_scripts', array('Papyron_Settings', 'enqueue_assets'));
add_action('wp_ajax_papyron_upload_pdf', array('Papyron_Settings', 'ajax_upload_pdf'));
add_action('admin_menu', array('Papyron_Migration', 'register_menu'), 100);
add_action('admin_menu', array('Papyron_Global_Settings', 'register_menu'));
add_action('admin_init', array('Papyron_Global_Settings', 'register'));
add_action('admin_init', array('Papyron_PDF', 'redirect_legacy_admin_route'));
add_action('admin_post_papyron_export_settings', array('Papyron_Settings_Transfer', 'export'));
add_action('admin_post_papyron_preview_settings', array('Papyron_Settings_Transfer', 'preview'));
add_action('admin_post_papyron_apply_settings', array('Papyron_Settings_Transfer', 'apply'));
add_action('admin_post_papyron_external_import', array('Papyron_External_Migration', 'import'));
add_action('admin_post_papyron_external_rewrite', array('Papyron_External_Migration', 'rewrite'));
add_action('admin_post_papyron_external_rollback', array('Papyron_External_Migration', 'rollback'));
add_action('wp_ajax_papyron_import_batch', array('Papyron_Migration', 'ajax_import_batch'));
add_action('wp_ajax_papyron_rewrite_shortcodes', array('Papyron_Migration', 'ajax_rewrite_shortcodes'));
add_action('wp_ajax_papyron_rollback_shortcodes', array('Papyron_Migration', 'ajax_rollback_shortcodes'));
add_action('admin_enqueue_scripts', array('Papyron_Plugin_Details', 'enqueue'));
add_filter('plugin_row_meta', array('Papyron_Plugin_Details', 'row_meta'), 10, 2);
add_filter('plugins_api', array('Papyron_Plugin_Details', 'api'), 10, 3);
add_filter('plugin_action_links_' . plugin_basename(PAPYRON_PDF_FILE), static function($actions) {
    if (!current_user_can('manage_options')) return $actions;
    $link = '<a href="' . esc_url(admin_url('admin.php?page=papyron-settings')) . '">' . esc_html__('Settings', 'papyron-pdf') . '</a>';
    return array_merge(array('settings' => $link), $actions);
});
add_action('wp_ajax_papyron_generate_thumbnails', array('Papyron_Migration', 'ajax_generate_thumbnails'));
add_action('admin_enqueue_scripts', array('Papyron_Inserter', 'enqueue_assets'));
add_action('media_buttons', array('Papyron_Inserter', 'media_button'));
add_action('admin_footer', array('Papyron_Inserter', 'dialog'));
add_action('wp_ajax_papyron_search_documents', array('Papyron_Inserter', 'search_documents'));
add_action('wp_ajax_papyron_create_document', array('Papyron_Inserter', 'ajax_create_document'));
add_filter('script_loader_tag', function($tag, $handle) {
    if ($handle !== 'papyron-pdf') return $tag;
    if (strpos($tag, 'type="text/javascript"') !== false) return str_replace('type="text/javascript"', 'type="module"', $tag);
    return str_replace('<script ', '<script type="module" ', $tag);
}, 10, 2);

if ( method_exists( \WPHeroes\Stoa\Admin\Registry::class, 'supports' ) && \WPHeroes\Stoa\Admin\Registry::supports( 1 ) ) {
	\WPHeroes\Stoa\Admin\Registry::boot( PAPYRON_PDF_URL . 'assets/css/stoa-admin.css' );

	// WordPress loads Papyron's bundled translations, including when another plugin owns the registry.
	if ( defined( '\WPHeroes\Stoa\Admin\Registry::TEXT_DOMAIN' ) && 'papyron-pdf' === \WPHeroes\Stoa\Admin\Registry::TEXT_DOMAIN ) {
		remove_action( 'init', array( \WPHeroes\Stoa\Admin\Registry::class, 'load_translations' ), 0 );
	}

	\WPHeroes\Stoa\Admin\Registry::register(
		array(
			'api_version'     => 1,
			'id'              => 'papyron',
			'label'           => 'Papyron PDF',
			'menu_title'      => 'Papyron',
			'description'     => 'PDF books, reader defaults, and library presentation.',
			'capability'      => 'manage_options',
			'page_slug'       => 'papyron-settings',
			'settings_url'    => admin_url( 'admin.php?page=papyron-settings' ),
			'render_callback' => array( 'Papyron_Global_Settings', 'render' ),
			'order'           => 10,
			'legacy_parent'   => 'edit.php?post_type=papyron_pdf',
			'legacy_slug'     => 'papyron-settings',
		)
	);
}
