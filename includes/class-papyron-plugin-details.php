<?php
defined('ABSPATH') || exit;

/** Temporary local plugin-information data while Papyron PDF is privately distributed. */
final class Papyron_Plugin_Details {
    private const SLUG = 'papyron-pdf';

    public static function row_meta($links, $plugin_file) {
        if ($plugin_file !== plugin_basename(PAPYRON_PDF_FILE) || !current_user_can('install_plugins')) return $links;
        $url = add_query_arg(array(
            'tab' => 'plugin-information',
            'plugin' => self::SLUG,
            'TB_iframe' => 'true',
            'width' => '600',
            'height' => '550',
        ), self_admin_url('plugin-install.php'));
        $links['papyron-details'] = '<a href="' . esc_url($url) . '" class="thickbox open-plugin-details-modal" aria-label="' . esc_attr__('View Papyron PDF details', 'papyron-pdf') . '">' . esc_html__('View details', 'papyron-pdf') . '</a>';
        return $links;
    }

    public static function enqueue($hook) {
        if (!current_user_can('install_plugins')) return;
        if ($hook === 'plugins.php') add_thickbox();
        if ($hook !== 'plugin-install.php') return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only plugin details routing parameter.
        $tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only plugin details routing parameter.
        $slug = isset($_GET['plugin']) && is_string($_GET['plugin']) ? sanitize_key(wp_unslash($_GET['plugin'])) : '';
        if ($tab !== 'plugin-information' || $slug !== self::SLUG) return;
        wp_enqueue_style('papyron-plugin-details', PAPYRON_PDF_URL . 'assets/plugin-details/details.css', array(), PAPYRON_PDF_VERSION);
    }

    public static function api($result, $action, $args) {
        if (!is_admin() || !current_user_can('install_plugins') || $action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== self::SLUG) return $result;
        $banner = PAPYRON_PDF_URL . 'assets/plugin-details/banner-approved.svg';
        $icon = PAPYRON_PDF_URL . 'assets/plugin-details/approved-character.png';
        $description = '<div class="papyron-local-details">';
        $description .= '<p>' . esc_html__('Papyron PDF brings PDF publications into WordPress with a page-turning viewer and organized document libraries.', 'papyron-pdf') . '</p>';
        $description .= '<p>' . esc_html__('The name nods to papyrus: a writing support made in ancient Egypt and later used for Greek texts. Papyron carries that tradition of readable, portable documents into WordPress.', 'papyron-pdf') . '</p>';
        $description .= '<h3>' . esc_html__('Present PDFs as books', 'papyron-pdf') . '</h3><ul>';
        $description .= '<li>' . esc_html__('Publish individual books or searchable, sortable PDF collections.', 'papyron-pdf') . '</li>';
        $description .= '<li>' . esc_html__('Let readers turn pages, zoom, search PDF text, and copy links to individual pages.', 'papyron-pdf') . '</li>';
        $description .= '<li>' . esc_html__('Add books and collections with native blocks, shortcodes, the Classic Editor picker, or Elementor widgets when Elementor is active.', 'papyron-pdf') . '</li>';
        $description .= '<li>' . esc_html__('Set global presentation defaults and enable selected per-book overrides.', 'papyron-pdf') . '</li></ul>';
        $description .= '<h3>' . esc_html__('Optional migration tools', 'papyron-pdf') . '</h3>';
        $description .= '<p>' . esc_html__('Review and import compatible PDF references from supported plugins, then replace mapped shortcodes. Back up the database and test the workflow on staging first.', 'papyron-pdf') . '</p>';
        $description .= '</div>';

        $installation = '<ol><li>' . esc_html__('Upload and activate the Papyron PDF ZIP.', 'papyron-pdf') . '</li>';
        $installation .= '<li>' . esc_html__('Create a book under Papyron PDFs and choose an existing Media Library PDF or upload a new one.', 'papyron-pdf') . '</li>';
        $installation .= '<li>' . esc_html__('Add the book or a PDF category to content with a block, picker, or shortcode.', 'papyron-pdf') . '</li>';
        $installation .= '<li>' . esc_html__('Choose viewer and library defaults under Papyron PDFs → Settings.', 'papyron-pdf') . '</li></ol>';

        return (object) array(
            'name' => 'Papyron PDF',
            'slug' => self::SLUG,
            'version' => PAPYRON_PDF_VERSION,
            'author' => '<a href="' . esc_url('https://wpheroes.gr/') . '">WP Heroes</a>',
            'requires' => '7.1',
            // The private local details view reflects the exact WordPress release used for runtime QA.
            'tested' => '7.1.4',
            'requires_php' => '8.0',
            'short_description' => __('Display PDFs as page-turning books, add document search and page links, and organize your publications in a WordPress PDF library.', 'papyron-pdf'),
            'sections' => array(
                'description' => $description,
                'installation' => $installation,
                'changelog' => '<h4>Unreleased development synchronization</h4><p>Approved character identity, STOA settings, local details, lifecycle and theme compatibility work reconciled with the repository. No public release is implied.</p><h4>1.0.0</h4><p>' . esc_html__('Added Elementor book and library widgets, Grid and Shelf presentations, and refined page-turn interaction.', 'papyron-pdf') . '</p>',
            ),
            'banners' => array('low' => $banner),
            'icons' => array('1x' => $icon),
            'homepage' => 'https://wpheroes.gr/plugins/papyron-pdf/',
            'download_link' => false,
            'external' => true,
        );
    }
}
