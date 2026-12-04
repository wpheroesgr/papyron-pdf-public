<?php
defined('ABSPATH') || exit;

final class Papyron_Categories {
    const TAXONOMY = 'papyron_pdf_category';
    const LAYOUT_META = '_papyron_library_layout';
    const MATERIAL_META = '_papyron_shelf_material';

    public static function register() {
        register_taxonomy(self::TAXONOMY, 'papyron_pdf', array(
            'labels' => array(
                'name' => __('PDF Categories', 'papyron-pdf'),
                'singular_name' => __('PDF Category', 'papyron-pdf'),
                'search_items' => __('Search PDF Categories', 'papyron-pdf'),
                'all_items' => __('All PDF Categories', 'papyron-pdf'),
                'parent_item' => __('Parent PDF Category', 'papyron-pdf'),
                'parent_item_colon' => __('Parent PDF Category:', 'papyron-pdf'),
                'edit_item' => __('Edit PDF Category', 'papyron-pdf'),
                'update_item' => __('Update PDF Category', 'papyron-pdf'),
                'add_new_item' => __('Add New PDF Category', 'papyron-pdf'),
                'new_item_name' => __('New PDF Category Name', 'papyron-pdf'),
                'menu_name' => __('PDF Categories', 'papyron-pdf'),
            ),
            'public' => true,
            'hierarchical' => true,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'rewrite' => array('slug' => 'papyron-pdf-category'),
        ));
        register_term_meta(self::TAXONOMY, self::LAYOUT_META, array('type' => 'string', 'single' => true, 'sanitize_callback' => array(__CLASS__, 'sanitize_layout_meta')));
        register_term_meta(self::TAXONOMY, self::MATERIAL_META, array('type' => 'string', 'single' => true, 'sanitize_callback' => array(__CLASS__, 'sanitize_material_meta')));
        register_rest_field(self::TAXONOMY, 'papyron_presentation', array('get_callback' => array(__CLASS__, 'rest_presentation')));
        add_shortcode('papyron_pdf_category', array(__CLASS__, 'shortcode'));
        add_filter('template_include', array(__CLASS__, 'archive_template'), 99);
        add_filter('manage_edit-' . self::TAXONOMY . '_columns', array(__CLASS__, 'columns'));
        add_filter('manage_' . self::TAXONOMY . '_custom_column', array(__CLASS__, 'column'), 10, 3);
        add_action(self::TAXONOMY . '_add_form_fields', array(__CLASS__, 'add_presentation_fields'));
        add_action(self::TAXONOMY . '_edit_form_fields', array(__CLASS__, 'edit_presentation_fields'));
        add_action('created_' . self::TAXONOMY, array(__CLASS__, 'save_presentation_fields'));
        add_action('edited_' . self::TAXONOMY, array(__CLASS__, 'save_presentation_fields'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_term_assets'));
    }

    public static function sanitize_layout_meta($value) {
        return in_array($value, array('grid', 'shelf'), true) ? $value : '';
    }

    public static function sanitize_material_meta($value) {
        return in_array($value, array('wood', 'glass', 'metal'), true) ? $value : '';
    }

    public static function rest_presentation($term) {
        return self::presentation(absint($term['id'] ?? 0));
    }

    public static function maybe_flush_rewrite() {
        if (get_option('papyron_pdf_category_rewrite_ready') === '1') return;
        flush_rewrite_rules(false);
        update_option('papyron_pdf_category_rewrite_ready', '1', false);
    }

    public static function columns($columns) {
        $columns['papyron_shortcode'] = __('Shortcode', 'papyron-pdf');
        return $columns;
    }

    public static function column($content, $column, $term_id) {
        if ($column !== 'papyron_shortcode') return $content;
        return '<code>[papyron_pdf_category id="' . absint($term_id) . '"]</code>';
    }

    public static function enqueue_term_assets() {
        $screen = get_current_screen();
        if (!$screen || $screen->taxonomy !== self::TAXONOMY) return;
        wp_enqueue_style('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.css', array(), PAPYRON_PDF_VERSION);
        wp_enqueue_script('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.js', array(), PAPYRON_PDF_VERSION, true);
    }

    private static function presentation_controls($layout, $material, $prefix) {
        $global = Papyron_Global_Settings::get();
        $layout_id = $prefix . '-papyron-layout';
        $material_id = $prefix . '-papyron-material';
        $layout_control = '<select id="' . esc_attr($layout_id) . '" name="papyron_category_layout" data-papyron-layout-select data-papyron-inherit-layout="' . esc_attr($global['category_layout']) . '">';
        $layout_control .= '<option value=""' . selected($layout, '', false) . '>' . esc_html(sprintf(
            /* translators: %s: global Grid or Shelf presentation. */
            __('Inherit global (%s)', 'papyron-pdf'), $global['category_layout'] === 'shelf' ? __('Shelf', 'papyron-pdf') : __('Grid', 'papyron-pdf')
        )) . '</option>';
        $layout_control .= '<option value="grid"' . selected($layout, 'grid', false) . '>' . esc_html__('Grid', 'papyron-pdf') . '</option>';
        $layout_control .= '<option value="shelf"' . selected($layout, 'shelf', false) . '>' . esc_html__('Shelf', 'papyron-pdf') . '</option></select>';
        $material_control = '<span data-papyron-material-control><select id="' . esc_attr($material_id) . '" name="papyron_category_shelf_material">';
        $material_labels = array('wood' => __('Wood', 'papyron-pdf'), 'glass' => __('Glass', 'papyron-pdf'), 'metal' => __('Metal', 'papyron-pdf'));
        $material_control .= '<option value=""' . selected($material, '', false) . '>' . esc_html(sprintf(
            /* translators: %s: global shelf material. */
            __('Inherit global (%s)', 'papyron-pdf'), $material_labels[$global['category_shelf_material']]
        )) . '</option>';
        foreach ($material_labels as $value => $label) $material_control .= '<option value="' . esc_attr($value) . '"' . selected($material, $value, false) . '>' . esc_html($label) . '</option>';
        $material_control .= '</select></span>';
        return array($layout_id, $layout_control, $material_id, $material_control);
    }

    private static function presentation_control_html($control) {
        return wp_kses($control, array(
            'select' => array('id' => true, 'name' => true, 'data-papyron-layout-select' => true, 'data-papyron-inherit-layout' => true),
            'option' => array('value' => true, 'selected' => true),
            'span' => array('data-papyron-material-control' => true, 'hidden' => true),
        ));
    }

    public static function add_presentation_fields() {
        list($layout_id, $layout, $material_id, $material) = self::presentation_controls('', '', 'add');
        wp_nonce_field('papyron_category_presentation', 'papyron_category_presentation_nonce');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The control helper applies a strict wp_kses allowlist.
        echo '<div class="form-field"><label for="' . esc_attr($layout_id) . '">' . esc_html__('Library presentation', 'papyron-pdf') . '</label>' . self::presentation_control_html($layout) . '<p>' . esc_html__('Use the global Grid or Shelf default, or override it for this category.', 'papyron-pdf') . '</p></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The control helper applies a strict wp_kses allowlist.
        echo '<div class="form-field" data-papyron-material-row><label for="' . esc_attr($material_id) . '">' . esc_html__('Shelf material', 'papyron-pdf') . '</label>' . self::presentation_control_html($material) . '<p>' . esc_html__('Shown only when this category resolves to the Shelf presentation.', 'papyron-pdf') . '</p></div>';
    }

    public static function edit_presentation_fields($term) {
        $layout_value = self::sanitize_layout_meta(get_term_meta($term->term_id, self::LAYOUT_META, true));
        $material_value = self::sanitize_material_meta(get_term_meta($term->term_id, self::MATERIAL_META, true));
        list($layout_id, $layout, $material_id, $material) = self::presentation_controls($layout_value, $material_value, 'edit');
        wp_nonce_field('papyron_category_presentation', 'papyron_category_presentation_nonce');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The control helper applies a strict wp_kses allowlist.
        echo '<tr class="form-field"><th scope="row"><label for="' . esc_attr($layout_id) . '">' . esc_html__('Library presentation', 'papyron-pdf') . '</label></th><td>' . self::presentation_control_html($layout) . '<p class="description">' . esc_html__('Use the global Grid or Shelf default, or override it for this category.', 'papyron-pdf') . '</p></td></tr>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The control helper applies a strict wp_kses allowlist.
        echo '<tr class="form-field" data-papyron-material-row><th scope="row"><label for="' . esc_attr($material_id) . '">' . esc_html__('Shelf material', 'papyron-pdf') . '</label></th><td>' . self::presentation_control_html($material) . '<p class="description">' . esc_html__('Shown only when this category resolves to the Shelf presentation.', 'papyron-pdf') . '</p></td></tr>';
    }

    public static function save_presentation_fields($term_id) {
		if ( ! current_user_can( 'edit_term', $term_id ) ||
			! isset( $_POST['papyron_category_presentation_nonce'] ) ||
			! is_string( $_POST['papyron_category_presentation_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['papyron_category_presentation_nonce'] ) ), 'papyron_category_presentation' ) ) {
			return;
		}
        $layout = isset($_POST['papyron_category_layout']) ? self::sanitize_layout_meta(sanitize_key(wp_unslash($_POST['papyron_category_layout']))) : '';
        $material = isset($_POST['papyron_category_shelf_material']) ? self::sanitize_material_meta(sanitize_key(wp_unslash($_POST['papyron_category_shelf_material']))) : '';
        if ($layout) update_term_meta($term_id, self::LAYOUT_META, $layout); else delete_term_meta($term_id, self::LAYOUT_META);
        if ($material) update_term_meta($term_id, self::MATERIAL_META, $material); else delete_term_meta($term_id, self::MATERIAL_META);
    }

    public static function archive_template($template) {
        if (!is_tax(self::TAXONOMY)) return $template;
        if (str_starts_with(basename($template), 'taxonomy-' . self::TAXONOMY)) return $template;
        self::enqueue_library_assets();
        return PAPYRON_PDF_PATH . 'templates/taxonomy-papyron-pdf-category.php';
    }

    public static function enqueue_library_assets() {
        wp_enqueue_style('papyron-pdf-category', PAPYRON_PDF_URL . 'assets/category.css', array(), PAPYRON_PDF_VERSION);
        wp_enqueue_style('papyron-pdf-library', PAPYRON_PDF_URL . 'assets/library.css', array('papyron-pdf-category'), PAPYRON_PDF_VERSION);
        if (!empty(Papyron_Global_Settings::get()['library_open_animation'])) {
            wp_enqueue_script('papyron-pdf-library', PAPYRON_PDF_URL . 'assets/library-transition.js', array(), PAPYRON_PDF_VERSION, true);
        }
    }

    public static function library_style($settings = null) {
        $settings = is_array($settings) ? $settings : Papyron_Global_Settings::get();
        $defaults = Papyron_Global_Settings::defaults();
        $header = sanitize_hex_color($settings['category_header_color'] ?? '') ?: $defaults['category_header_color'];
        $accent = sanitize_hex_color($settings['category_accent_color'] ?? '') ?: $defaults['category_accent_color'];
        return sprintf(
            '--library-header:%s;--library-accent:%s;--library-on-header:%s;--library-on-accent:%s;--library-columns-desktop:%d;--library-columns-tablet:%d;--library-columns-mobile:%d',
            $header,
            $accent,
            Papyron_Global_Settings::contrast_color($header),
            Papyron_Global_Settings::contrast_color($accent),
            min(5, max(2, absint($settings['category_columns_desktop'] ?? $defaults['category_columns_desktop']))),
            min(5, max(2, absint($settings['category_columns_tablet'] ?? $defaults['category_columns_tablet']))),
            min(5, max(2, absint($settings['category_columns_mobile'] ?? $defaults['category_columns_mobile'])))
        );
    }

    public static function presentation($term_id, $overrides = array()) {
        $settings = Papyron_Global_Settings::get();
        $global_layout = in_array($settings['category_layout'] ?? '', array('grid', 'shelf'), true) ? $settings['category_layout'] : 'grid';
        $global_material = in_array($settings['category_shelf_material'] ?? '', array('wood', 'glass', 'metal'), true) ? $settings['category_shelf_material'] : 'wood';
        $term_layout = self::sanitize_layout_meta(get_term_meta($term_id, self::LAYOUT_META, true));
        $term_material = self::sanitize_material_meta(get_term_meta($term_id, self::MATERIAL_META, true));
        $override_layout = self::sanitize_layout_meta($overrides['layout'] ?? '');
        $override_material = self::sanitize_material_meta($overrides['material'] ?? '');
        return array('layout' => $override_layout ?: ($term_layout ?: $global_layout), 'material' => $override_material ?: ($term_material ?: $global_material));
    }

    public static function card($id, $open_label = 'Open PDF', $layout = 'grid') {
        $title = get_the_title($id);
        $cover = Papyron_Covers::image_html($id);
        $shelf = $layout === 'shelf';
        $html = '<li' . ($shelf ? ' class="papyron-shelf-item"' : '') . '><a class="papyron-category-card" href="' . esc_url(get_permalink($id)) . '">';
        $html .= '<span class="papyron-category-cover"><span class="papyron-book-pages" aria-hidden="true"></span><span class="papyron-book-face">' . ($cover ?: '<span class="papyron-category-placeholder" aria-hidden="true">PDF</span>') . '</span></span>';
        if ($shelf) $html .= '<span class="papyron-shelf-ledge" aria-hidden="true"></span>';
        $html .= '<span class="papyron-category-title">' . esc_html($title) . '</span><span class="papyron-category-open">' . esc_html($open_label) . ' <span aria-hidden="true">→</span></span></a>';
        return $html . '</li>';
    }

    public static function shortcode($atts) {
        $atts = shortcode_atts(array('id' => 0, 'slug' => '', 'per_page' => 0, 'layout' => '', 'material' => ''), $atts, 'papyron_pdf_category');
        $term = absint($atts['id']) ? get_term(absint($atts['id']), self::TAXONOMY) : get_term_by('slug', sanitize_title($atts['slug']), self::TAXONOMY);
        if (!$term || is_wp_error($term) || $term->taxonomy !== self::TAXONOMY) return current_user_can('edit_posts') ? '<p>' . esc_html__('Papyron PDF: category not found.', 'papyron-pdf') . '</p>' : '';
        return self::render_library($term, array('context' => 'embed', 'per_page' => $atts['per_page'], 'layout' => $atts['layout'], 'material' => $atts['material']));
    }

    public static function render_library($term, $args = array()) {
        if (!$term || is_wp_error($term) || $term->taxonomy !== self::TAXONOMY) return '';
        $args = wp_parse_args($args, array('context' => 'embed', 'per_page' => 0, 'layout' => '', 'material' => ''));
        $archive = $args['context'] === 'archive';
        $settings = Papyron_Global_Settings::get();
        $presentation = self::presentation($term->term_id, $args);
        $show_search = !empty($settings['category_show_search']);
        $show_sort = !empty($settings['category_show_sort']);
        $title_style = in_array($settings['category_title_style'] ?? '', array('hero', 'simple', 'hidden'), true) ? $settings['category_title_style'] : 'hero';
        $page_param = $archive ? 'paged' : 'papyron_page_' . $term->term_id;
        $search_param = $archive ? 'papyron_search' : 'papyron_search_' . $term->term_id;
        $sort_param = $archive ? 'papyron_sort' : 'papyron_sort_' . $term->term_id;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only pagination; no state is changed.
        $page = $archive ? max(1, absint(get_query_var('paged'))) : (isset($_GET[$page_param]) && is_string($_GET[$page_param]) ? max(1, absint(wp_unslash($_GET[$page_param]))) : 1);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only search; no state is changed.
        $search = $show_search && isset($_GET[$search_param]) && is_string($_GET[$search_param]) ? sanitize_text_field(wp_unslash($_GET[$search_param])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only sorting; no state is changed.
        $requested_sort = $show_sort && isset($_GET[$sort_param]) && is_string($_GET[$sort_param]) ? sanitize_key(wp_unslash($_GET[$sort_param])) : 'title';
        $sort = in_array($requested_sort, array('title', 'newest', 'oldest'), true) ? $requested_sort : 'title';
        $query_args = array(
            'post_type' => 'papyron_pdf', 'post_status' => 'publish', 'posts_per_page' => Papyron_Global_Settings::library_per_page($args['per_page']),
            'paged' => $page, 'fields' => 'ids', 's' => $search,
            'search_columns' => array('post_title'), 'sentence' => true,
            'orderby' => array($sort === 'title' ? 'title' : 'date' => $sort === 'newest' ? 'DESC' : 'ASC', 'ID' => $sort === 'newest' ? 'DESC' : 'ASC'),
            'order' => $sort === 'newest' ? 'DESC' : 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The category library requires a bounded core taxonomy query, including child categories.
            'tax_query' => array(array('taxonomy' => self::TAXONOMY, 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true)),
        );
        $query = new WP_Query($query_args);
        if (!$query->posts && $query->found_posts && $page > $query->max_num_pages) {
            $page = (int) $query->max_num_pages;
            $query_args['paged'] = $page;
            $query = new WP_Query($query_args);
        }
        self::enqueue_library_assets();
        $section_id = $archive ? 'primary' : wp_unique_id('papyron-category-' . $term->term_id . '-');
        $search_id = $section_id . '-search';
        $sort_id = $section_id . '-sort';
        $children = get_terms(array('taxonomy' => self::TAXONOMY, 'parent' => $term->term_id, 'hide_empty' => false));
        $description = term_description($term);
        $count_label = sprintf(
            /* translators: %s: localized number of PDFs. */
            _n('%s PDF', '%s PDFs', (int) $query->found_posts, 'papyron-pdf'),
            number_format_i18n((int) $query->found_posts)
        );
        $classes = 'papyron-library papyron-library-layout-' . $presentation['layout'];
        if ($presentation['layout'] === 'shelf') $classes .= ' papyron-library-material-' . $presentation['material'];
        if (!$archive) $classes .= ' papyron-library-embed';
        $tag = $archive ? 'main' : 'section';
        $html = '<' . $tag . ' id="' . esc_attr($section_id) . '" class="' . esc_attr($classes) . '" style="' . esc_attr(self::library_style($settings)) . '"' . ($archive ? ' role="main"' : ' aria-label="' . esc_attr($term->name) . '"') . '>';
        $heading_tag = $archive ? 'h1' : 'h2';
        if ($title_style !== 'hidden') {
            $heading_class = $title_style === 'simple' ? 'papyron-library-heading' : 'papyron-library-hero';
            $html .= '<header class="' . esc_attr($heading_class) . '"><div class="papyron-library-hero-content">';
            if ($title_style === 'hero') $html .= '<span class="papyron-library-eyebrow">' . esc_html__('DIGITAL LIBRARY', 'papyron-pdf') . '</span>';
            $html .= '<' . $heading_tag . '>' . esc_html($term->name) . '</' . $heading_tag . '>';
            if ($description) $html .= '<div class="papyron-library-description">' . wp_kses_post($description) . '</div>';
            elseif ($archive) $html .= '<p>' . esc_html__('Explore and browse the PDFs in this collection.', 'papyron-pdf') . '</p>';
            $html .= '</div><span class="papyron-library-total">' . esc_html($count_label) . '</span></header>';
        } else {
            $html .= '<' . $heading_tag . ' class="papyron-library-screen-reader-title">' . esc_html($term->name) . '</' . $heading_tag . '>';
        }
        if (!is_wp_error($children) && $children) {
            $html .= '<nav class="papyron-library-categories" aria-label="' . esc_attr__('PDF subcategories', 'papyron-pdf') . '">';
            foreach ($children as $child) $html .= '<a href="' . esc_url(get_term_link($child)) . '">' . esc_html($child->name) . '</a>';
            $html .= '</nav>';
        }
        $html .= '<section class="papyron-library-collection" aria-label="' . esc_attr__('Collection PDFs', 'papyron-pdf') . '">';
        if ($show_search || $show_sort) {
            $action = $archive ? get_term_link($term) : (get_permalink(get_queried_object_id()) ?: home_url('/'));
            $html .= '<form class="papyron-library-tools" method="get" action="' . esc_url($action) . '">';
            if ($show_search) $html .= '<div class="papyron-library-search"><label for="' . esc_attr($search_id) . '">' . esc_html__('Search PDFs', 'papyron-pdf') . '</label><input id="' . esc_attr($search_id) . '" type="search" name="' . esc_attr($search_param) . '" value="' . esc_attr($search) . '" placeholder="' . esc_attr__('Search titles…', 'papyron-pdf') . '"></div>';
            if ($show_sort) {
                $html .= '<div class="papyron-library-sort"><label for="' . esc_attr($sort_id) . '">' . esc_html__('Sort by', 'papyron-pdf') . '</label><select id="' . esc_attr($sort_id) . '" name="' . esc_attr($sort_param) . '">';
                foreach (array('title' => __('Title A–Z', 'papyron-pdf'), 'newest' => __('Newest first', 'papyron-pdf'), 'oldest' => __('Oldest first', 'papyron-pdf')) as $value => $label) $html .= '<option value="' . esc_attr($value) . '"' . selected($sort, $value, false) . '>' . esc_html($label) . '</option>';
                $html .= '</select></div>';
            }
            $html .= '<button type="submit">' . esc_html__('Show', 'papyron-pdf') . '</button></form>';
        }
        if (!$query->posts) {
            $html .= '<div class="papyron-library-empty"><h3>' . esc_html__('No PDFs found', 'papyron-pdf') . '</h3><p>' . esc_html($search ? __('Try a different search.', 'papyron-pdf') : __('No PDFs have been added to this collection yet.', 'papyron-pdf')) . '</p>';
            if ($archive && $search) $html .= '<a href="' . esc_url(get_term_link($term)) . '">' . esc_html__('View all', 'papyron-pdf') . '</a>';
            $html .= '</div>';
        } else {
            $list_class = 'papyron-category-grid papyron-library-grid' . ($presentation['layout'] === 'shelf' ? ' papyron-library-shelf' : '');
            Papyron_Covers::prime_linked_article_covers($query->posts);
            $html .= '<ul class="' . esc_attr($list_class) . '">';
            foreach ($query->posts as $id) $html .= self::card($id, __('Open PDF', 'papyron-pdf'), $presentation['layout']);
            $html .= '</ul>';
        }
        if ($query->max_num_pages > 1) {
            $pagination = array('current' => $page, 'total' => $query->max_num_pages, 'prev_text' => '‹ ' . __('Previous', 'papyron-pdf'), 'next_text' => __('Next', 'papyron-pdf') . ' ›', 'add_args' => array_filter(array($search_param => $show_search ? $search : '', $sort_param => $show_sort ? $sort : '')));
            if (!$archive) {
                $large_page = 999999999;
                $pagination['base'] = str_replace((string) $large_page, '%#%', add_query_arg($page_param, $large_page));
                $pagination['add_fragment'] = '#' . $section_id;
            }
            $html .= '<nav class="papyron-library-pagination" aria-label="' . esc_attr__('PDF pages', 'papyron-pdf') . '">' . wp_kses_post(paginate_links($pagination)) . '</nav>';
        }
        return $html . '</section></' . $tag . '>';
    }
}
