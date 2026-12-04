<?php
defined('ABSPATH') || exit;

final class Papyron_Global_Settings {
    const OPTION = 'papyron_pdf_global';

    public static function defaults() {
        return array(
            'height' => 720,
            'background_color' => '#777777',
            'start_page' => 1,
            'rtl' => false,
            'fit_mode' => 'page',
            'toolbar_theme' => 'dark',
            'library_per_page' => 24,
            'library_open_animation' => true,
            'resume_last_page' => false,
            'category_layout' => 'grid',
            'category_shelf_material' => 'wood',
            'category_show_search' => true,
            'category_show_sort' => true,
            'category_title_style' => 'hero',
            'category_header_color' => '#254c49',
            'category_accent_color' => '#28554e',
            'category_columns_desktop' => 4,
            'category_columns_tablet' => 3,
            'category_columns_mobile' => 2,
            'buttons' => array('thumbnails' => true, 'zoom' => true, 'fullscreen' => true, 'search' => true, 'share' => true, 'print' => false, 'download' => true),
        );
    }

    public static function get() {
        $saved = get_option(self::OPTION, array());
        if (!is_array($saved)) $saved = array();
        $defaults = self::defaults();
        $settings = array_merge($defaults, $saved);
        $settings['library_open_animation'] = array_key_exists('library_open_animation', $saved) ? !empty($saved['library_open_animation']) : $defaults['library_open_animation'];
        $settings['resume_last_page'] = array_key_exists('resume_last_page', $saved) ? !empty($saved['resume_last_page']) : $defaults['resume_last_page'];
        $settings['category_layout'] = in_array($settings['category_layout'] ?? '', array('grid', 'shelf'), true) ? $settings['category_layout'] : $defaults['category_layout'];
        $settings['category_shelf_material'] = in_array($settings['category_shelf_material'] ?? '', array('wood', 'glass', 'metal'), true) ? $settings['category_shelf_material'] : $defaults['category_shelf_material'];
        $settings['buttons'] = array_merge($defaults['buttons'], is_array($saved['buttons'] ?? null) ? $saved['buttons'] : array());
        return $settings;
    }

    public static function register() {
        register_setting('papyron_pdf_settings', self::OPTION, array('type' => 'array', 'sanitize_callback' => array(__CLASS__, 'sanitize'), 'default' => self::defaults()));
    }

    public static function library_per_page($override = 0) {
        $count = absint($override) ?: absint(self::get()['library_per_page'] ?? 24);
        return min(100, max(1, $count));
    }

    public static function contrast_color($color) {
        $hex = ltrim(sanitize_hex_color($color) ?: '#000000', '#');
        $channels = array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
        $linear = array_map(static function($channel) {
            $value = $channel / 255;
            return $value <= 0.04045 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
        }, $channels);
        $luminance = $linear[0] * 0.2126 + $linear[1] * 0.7152 + $linear[2] * 0.0722;
        return $luminance > 0.179 ? '#17233d' : '#ffffff';
    }

    public static function sanitize($input) {
        if (!is_array($input)) $input = array();
        $defaults = self::defaults();
        $settings = array(
            'height' => min(1200, max(300, absint($input['height'] ?? $defaults['height']))),
            'background_color' => sanitize_hex_color($input['background_color'] ?? '') ?: $defaults['background_color'],
            'start_page' => max(1, absint($input['start_page'] ?? 1)),
            'rtl' => !empty($input['rtl']),
            'fit_mode' => in_array($input['fit_mode'] ?? '', array('page', 'width'), true) ? $input['fit_mode'] : 'page',
            'toolbar_theme' => in_array($input['toolbar_theme'] ?? '', array('dark', 'light'), true) ? $input['toolbar_theme'] : 'dark',
            'library_per_page' => min(100, max(1, absint($input['library_per_page'] ?? $defaults['library_per_page']))),
            'library_open_animation' => !empty($input['library_open_animation']),
            'resume_last_page' => !empty($input['resume_last_page']),
            'category_layout' => in_array($input['category_layout'] ?? '', array('grid', 'shelf'), true) ? $input['category_layout'] : 'grid',
            'category_shelf_material' => in_array($input['category_shelf_material'] ?? '', array('wood', 'glass', 'metal'), true) ? $input['category_shelf_material'] : 'wood',
            'category_show_search' => !empty($input['category_show_search']),
            'category_show_sort' => !empty($input['category_show_sort']),
            'category_title_style' => in_array($input['category_title_style'] ?? '', array('hero', 'simple', 'hidden'), true) ? $input['category_title_style'] : 'hero',
            'category_header_color' => sanitize_hex_color($input['category_header_color'] ?? '') ?: $defaults['category_header_color'],
            'category_accent_color' => sanitize_hex_color($input['category_accent_color'] ?? '') ?: $defaults['category_accent_color'],
            'category_columns_desktop' => min(5, max(2, absint($input['category_columns_desktop'] ?? $defaults['category_columns_desktop']))),
            'category_columns_tablet' => min(5, max(2, absint($input['category_columns_tablet'] ?? $defaults['category_columns_tablet']))),
            'category_columns_mobile' => min(5, max(2, absint($input['category_columns_mobile'] ?? $defaults['category_columns_mobile']))),
            'buttons' => array(),
        );
        foreach (array_keys($defaults['buttons']) as $button) $settings['buttons'][$button] = !empty($input['buttons'][$button]);
        return $settings;
    }

