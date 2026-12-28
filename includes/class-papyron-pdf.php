<?php
defined('ABSPATH') || exit;

final class Papyron_PDF {
    public static function register_assets() {
        wp_register_style('papyron-pdf', PAPYRON_PDF_URL . 'assets/viewer.css', array(), PAPYRON_PDF_BUILD);
        wp_register_script('papyron-pdf', PAPYRON_PDF_URL . 'assets/viewer.js', array(), PAPYRON_PDF_BUILD, true);
        wp_script_add_data('papyron-pdf', 'type', 'module');
    }

    public static function page_link_url($url, $document_id, $page) {
        $url = remove_query_arg(array('papyron_pdf', 'papyron_book', 'papyron_page'), $url);
        return add_query_arg(array('papyron_book' => absint($document_id), 'papyron_page' => max(1, absint($page))), $url);
    }

    public static function redirect_legacy_page_link() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only compatibility redirect; nonce-protected URLs would not remain shareable.
        if (!isset($_GET['papyron_pdf'], $_GET['papyron_page']) || !is_string($_GET['papyron_pdf']) || !is_string($_GET['papyron_page'])) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only value is strictly digit-validated before use.
        $book = wp_unslash($_GET['papyron_pdf']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only value is strictly digit-validated before use.
        $page = wp_unslash($_GET['papyron_page']);
        if (!ctype_digit($book) || !ctype_digit($page) || absint($book) < 1 || absint($page) < 1 || empty($_SERVER['REQUEST_URI'])) return;
        // papyron_pdf is WordPress's public post-type query variable and makes old page links return 404.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The relative request URI is normalized by page_link_url() and passed to wp_safe_redirect().
        $target = self::page_link_url(wp_unslash($_SERVER['REQUEST_URI']), $book, $page);
        if (wp_safe_redirect($target, 302, 'Papyron PDF')) exit;
    }

    public static function register() {
        register_post_type('papyron_pdf', array(
			'labels' => array(
				'name'          => __( 'Papyron PDFs', 'papyron-pdf' ),
				'singular_name' => __( 'Papyron PDF', 'papyron-pdf' ),
				'edit_item'     => __( 'Edit PDF', 'papyron-pdf' ),
				'add_new_item'  => __( 'Add PDF', 'papyron-pdf' ),
				'add_new'       => __( 'Add PDF', 'papyron-pdf' ),
			),
            'public' => true,
            'show_in_rest' => true,
            'supports' => array('title', 'thumbnail'),
			'show_in_menu' => !self::uses_stoa_admin(),
            'menu_icon' => PAPYRON_PDF_URL . 'assets/admin-menu-icon.svg',
            'rewrite' => array('slug' => 'papyron-pdf'),
        ));
        add_shortcode('papyron_pdf', array(__CLASS__, 'shortcode'));
        add_filter('the_content', array(__CLASS__, 'single_content'));
        add_filter('template_include', array(__CLASS__, 'single_template'), 99);
    }

	public static function uses_stoa_admin() {
		if (!class_exists('\\WPHeroes\\Stoa\\Admin\\Registry') ||
			!method_exists('\\WPHeroes\\Stoa\\Admin\\Registry', 'supports') ||
			!\WPHeroes\Stoa\Admin\Registry::supports(1)) return false;

		foreach (\WPHeroes\Stoa\Admin\Registry::get_modules() as $module) {
			if (isset($module['id']) && 'papyron' === $module['id']) return true;
		}

		return false;
	}

