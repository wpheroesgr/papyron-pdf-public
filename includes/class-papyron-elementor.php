<?php
defined('ABSPATH') || exit;

final class Papyron_Elementor {
    const LIMIT = 100;

    public static function register() {
        if (!did_action('elementor/loaded')) return;
        add_action('elementor/widgets/register', array(__CLASS__, 'register_widgets'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'register_preview_script'));
        add_action('elementor/editor/before_enqueue_scripts', array(__CLASS__, 'register_preview_script'));
    }

    public static function register_preview_script() {
        Papyron_PDF::register_assets();
        wp_register_style('papyron-pdf-category', PAPYRON_PDF_URL . 'assets/category.css', array(), PAPYRON_PDF_VERSION);
        wp_register_style('papyron-pdf-library', PAPYRON_PDF_URL . 'assets/library.css', array('papyron-pdf-category'), PAPYRON_PDF_VERSION);
        wp_register_script('papyron-elementor-preview', PAPYRON_PDF_URL . 'assets/elementor.js', array('elementor-frontend'), PAPYRON_PDF_VERSION, true);
        wp_localize_script('papyron-elementor-preview', 'papyronElementor', array('viewerModule' => PAPYRON_PDF_URL . 'assets/viewer.js?ver=' . rawurlencode(PAPYRON_PDF_VERSION)));
    }

    public static function register_widgets($manager) {
        require_once PAPYRON_PDF_PATH . 'includes/elementor/class-papyron-elementor-book-widget.php';
        require_once PAPYRON_PDF_PATH . 'includes/elementor/class-papyron-elementor-library-widget.php';
        $manager->register(new Papyron_Elementor_Book_Widget());
        $manager->register(new Papyron_Elementor_Library_Widget());
    }

    public static function book_options() {
        $posts = get_posts(array('post_type' => 'papyron_pdf', 'post_status' => 'publish', 'posts_per_page' => self::LIMIT, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids'));
        $options = array('' => __('Choose a book', 'papyron-pdf'));
        foreach ($posts as $id) $options[(string) $id] = get_the_title($id) ?: sprintf(
            /* translators: %d: PDF book post ID. */
            __('Book #%d', 'papyron-pdf'),
            $id
        );
        return $options;
    }

    public static function category_options() {
        $terms = get_terms(array('taxonomy' => Papyron_Categories::TAXONOMY, 'hide_empty' => false, 'number' => self::LIMIT, 'orderby' => 'name', 'order' => 'ASC'));
        $options = array('' => __('Choose a category', 'papyron-pdf'));
        if (!is_wp_error($terms)) foreach ($terms as $term) $options[(string) $term->term_id] = $term->name;
        return $options;
    }

    public static function render_book($settings) {
        return Papyron_PDF::shortcode(array('id' => absint($settings['book_id'] ?? 0), 'startpage' => absint($settings['start_page'] ?? 0)));
    }

    public static function render_library($settings) {
        return Papyron_Categories::shortcode(array(
            'id' => absint($settings['category_id'] ?? 0),
            'per_page' => min(100, absint($settings['per_page'] ?? 0)),
            'layout' => Papyron_Categories::sanitize_layout_meta($settings['layout'] ?? ''),
            'material' => Papyron_Categories::sanitize_material_meta($settings['material'] ?? ''),
        ));
    }
}