    public static function register_menu() {
		$hook = Papyron_PDF::uses_stoa_admin()
			? 'stoa_page_papyron-settings'
			: add_submenu_page('edit.php?post_type=papyron_pdf', __('Papyron Settings', 'papyron-pdf'), __('Settings', 'papyron-pdf'), 'manage_options', 'papyron-settings', array(__CLASS__, 'render'));
        add_action('admin_enqueue_scripts', function($current_hook) use ($hook) {
			if ($current_hook !== $hook) return;
            $style_path = PAPYRON_PDF_PATH . 'assets/admin.css';
            $style_version = file_exists($style_path) ? (string) filemtime($style_path) : PAPYRON_PDF_VERSION;
            wp_enqueue_style('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.css', array(), $style_version);
            $script_path = PAPYRON_PDF_PATH . 'assets/admin.js';
            $script_version = file_exists($script_path) ? (string) filemtime($script_path) : PAPYRON_PDF_BUILD;
            wp_enqueue_script('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.js', array(), $script_version, true);
            wp_add_inline_script('papyron-pdf-admin', 'window.papyronAdmin=' . wp_json_encode(array('strings' => Papyron_Settings::admin_strings())) . ';', 'before');
        });
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        $settings = self::get();
        echo '<div class="wrap papyron-settings-page"><header class="papyron-settings-hero"><div><span class="papyron-kicker">' . esc_html__('PAPYRON PDF / PREFERENCES', 'papyron-pdf') . '</span><h1 class="papyron-settings-title">' . esc_html__('Papyron PDF', 'papyron-pdf') . '</h1><p>' . esc_html__('Configure the book reader and the PDF category library in separate sections.', 'papyron-pdf') . '</p></div><img class="papyron-approved-character" src="' . esc_url(PAPYRON_PDF_URL . 'assets/plugin-details/approved-character.png') . '" alt=""></header>';
		// Anchor WordPress notices below the STOA header, outside Papyron's hero.
		echo '<hr class="wp-header-end" />';
        settings_errors();
        echo '<form id="papyron-settings-form" class="papyron-settings-form" method="post" action="options.php">';
        settings_fields('papyron_pdf_settings');
        echo '<nav class="papyron-settings-nav stoa-settings-nav" aria-label="' . esc_attr__('Settings sections', 'papyron-pdf') . '"><a href="#papyron-viewer-defaults">' . esc_html__('Book viewer defaults', 'papyron-pdf') . '</a><a href="#papyron-category-page-settings">' . esc_html__('PDF category pages', 'papyron-pdf') . '</a><a href="#papyron-help-diagnostics">' . esc_html__('Help & diagnostics', 'papyron-pdf') . '</a></nav>';
        echo '<section id="papyron-viewer-defaults" class="papyron-settings-section" tabindex="-1"><div class="papyron-section-heading"><span class="papyron-section-number">01</span><div><h2>' . esc_html__('Book viewer defaults', 'papyron-pdf') . '</h2><p>' . esc_html__('Reading direction, toolbar appearance, and background color apply to every PDF. Other viewer defaults can be customized in a book.', 'papyron-pdf') . '</p></div></div><div class="papyron-settings-grid">';
        echo '<section class="papyron-admin-card"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">▣</span><div><h3>' . esc_html__('Viewer & layout', 'papyron-pdf') . '</h3><p>' . esc_html__('Set the size and starting view for your books.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        self::row(__('Viewer height', 'papyron-pdf'), __('The space reserved for the book, between 300 and 1200 pixels.', 'papyron-pdf'), '<div class="papyron-input-unit"><input id="papyron-global-height" type="number" min="300" max="1200" name="' . self::OPTION . '[height]" value="' . esc_attr($settings['height']) . '"><span>px</span></div>', 'papyron-global-height');
        self::row(__('Initial page fit', 'papyron-pdf'), __('Choose whether the whole page or its width fills the viewer.', 'papyron-pdf'), '<select id="papyron-global-fit" name="' . self::OPTION . '[fit_mode]"><option value="page"' . selected($settings['fit_mode'], 'page', false) . '>' . esc_html__('Fit entire page', 'papyron-pdf') . '</option><option value="width"' . selected($settings['fit_mode'], 'width', false) . '>' . esc_html__('Fit width', 'papyron-pdf') . '</option></select>', 'papyron-global-fit');
        self::row(__('Starting page', 'papyron-pdf'), __('The first PDF page shown when a book opens.', 'papyron-pdf'), '<input id="papyron-global-start" type="number" min="1" name="' . self::OPTION . '[start_page]" value="' . esc_attr($settings['start_page']) . '">', 'papyron-global-start');
        self::row(__('Background color', 'papyron-pdf'), __('Applies to every PDF; individual books cannot change this color.', 'papyron-pdf'), '<div class="papyron-color-control"><input id="papyron-global-background" type="color" name="' . self::OPTION . '[background_color]" value="' . esc_attr($settings['background_color']) . '"><span>' . esc_html(strtoupper($settings['background_color'])) . '</span></div>', 'papyron-global-background');
        echo '</div></section>';
        echo '<section class="papyron-admin-card"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">◐</span><div><h3>' . esc_html__('Reading & appearance', 'papyron-pdf') . '</h3><p>' . esc_html__('Choose the reading flow and toolbar style.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        self::row(__('Reading direction', 'papyron-pdf'), __('Applies to every PDF; individual books cannot change this direction.', 'papyron-pdf'), '<label class="papyron-switch-row"><input type="checkbox" name="' . self::OPTION . '[rtl]" value="1"' . checked($settings['rtl'], true, false) . '><span class="papyron-switch-track" aria-hidden="true"></span><span>' . esc_html__('Right to left', 'papyron-pdf') . '</span></label>');
        self::row(__('Toolbar appearance', 'papyron-pdf'), __('Applies to every PDF; individual books cannot change this style.', 'papyron-pdf'), '<select id="papyron-global-theme" name="' . self::OPTION . '[toolbar_theme]"><option value="dark"' . selected($settings['toolbar_theme'], 'dark', false) . '>' . esc_html__('Dark toolbar', 'papyron-pdf') . '</option><option value="light"' . selected($settings['toolbar_theme'], 'light', false) . '>' . esc_html__('Light toolbar', 'papyron-pdf') . '</option></select>', 'papyron-global-theme');
        self::row(__('Continue from last page', 'papyron-pdf'), __('When enabled, each browser remembers the last successfully displayed page for each book. No reading data leaves the visitor’s device.', 'papyron-pdf'), '<label class="papyron-switch-row"><input type="checkbox" name="' . self::OPTION . '[resume_last_page]" value="1"' . checked($settings['resume_last_page'], true, false) . '><span class="papyron-switch-track" aria-hidden="true"></span><span>' . esc_html__('Remember reading position', 'papyron-pdf') . '</span></label>');
        echo '</div></section>';
        echo '<section class="papyron-admin-card papyron-card-wide"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">⌘</span><div><h3>' . esc_html__('Toolbar controls', 'papyron-pdf') . '</h3><p>' . esc_html__('Show only the actions readers need. Books can still choose their own controls.', 'papyron-pdf') . '</p></div></div><div class="papyron-toggle-grid">';
        $button_labels = array('thumbnails' => __('Page thumbnails', 'papyron-pdf'), 'zoom' => __('Zoom', 'papyron-pdf'), 'fullscreen' => __('Fullscreen', 'papyron-pdf'), 'search' => __('Search in PDF', 'papyron-pdf'), 'share' => __('Copy link to this page', 'papyron-pdf'), 'print' => __('Print', 'papyron-pdf'), 'download' => __('Download PDF', 'papyron-pdf'));
        foreach ($button_labels as $key => $label) {
            echo '<label class="papyron-toggle-card"><span>' . esc_html($label) . '</span><input type="checkbox" name="' . esc_attr(self::OPTION) . '[buttons][' . esc_attr($key) . ']" value="1"' . checked($settings['buttons'][$key], true, false) . '><span class="papyron-switch-track" aria-hidden="true"></span></label>';
        }
        echo '</div></section></div></section>';
        echo '<section id="papyron-category-page-settings" class="papyron-settings-section" tabindex="-1"><div class="papyron-section-heading"><span class="papyron-section-number">02</span><div><h2>' . esc_html__('PDF category pages', 'papyron-pdf') . '</h2><p>' . esc_html__('These settings control both category pages and category shortcodes.', 'papyron-pdf') . '</p></div></div><div class="papyron-settings-grid">';
        echo '<section class="papyron-admin-card papyron-card-wide"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">▤</span><div><h3>' . esc_html__('Library & collections', 'papyron-pdf') . '</h3><p>' . esc_html__('Control how many books appear at once in category archives and category shortcodes.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        self::row(__('PDFs per page', 'papyron-pdf'), __('Applies to every PDF category. A shortcode can override it with per_page="12" (1-100).', 'papyron-pdf'), '<input id="papyron-global-library-per-page" type="number" min="1" max="100" name="' . self::OPTION . '[library_per_page]" value="' . esc_attr($settings['library_per_page']) . '">', 'papyron-global-library-per-page');
        self::row(__('Book-opening animation', 'papyron-pdf'), __('Open library books with the 3D cover turn and zoom-in transition. Visitors who prefer reduced motion always skip it.', 'papyron-pdf'), '<label class="papyron-switch-row"><input type="checkbox" name="' . self::OPTION . '[library_open_animation]" value="1"' . checked($settings['library_open_animation'], true, false) . '><span class="papyron-switch-track" aria-hidden="true"></span><span>' . esc_html__('Animate opening books', 'papyron-pdf') . '</span></label>');
        self::row(__('Default presentation', 'papyron-pdf'), __('Existing and new categories use this layout unless the category, block, or shortcode chooses another one.', 'papyron-pdf'), '<select id="papyron-category-layout" name="' . self::OPTION . '[category_layout]" data-papyron-layout-select><option value="grid"' . selected($settings['category_layout'], 'grid', false) . '>' . esc_html__('Grid', 'papyron-pdf') . '</option><option value="shelf"' . selected($settings['category_layout'], 'shelf', false) . '>' . esc_html__('Shelf', 'papyron-pdf') . '</option></select>', 'papyron-category-layout');
        self::row(__('Shelf material', 'papyron-pdf'), __('Decorative material used when the shelf presentation is active.', 'papyron-pdf'), '<span data-papyron-material-control><select id="papyron-category-shelf-material" name="' . self::OPTION . '[category_shelf_material]"><option value="wood"' . selected($settings['category_shelf_material'], 'wood', false) . '>' . esc_html__('Wood', 'papyron-pdf') . '</option><option value="glass"' . selected($settings['category_shelf_material'], 'glass', false) . '>' . esc_html__('Glass', 'papyron-pdf') . '</option><option value="metal"' . selected($settings['category_shelf_material'], 'metal', false) . '>' . esc_html__('Metal', 'papyron-pdf') . '</option></select></span>', 'papyron-category-shelf-material');
        echo '</div></section>';
        echo '<section class="papyron-admin-card papyron-card-wide"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">▦</span><div><h3>' . esc_html__('Category page', 'papyron-pdf') . '</h3><p>' . esc_html__('Choose the title, search, sorting and colors for both category views.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        self::row(__('Search', 'papyron-pdf'), __('Allow visitors to search within the current PDF category.', 'papyron-pdf'), '<label class="papyron-switch-row"><input type="checkbox" name="' . self::OPTION . '[category_show_search]" value="1"' . checked($settings['category_show_search'], true, false) . '><span class="papyron-switch-track" aria-hidden="true"></span><span>' . esc_html__('Show search field', 'papyron-pdf') . '</span></label>');
        self::row(__('Sorting', 'papyron-pdf'), __('Allow visitors to change the order of books.', 'papyron-pdf'), '<label class="papyron-switch-row"><input type="checkbox" name="' . self::OPTION . '[category_show_sort]" value="1"' . checked($settings['category_show_sort'], true, false) . '><span class="papyron-switch-track" aria-hidden="true"></span><span>' . esc_html__('Show sort menu', 'papyron-pdf') . '</span></label>');
        self::row(__('Page title design', 'papyron-pdf'), __('Select the category heading style or hide the visible heading.', 'papyron-pdf'), '<select id="papyron-category-title-style" name="' . self::OPTION . '[category_title_style]"><option value="hero"' . selected($settings['category_title_style'], 'hero', false) . '>' . esc_html__('Featured banner', 'papyron-pdf') . '</option><option value="simple"' . selected($settings['category_title_style'], 'simple', false) . '>' . esc_html__('Simple heading', 'papyron-pdf') . '</option><option value="hidden"' . selected($settings['category_title_style'], 'hidden', false) . '>' . esc_html__('Hide visible heading', 'papyron-pdf') . '</option></select>', 'papyron-category-title-style');
        self::row(__('Title background', 'papyron-pdf'), __('Color of the featured banner and the simple page title.', 'papyron-pdf'), '<div class="papyron-color-control"><input id="papyron-category-header-color" type="color" name="' . self::OPTION . '[category_header_color]" value="' . esc_attr($settings['category_header_color']) . '"><span>' . esc_html(strtoupper($settings['category_header_color'])) . '</span></div>', 'papyron-category-header-color');
        self::row(__('Accent color', 'papyron-pdf'), __('Used for buttons, links, category highlights and pagination.', 'papyron-pdf'), '<div class="papyron-color-control"><input id="papyron-category-accent-color" type="color" name="' . self::OPTION . '[category_accent_color]" value="' . esc_attr($settings['category_accent_color']) . '"><span>' . esc_html(strtoupper($settings['category_accent_color'])) . '</span></div>', 'papyron-category-accent-color');
        echo '</div></section>';
        echo '<section class="papyron-admin-card papyron-card-wide"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">▦</span><div><h3>' . esc_html__('PDF grid columns', 'papyron-pdf') . '</h3><p>' . esc_html__('Choose how many PDF covers appear in each row on different screen sizes.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        $column_rows = array(
            'desktop' => array(__('Desktop columns', 'papyron-pdf'), __('Screens 1024px and wider.', 'papyron-pdf')),
            'tablet' => array(__('Tablet columns', 'papyron-pdf'), __('Screens from 701px to 1023px.', 'papyron-pdf')),
            'mobile' => array(__('Mobile columns', 'papyron-pdf'), __('Screens up to 700px wide.', 'papyron-pdf')),
        );
        foreach ($column_rows as $device => $copy) {
            $key = 'category_columns_' . $device;
            $id = 'papyron-category-columns-' . $device;
            $control = '<select id="' . esc_attr($id) . '" name="' . esc_attr(self::OPTION) . '[' . esc_attr($key) . ']">';
            for ($columns = 2; $columns <= 5; $columns++) {
                $control .= '<option value="' . esc_attr($columns) . '"' . selected($settings[$key], $columns, false) . '>' . esc_html($columns) . '</option>';
            }
            $control .= '</select>';
            self::row($copy[0], $copy[1], $control, $id);
        }
        echo '</div></section>';
        echo '</div></section></form>';
        Papyron_Admin_Experience::diagnostics();
        Papyron_Settings_Transfer::render();
        echo '<div class="papyron-save-bar"><span><span data-papyron-save-state role="status" aria-live="polite">' . esc_html__('All settings are saved.', 'papyron-pdf') . '</span><small>' . esc_html__('Book settings override viewer defaults. Category settings apply to pages and shortcodes.', 'papyron-pdf') . '</small></span>';
        submit_button(__('Save settings', 'papyron-pdf'), 'primary', 'submit', false, array('form' => 'papyron-settings-form'));
        echo '</div>';
        echo '<div class="papyron-category-guide"><div><span class="papyron-kicker">' . esc_html__('ORGANIZE YOUR LIBRARY', 'papyron-pdf') . '</span><h2>' . esc_html__('PDF Categories', 'papyron-pdf') . '</h2><p>' . esc_html__('Group books and display a paginated category in a post or page. Set a different page size with the shortcode when needed.', 'papyron-pdf') . '</p><code>[papyron_pdf_category id="123" per_page="12"]</code></div><a class="button" href="' . esc_url(admin_url('edit-tags.php?taxonomy=papyron_pdf_category&post_type=papyron_pdf')) . '">' . esc_html__('Manage PDF Categories', 'papyron-pdf') . ' <span aria-hidden="true">↗</span></a></div></div>';
    }

    private static function row($label, $description, $control, $id = '') {
        echo '<div class="papyron-global-row"' . (str_contains($control, 'data-papyron-material-control') ? ' data-papyron-material-row' : '') . '><div class="papyron-global-copy">';
        if ($id) echo '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        else echo '<strong>' . esc_html($label) . '</strong>';
        $allowed = array(
            'div' => array('class' => true),
            'label' => array('class' => true, 'for' => true),
            'input' => array('id' => true, 'type' => true, 'name' => true, 'value' => true, 'min' => true, 'max' => true, 'checked' => true),
            'select' => array('id' => true, 'name' => true, 'data-papyron-layout-select' => true),
            'option' => array('value' => true, 'selected' => true),
            'span' => array('class' => true, 'aria-hidden' => true, 'data-papyron-material-control' => true, 'hidden' => true),
        );
        echo '<p>' . esc_html($description) . '</p></div><div class="papyron-global-control">' . wp_kses($control, $allowed) . '</div></div>';
    }
}