	/**
	 * Find the active item for the current Papyron admin screen.
	 *
	 * @return string
	 */
	private static function active_stoa_item() {
		if ( ! self::uses_stoa_admin() ) {
			return '';
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return '';
		}

		if ( 'papyron_pdf_category' === $screen->taxonomy ) {
			return 'categories';
		}
		if ( 'papyron_pdf' === $screen->post_type ) {
			return 'post-new.php' === $GLOBALS['pagenow'] ? 'add_new' : 'library';
		}
		if ( 'admin.php' !== $GLOBALS['pagenow'] ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route selection for the appbar.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tools = array(
			'papyron-settings'  => 'settings',
			'papyron-migration' => 'migration',
		);
		return $tools[ $page ] ?? '';
	}

	/**
	 * Load the appbar only on Papyron admin screens.
	 */
	public static function enqueue_stoa_navigation() {
		if ( '' === self::active_stoa_item() ) {
			return;
		}

		$stylesheet = 'assets/admin-appbar.css';
		$script     = 'assets/admin-appbar.js';
		wp_enqueue_style( 'papyron-appbar', PAPYRON_PDF_URL . $stylesheet, array(), substr( hash_file( 'sha256', PAPYRON_PDF_PATH . $stylesheet ), 0, 12 ) );
		wp_enqueue_script( 'papyron-appbar', PAPYRON_PDF_URL . $script, array(), substr( hash_file( 'sha256', PAPYRON_PDF_PATH . $script ), 0, 12 ), true );
	}

	/**
	 * Render local navigation for the book library, editor and tool screens.
	 */
	public static function render_stoa_local_navigation() {
		$active = self::active_stoa_item();
		if ( '' === $active ) {
			return;
		}

		$items = array(
			'library'    => array( __( 'Library', 'papyron-pdf' ), 'edit.php?post_type=papyron_pdf' ),
			'add_new'    => array( __( 'Add New', 'papyron-pdf' ), 'post-new.php?post_type=papyron_pdf' ),
			'categories' => array( __( 'Categories', 'papyron-pdf' ), 'edit-tags.php?taxonomy=papyron_pdf_category&post_type=papyron_pdf' ),
		);

		echo '<nav class="papyron-appbar wrap" aria-label="' . esc_attr__( 'Papyron navigation', 'papyron-pdf' ) . '">';
		echo '<span class="papyron-appbar__brand">Papyron PDF</span><ul class="papyron-appbar__primary">';
		foreach ( $items as $item => list( $label, $route ) ) {
			echo '<li><a class="papyron-appbar__link" href="' . esc_url( admin_url( $route ) ) . '"';
			if ( $active === $item ) {
				echo ' aria-current="page"';
			}
			echo '>' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul>';

		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="papyron-appbar__secondary"><details class="papyron-appbar__menu';
			if ( 'migration' === $active ) {
				echo ' is-current';
			}
			echo '"><summary class="papyron-appbar__link">' . esc_html__( 'Tools', 'papyron-pdf' ) . '</summary><ul class="papyron-appbar__dropdown">';
			echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=papyron-migration' ) ) . '"';
			if ( 'migration' === $active ) {
				echo ' aria-current="page"';
			}
			echo '>' . esc_html__( 'Migration', 'papyron-pdf' ) . '</a></li></ul></details>';
			echo '<a class="papyron-appbar__link papyron-appbar__settings" href="' . esc_url( admin_url( 'admin.php?page=papyron-settings' ) ) . '"';
			if ( 'settings' === $active ) {
				echo ' aria-current="page"';
			}
			echo '><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>' . esc_html__( 'Settings', 'papyron-pdf' ) . '</a></div>';
		}
		echo '</nav>';
	}

	public static function highlight_stoa_parent($parent_file) {
		if (!self::uses_stoa_admin() || !function_exists('get_current_screen')) return $parent_file;
		$screen = get_current_screen();
		if ($screen && ('papyron_pdf' === $screen->post_type || 'papyron_pdf_category' === $screen->taxonomy)) return \WPHeroes\Stoa\Admin\Registry::PARENT_SLUG;
		return $parent_file;
	}

	public static function highlight_stoa_submenu($submenu_file) {
		if (!self::uses_stoa_admin() || !function_exists('get_current_screen')) return $submenu_file;
		global $pagenow;
		$screen = get_current_screen();
		if (!$screen) return $submenu_file;

		if ('papyron_pdf_category' === $screen->taxonomy || 'papyron_pdf' === $screen->post_type) return 'papyron-settings';
		return $submenu_file;
	}

	public static function redirect_legacy_admin_route() {
		global $pagenow;
		if ('edit.php' !== $pagenow || !current_user_can('manage_options')) return;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only legacy admin routing values.
		$post_type = isset($_GET['post_type']) && is_string($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only legacy admin routing values.
		$page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
		if ('papyron_pdf' !== $post_type || !in_array($page, array('papyron-settings', 'papyron-migration'), true)) return;

		$args = array('page' => $page);
		foreach (array('papyron_transfer', 'external_source', 'external_status') as $key) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserved status/filter value for a safe local redirect.
			if (isset($_GET[$key]) && is_string($_GET[$key])) $args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
		}

		wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
		exit;
	}

    public static function single_template($template) {
        if (!is_singular('papyron_pdf')) return $template;

        // Let a theme's dedicated Papyron template take precedence.
        if (str_starts_with(basename($template), 'single-papyron_pdf')) return $template;

        wp_enqueue_style('papyron-pdf-single', PAPYRON_PDF_URL . 'assets/single.css', array(), PAPYRON_PDF_BUILD);
        return PAPYRON_PDF_PATH . 'templates/single-papyron-pdf.php';
    }

    public static function single_content($content) {
        if (!is_singular('papyron_pdf') || !in_the_loop() || !is_main_query()) return $content;
		if ( post_password_required( get_the_ID() ) ) {
			return $content;
		}
        if (has_shortcode($content, 'papyron_pdf') || has_block('papyron/pdf', $content)) return $content;
        return do_shortcode('[papyron_pdf id="' . get_the_ID() . '"]') . $content;
    }

    private static function toolbar_icon($name) {
        $paths = array(
            'previous' => '<path d="m15 18-6-6 6-6"/>',
            'next' => '<path d="m9 18 6-6-6-6"/>',
            'thumbnails' => '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><rect x="14" y="14" width="6" height="6" rx="1"/>',
            'zoom-out' => '<path d="M6 12h12"/>',
            'zoom-in' => '<path d="M12 6v12M6 12h12"/>',
            'fullscreen' => '<path d="M8 3H3v5M16 3h5v5M8 21H3v-5M16 21h5v-5"/>',
            'search' => '<circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/>',
            'share' => '<path d="M10 13.5a5 5 0 0 0 7.1 0l2-2a5 5 0 0 0-7.1-7.1l-1.2 1.2M14 10.5a5 5 0 0 0-7.1 0l-2 2a5 5 0 0 0 7.1 7.1l1.2-1.2"/>',
            'print' => '<path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><rect x="7" y="14" width="10" height="7" rx="1"/>',
            'pdf' => '<path d="M6 2h8l4 4v16H6zM14 2v5h5"/><path d="M9 15h6M9 18h4"/>',
        );
        if (!isset($paths[$name])) return '';
        return '<svg class="papyron-toolbar-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
    }

	/**
	 * Check whether a media reference may be exposed by the given book.
	 *
	 * @param int $attachment_id Media attachment to check.
	 * @param int $book_id Book whose own access checks cover its attachment.
	 * @return bool Whether the media reference is safe to embed.
	 */
	public static function attachment_can_be_embedded( $attachment_id, $book_id = 0 ) {
		$attachment = get_post( $attachment_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type || '' !== $attachment->post_password || ! in_array( $attachment->post_status, array( 'inherit', 'publish' ), true ) ) {
			return false;
		}
		if ( ! $attachment->post_parent || (int) $attachment->post_parent === (int) $book_id ) {
			return true;
		}
		$parent = get_post( $attachment->post_parent );
		return ! $parent || ( '' === $parent->post_password && is_post_publicly_viewable( $parent ) );
	}

    public static function shortcode($atts) {
        $atts = shortcode_atts(array('id' => 0, 'startpage' => 0), $atts, 'papyron_pdf');
        $id = absint($atts['id']);
        if (!$id || get_post_type($id) !== 'papyron_pdf' || get_post_status($id) !== 'publish') {
            return current_user_can('edit_posts') ? '<p>' . esc_html__('Papyron PDF: document not found.', 'papyron-pdf') . '</p>' : '';
        }
		if ( post_password_required( $id ) ) {
			return '';
		}
        $document = get_post_meta($id, '_papyron_document', true);
        if (!is_array($document) || empty($document['pdf_url']) || ! is_string( $document['pdf_url'] )) {
            return current_user_can('edit_posts') ? '<p>' . esc_html__('Papyron PDF: PDF URL missing.', 'papyron-pdf') . '</p>' : '';
        }
        $pdf_url = esc_url_raw($document['pdf_url'], array('http', 'https'));
        if (!$pdf_url) return '';
		if ( Papyron_Availability::reason( $id, true ) ) {
			return '';
		}
        self::register_assets();
        wp_enqueue_style('papyron-pdf');
        wp_enqueue_script('papyron-pdf');
		return self::reader( $id, $document, $pdf_url, $atts );
	}

	/**
	 * Render the same reader for shortcodes and the editor template.
	 *
	 * @param int    $id Book ID.
	 * @param array  $document Settings.
	 * @param string $pdf_url File URL.
	 * @param array  $atts Shortcode attributes.
	 * @return string
	 */
	public static function reader( $id, $document, $pdf_url, $atts ) {
        $global = Papyron_Global_Settings::get();
        $start_page = absint($atts['startpage']) ?: max(1, absint($document['start_page'] ?? $global['start_page']));
        $config = array(
            'documentId'        => $id,
            'url'               => $pdf_url,
            'worker'            => PAPYRON_PDF_URL . 'assets/pdf.worker.min.js',
            'startPage'         => $start_page,
			'pdfLinks'          => (bool) ( $document['pdf_links'] ?? true ),
            'rtl'               => (bool) $global['rtl'],
            'fitMode'           => $document['fit_mode'] ?? $global['fit_mode'],
            'resumeLastPage'    => array_key_exists('resume_last_page', $document) ? (bool) $document['resume_last_page'] : (bool) $global['resume_last_page'],
            'strings'           => array(
                'loadingPdf'        => __('Loading PDF…', 'papyron-pdf'),
                'loadingPage'       => __('Loading page…', 'papyron-pdf'),
                'missingPdf'        => __('The PDF file was not found. Check its URL or replace the file in the book settings.', 'papyron-pdf'),
                'accessDenied'      => __('Access to this PDF was denied. Check the file permissions.', 'papyron-pdf'),
                'invalidPdf'        => __('This file is not a valid PDF or is damaged.', 'papyron-pdf'),
                'passwordPdf'       => __('This PDF requires a password and cannot be opened here.', 'papyron-pdf'),
                'networkPdf'        => __('The PDF could not be reached. Check your connection and try again.', 'papyron-pdf'),
                'loadError'         => __('Could not load this PDF. Try again or open the PDF file directly.', 'papyron-pdf'),
                'sourceError'       => __('The PDF server or browser blocked access. Open the file directly, then check CORS and file permissions if it still fails.', 'papyron-pdf'),
                'renderError'       => __('Could not display this PDF page. Please try again.', 'papyron-pdf'),
                'retry'             => __('Retry', 'papyron-pdf'),
				'contents'          => __( 'Contents and page number', 'papyron-pdf' ),
				'newWindow'         => __( 'Opens in a new tab', 'papyron-pdf' ),
				'go'                => __( 'Go to page', 'papyron-pdf' ),
				'load'              => __( 'Load PDF', 'papyron-pdf' ),
				'noText'            => __( 'No selectable text on this page.', 'papyron-pdf' ),
                'page'              => __('Page', 'papyron-pdf'),
                'exitFullscreen'    => __('Exit fullscreen', 'papyron-pdf'),
                'fullscreen'        => __('Fullscreen', 'papyron-pdf'),
                'search'            => __('Search in PDF', 'papyron-pdf'),
                'searchPlaceholder' => __('Search text…', 'papyron-pdf'),
                'searching'         => __('Searching PDF pages…', 'papyron-pdf'),
                'noMatches'         => __('No matches found.', 'papyron-pdf'),
                'matches'           => __('matching pages', 'papyron-pdf'),
                'searchUnavailable' => __('Search is unavailable for this PDF.', 'papyron-pdf'),
                'copyLink'          => __('Copy link to this page', 'papyron-pdf'),
                'linkCopied'        => __('Page link copied', 'papyron-pdf'),
                'copyFailed'        => __('Could not copy the link.', 'papyron-pdf'),
            ),
        );
        $height = min(1200, max(300, absint($document['height'] ?? $global['height'])));
        $background = sanitize_hex_color($global['background_color']) ?: '#777777';
        $buttons = array_merge($global['buttons'], is_array($document['buttons'] ?? null) ? $document['buttons'] : array());
        $theme = $global['toolbar_theme'] === 'light' ? ' papyron-light' : '';
        $instance = wp_unique_id('papyron-');
        $error_actions = '<span class="papyron-error-actions" hidden>';
        if ($buttons['download']) $error_actions .= '<a class="papyron-open-direct" href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html__('Open PDF directly', 'papyron-pdf') . '</a>';
        if (current_user_can('edit_post', $id)) $error_actions .= '<a href="' . esc_url(get_edit_post_link($id, 'raw')) . '">' . esc_html__('Edit this book', 'papyron-pdf') . '</a>';
        $error_actions .= '</span>';
        return '<div id="' . esc_attr($instance) . '" class="papyron-viewer' . esc_attr($theme) . '" data-papyron="' . esc_attr(wp_json_encode($config)) . '" aria-label="' . esc_attr(get_the_title($id)) . '">'
            . '<div class="papyron-layout" style="height:' . esc_attr($height) . 'px"><aside class="papyron-thumbnails" aria-label="' . esc_attr__('Page thumbnails', 'papyron-pdf') . '" hidden></aside><div class="papyron-stage" style="background:' . esc_attr($background) . '"><button type="button" class="papyron-edge-nav papyron-edge-prev" data-edge-action="prev" aria-label="' . esc_attr__('Previous page', 'papyron-pdf') . '"><span aria-hidden="true">‹</span></button><div class="papyron-book"><div class="papyron-sheet papyron-sheet-left"><canvas aria-hidden="true"></canvas></div><div class="papyron-sheet papyron-sheet-right"><canvas aria-hidden="true"></canvas></div></div><button type="button" class="papyron-edge-nav papyron-edge-next" data-edge-action="next" aria-label="' . esc_attr__('Next page', 'papyron-pdf') . '"><span aria-hidden="true">›</span></button><div class="papyron-loading" role="status"><span class="papyron-loading-message">' . esc_html__('Loading PDF…', 'papyron-pdf') . '</span><button type="button" class="papyron-retry" hidden>' . esc_html__('Retry', 'papyron-pdf') . '</button>' . $error_actions . '</div></div></div>'
            . '<div class="papyron-search-panel" hidden><label for="' . esc_attr($instance) . '-search">' . esc_html__('Search in PDF', 'papyron-pdf') . '</label><div><input id="' . esc_attr($instance) . '-search" type="search" placeholder="' . esc_attr__('Search text…', 'papyron-pdf') . '"><button type="button" data-action="search-submit">' . esc_html__('Search', 'papyron-pdf') . '</button></div><p class="papyron-search-status" role="status" aria-live="polite"></p><div class="papyron-search-results"></div></div>'
            . '<div class="papyron-toolbar"><button type="button" data-action="prev" aria-label="' . esc_attr__('Previous page', 'papyron-pdf') . '">' . self::toolbar_icon('previous') . '</button><span class="papyron-counter" aria-live="polite">—</span><button type="button" data-action="next" aria-label="' . esc_attr__('Next page', 'papyron-pdf') . '">' . self::toolbar_icon('next') . '</button>'
            . ($buttons['thumbnails'] ? '<button type="button" data-action="thumbnails" aria-label="' . esc_attr__('Show page thumbnails', 'papyron-pdf') . '" aria-expanded="false">' . self::toolbar_icon('thumbnails') . '</button>' : '')
            . ($buttons['zoom'] ? '<button type="button" data-action="zoom-out" aria-label="' . esc_attr__('Zoom out', 'papyron-pdf') . '">' . self::toolbar_icon('zoom-out') . '</button><button type="button" data-action="zoom-in" aria-label="' . esc_attr__('Zoom in', 'papyron-pdf') . '">' . self::toolbar_icon('zoom-in') . '</button>' : '')
            . ($buttons['fullscreen'] ? '<button type="button" data-action="fullscreen" aria-label="' . esc_attr__('Fullscreen', 'papyron-pdf') . '">' . self::toolbar_icon('fullscreen') . '</button>' : '')
            . ($buttons['search'] ? '<button type="button" data-action="search" aria-label="' . esc_attr__('Search in PDF', 'papyron-pdf') . '" aria-expanded="false">' . self::toolbar_icon('search') . '</button>' : '')
            . ($buttons['share'] ? '<button type="button" data-action="share" aria-label="' . esc_attr__('Copy link to this page', 'papyron-pdf') . '" title="' . esc_attr__('Copy link to this page', 'papyron-pdf') . '">' . self::toolbar_icon('share') . '</button><span class="papyron-share-status" role="status" aria-live="polite"></span>' : '')
            . (!empty($buttons['print']) ? '<button type="button" data-action="print" aria-label="' . esc_attr__('Print PDF', 'papyron-pdf') . '">' . self::toolbar_icon('print') . '</button>' : '')
            . ($buttons['download'] ? '<a href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener" download aria-label="' . esc_attr__('Open PDF file', 'papyron-pdf') . '">' . self::toolbar_icon('pdf') . '</a>' : '') . '</div>'
            . '</div>';
    }
}
