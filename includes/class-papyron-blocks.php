<?php
defined('ABSPATH') || exit;

final class Papyron_Blocks {
    public static function register() {
        wp_register_script('papyron-blocks', PAPYRON_PDF_URL . 'assets/blocks.js', array('wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-data'), PAPYRON_PDF_VERSION, true);
        $global = Papyron_Global_Settings::get();
        wp_add_inline_script('papyron-blocks', 'window.papyronBlocks=' . wp_json_encode(array(
            'globalLayout' => $global['category_layout'],
            'strings' => array(
            'book' => __('Papyron PDF book', 'papyron-pdf'),
            'category' => __('Papyron PDF category', 'papyron-pdf'),
            'chooseBook' => __('Choose a book', 'papyron-pdf'),
            'chooseCategory' => __('Choose a category', 'papyron-pdf'),
            'searchBooks' => __('Search books', 'papyron-pdf'),
            'searchCategories' => __('Search categories', 'papyron-pdf'),
            'startingPage' => __('Starting page', 'papyron-pdf'),
            'perPage' => __('PDFs per page', 'papyron-pdf'),
            'presentation' => __('Presentation', 'papyron-pdf'),
            'material' => __('Shelf material', 'papyron-pdf'),
            'inherit' => __('Inherit category or global setting', 'papyron-pdf'),
            'grid' => __('Grid', 'papyron-pdf'),
            'shelf' => __('Shelf', 'papyron-pdf'),
            'wood' => __('Wood', 'papyron-pdf'),
            'glass' => __('Glass', 'papyron-pdf'),
            'metal' => __('Metal', 'papyron-pdf'),
            'loading' => __('Loading your library…', 'papyron-pdf'),
            'empty' => __('Select an item to preview it.', 'papyron-pdf'),
            'default' => __('Use book default', 'papyron-pdf'),
            'libraryDefault' => __('Use library default', 'papyron-pdf'),
            ),
        )) . ';', 'before');
        register_block_type('papyron/pdf', array(
            'api_version' => 3, 'editor_script' => 'papyron-blocks',
            'attributes' => array('id' => array('type' => 'integer', 'default' => 0), 'startPage' => array('type' => 'integer', 'default' => 0)),
            'render_callback' => array(__CLASS__, 'render_book'),
        ));
        register_block_type('papyron/category', array(
            'api_version' => 3, 'editor_script' => 'papyron-blocks',
            'attributes' => array(
                'id' => array('type' => 'integer', 'default' => 0),
                'perPage' => array('type' => 'integer', 'default' => 0),
                'layout' => array('type' => 'string', 'default' => ''),
                'material' => array('type' => 'string', 'default' => ''),
            ),
            'render_callback' => array(__CLASS__, 'render_category'),
        ));
    }

    public static function render_book($attributes) {
        $id = absint($attributes['id'] ?? 0);
        if (!$id) return '';
        $start = absint($attributes['startPage'] ?? 0);
        return Papyron_PDF::shortcode(array('id' => $id, 'startpage' => $start));
    }

    public static function render_category($attributes) {
        $id = absint($attributes['id'] ?? 0);
        if (!$id) return '';
        return Papyron_Categories::shortcode(array(
            'id' => $id,
            'per_page' => min(100, absint($attributes['perPage'] ?? 0)),
            'layout' => Papyron_Categories::sanitize_layout_meta($attributes['layout'] ?? ''),
            'material' => Papyron_Categories::sanitize_material_meta($attributes['material'] ?? ''),
        ));
    }
}
