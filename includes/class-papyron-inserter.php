<?php
defined('ABSPATH') || exit;

final class Papyron_Inserter {
	private static function can_publish_book() {
		$post_type = get_post_type_object( 'papyron_pdf' );
		return $post_type && current_user_can( $post_type->cap->publish_posts ) && current_user_can( 'upload_files' );
	}

    private static function editor_screen() {
        $screen = get_current_screen();
        return $screen && in_array($screen->post_type, array('post', 'page'), true);
    }

    public static function enqueue_assets($hook) {
        if (!in_array($hook, array('post.php', 'post-new.php'), true) || !self::editor_screen()) return;
        $screen = get_current_screen();
        wp_enqueue_media();
        $dependencies = array('media-views');
        if ($screen->is_block_editor()) {
            $dependencies = array_merge($dependencies, array('wp-element', 'wp-components', 'wp-plugins', 'wp-editor', 'wp-blocks', 'wp-data'));
        }
        wp_enqueue_script('papyron-pdf-inserter', PAPYRON_PDF_URL . 'assets/inserter.js', $dependencies, PAPYRON_PDF_VERSION, true);
        wp_enqueue_style('papyron-pdf-inserter', PAPYRON_PDF_URL . 'assets/inserter.css', array(), PAPYRON_PDF_VERSION);
        wp_add_inline_script('papyron-pdf-inserter', 'window.papyronInserter=' . wp_json_encode(array(
            'ajax' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('papyron_pdf_inserter'),
            'blockEditor' => $screen->is_block_editor(),
            'strings' => array(
                'createAndInsert' => __('Create and insert', 'papyron-pdf'),
                'insertShortcode' => __('Insert shortcode', 'papyron-pdf'),
                'searching' => __('Searching…', 'papyron-pdf'),
                'searchFailed' => __('Search failed.', 'papyron-pdf'),
                'noPdfs' => __('No PDFs found', 'papyron-pdf'),
                'loadFailed' => __('Could not load the PDF list.', 'papyron-pdf'),
                'noEditor' => __('No active editor was found for the shortcode.', 'papyron-pdf'),
                'mediaUnavailable' => __('The Media Library is unavailable.', 'papyron-pdf'),
                'choosePdf' => __('Choose PDF', 'papyron-pdf'),
                'usePdf' => __('Use PDF', 'papyron-pdf'),
                'selectPdfFile' => __('Select a PDF file.', 'papyron-pdf'),
                'createFailed' => __('Could not create the PDF book.', 'papyron-pdf'),
                'chooseCategory' => __('Choose a PDF category.', 'papyron-pdf'),
                'pageCountRange' => __('Enter 1 to 100 PDFs per page.', 'papyron-pdf'),
                'startPositive' => __('The starting page must be a positive number.', 'papyron-pdf'),
                'dropOrSelect' => __('Drop a PDF or choose one from the Media Library.', 'papyron-pdf'),
                'enterTitle' => __('Enter a book title.', 'papyron-pdf'),
                'uploading' => __('Uploading PDF and creating book…', 'papyron-pdf'),
                'creating' => __('Creating book…', 'papyron-pdf'),
                'selectBook' => __('Choose a Papyron PDF.', 'papyron-pdf'),
                'panelHelp' => __('Choose a PDF or category and insert its shortcode into the content.', 'papyron-pdf'),
                'addPdf' => __('Add PDF', 'papyron-pdf'),
            ),
        )) . ';', 'before');
    }

    public static function media_button($editor_id) {
        if ($editor_id !== 'content' || !self::editor_screen() || !current_user_can('edit_posts')) return;
        echo '<button type="button" class="button papyron-insert-trigger" data-editor="' . esc_attr($editor_id) . '" aria-haspopup="dialog"><svg class="papyron-insert-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="1" y="1" width="22" height="22" rx="5" fill="currentColor"/><path fill="#fff" d="M4.5 6.5c2.7-.55 5-.12 7 1.18v10.15c-2-1.3-4.3-1.73-7-1.18V6.5Zm15 0c-2.7-.55-5-.12-7 1.18v10.15c2-1.3 4.3-1.73 7-1.18V6.5Z"/></svg><span>Papyron PDF</span></button>';
    }

    public static function dialog() {
        if (!self::editor_screen() || !current_user_can('edit_posts')) return;
        $categories = get_terms(array('taxonomy' => Papyron_Categories::TAXONOMY, 'hide_empty' => false));
        if (is_wp_error($categories)) $categories = array();
        echo '<dialog id="papyron-insert-dialog" class="papyron-insert-dialog" aria-labelledby="papyron-insert-title"><div class="papyron-insert-shell">';
        echo '<header class="papyron-insert-header"><div><span>PAPYRON PDF</span><h2 id="papyron-insert-title">' . esc_html__('Add PDF', 'papyron-pdf') . '</h2><p>' . esc_html__('Choose what to show in this post or page.', 'papyron-pdf') . '</p></div><button type="button" class="papyron-insert-close" aria-label="' . esc_attr__('Close', 'papyron-pdf') . '">×</button></header>';
        echo '<div class="papyron-insert-body"><section class="papyron-insert-existing is-active" data-papyron-section="existing"><div class="papyron-insert-section-head"><span class="papyron-insert-step">01</span><div><h3>' . esc_html__('Your books', 'papyron-pdf') . '</h3><p>' . esc_html__('Choose an existing PDF.', 'papyron-pdf') . '</p></div></div><label for="papyron-insert-search">' . esc_html__('Search books', 'papyron-pdf') . '</label><input id="papyron-insert-search" type="search" placeholder="' . esc_attr__('Search titles…', 'papyron-pdf') . '" autocomplete="off"><select id="papyron-insert-document" size="6" aria-label="' . esc_attr__('Available PDFs', 'papyron-pdf') . '"></select><div class="papyron-insert-start"><label for="papyron-insert-start-page">' . esc_html__('Starting page (optional)', 'papyron-pdf') . '</label><input id="papyron-insert-start-page" type="number" min="1" placeholder="' . esc_attr__('Book setting', 'papyron-pdf') . '"><p class="description">' . esc_html__('Applies only to this insertion.', 'papyron-pdf') . '</p></div></section>';
        if (self::can_publish_book()) echo '<section class="papyron-insert-new" data-papyron-section="new"><div class="papyron-insert-section-head"><span class="papyron-insert-step">02</span><div><h3>' . esc_html__('New book', 'papyron-pdf') . '</h3><p>' . esc_html__('Upload a PDF or choose one from the Media Library.', 'papyron-pdf') . '</p></div></div><div class="papyron-insert-dropzone" role="button" tabindex="0" aria-label="' . esc_attr__('Drop a PDF here or choose a file', 'papyron-pdf') . '"><span class="papyron-insert-drop-icon" aria-hidden="true">↑</span><strong>' . esc_html__('Drop your PDF here', 'papyron-pdf') . '</strong><span>' . esc_html__('or click to choose a file', 'papyron-pdf') . '</span></div><input id="papyron-insert-file-input" type="file" accept="application/pdf,.pdf" hidden><button type="button" class="button papyron-insert-choose">' . esc_html__('Choose from Media Library', 'papyron-pdf') . '</button><p class="papyron-insert-file" aria-live="polite" hidden></p><div class="papyron-insert-new-fields" hidden><div class="papyron-insert-field papyron-insert-field-wide"><label for="papyron-insert-title-field">' . esc_html__('Book title', 'papyron-pdf') . '</label><input id="papyron-insert-title-field" type="text" placeholder="' . esc_attr__('PDF title', 'papyron-pdf') . '"></div><div class="papyron-insert-field"><label for="papyron-insert-media-category">' . esc_html__('Category (optional)', 'papyron-pdf') . '</label><select id="papyron-insert-media-category"><option value="">' . esc_html__('No category', 'papyron-pdf') . '</option>';
        foreach ($categories as $category) echo '<option value="' . esc_attr($category->term_id) . '">' . esc_html($category->name) . '</option>';
        echo '</select></div><div class="papyron-insert-field"><label for="papyron-insert-new-start-page">' . esc_html__('Starting page (optional)', 'papyron-pdf') . '</label><input id="papyron-insert-new-start-page" type="number" min="1" placeholder="' . esc_attr__('Book setting', 'papyron-pdf') . '"></div><p class="description">' . esc_html__('The book is created when you click Create and insert.', 'papyron-pdf') . '</p></div></section>';
        echo '<details class="papyron-insert-category" data-papyron-section="category"><summary>' . esc_html__('Insert an entire PDF category', 'papyron-pdf') . '</summary><div class="papyron-insert-category-fields"><label for="papyron-insert-category">' . esc_html__('PDF Category', 'papyron-pdf') . '</label><select id="papyron-insert-category"><option value="">' . esc_html__('Choose a category…', 'papyron-pdf') . '</option>';
        foreach ($categories as $category) {
            $presentation = Papyron_Categories::presentation($category->term_id);
            echo '<option value="' . esc_attr($category->term_id) . '" data-papyron-layout="' . esc_attr($presentation['layout']) . '" data-papyron-material="' . esc_attr($presentation['material']) . '">' . esc_html($category->name) . '</option>';
        }
        /* translators: %d: default number of PDF books displayed per category page. */
        $page_size_placeholder = sprintf(__('Global default: %d', 'papyron-pdf'), Papyron_Global_Settings::library_per_page());
        echo '</select><label for="papyron-insert-per-page">' . esc_html__('PDFs per page', 'papyron-pdf') . '</label><input id="papyron-insert-per-page" type="number" min="1" max="100" placeholder="' . esc_attr($page_size_placeholder) . '"><p class="description">' . esc_html__('Leave empty to use the global setting.', 'papyron-pdf') . '</p>';
        echo '<label for="papyron-insert-layout">' . esc_html__('Presentation', 'papyron-pdf') . '</label><select id="papyron-insert-layout"><option value="">' . esc_html__('Inherit category or global setting', 'papyron-pdf') . '</option><option value="grid">' . esc_html__('Grid', 'papyron-pdf') . '</option><option value="shelf">' . esc_html__('Shelf', 'papyron-pdf') . '</option></select>';
        echo '<span data-papyron-insert-material hidden><label for="papyron-insert-material">' . esc_html__('Shelf material', 'papyron-pdf') . '</label><select id="papyron-insert-material"><option value="">' . esc_html__('Inherit category or global setting', 'papyron-pdf') . '</option><option value="wood">' . esc_html__('Wood', 'papyron-pdf') . '</option><option value="glass">' . esc_html__('Glass', 'papyron-pdf') . '</option><option value="metal">' . esc_html__('Metal', 'papyron-pdf') . '</option></select></span></div></details>';
        echo '<p class="papyron-insert-status" role="status" aria-live="polite"></p></div>';
        echo '<footer class="papyron-insert-footer"><button type="button" class="button papyron-insert-cancel">' . esc_html__('Cancel', 'papyron-pdf') . '</button><button type="button" class="button button-primary papyron-insert-submit">' . esc_html__('Insert shortcode', 'papyron-pdf') . '</button></footer></div></dialog>';
    }

    public static function search_documents() {
        if (!current_user_can('edit_posts') || !check_ajax_referer('papyron_pdf_inserter', 'nonce', false)) wp_send_json_error(__('Not authorized.', 'papyron-pdf'), 403);
        $search = isset($_POST['search']) && is_string($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
        $ids = get_posts(array('post_type' => 'papyron_pdf', 'post_status' => 'publish', 'posts_per_page' => 30,
            'fields' => 'ids', 's' => $search, 'orderby' => 'title', 'order' => 'ASC'));
        $documents = array();
        foreach ($ids as $id) $documents[] = array('id' => $id, 'title' => self::picker_title($id));
        wp_send_json_success($documents);
    }

    public static function picker_title($post_id) {
        return html_entity_decode(get_the_title($post_id), ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
    }

    public static function create_document($attachment_id, $title = '') {
        $attachment_id = absint($attachment_id);
        if (!$attachment_id || get_post_type($attachment_id) !== 'attachment' || get_post_mime_type($attachment_id) !== 'application/pdf') {
            return new WP_Error('invalid_pdf', __('Select a PDF file from the Media Library.', 'papyron-pdf'));
        }
		if ( ! Papyron_PDF::attachment_can_be_embedded( $attachment_id ) ) {
			return new WP_Error( 'restricted_pdf', __( 'Access to this PDF was denied. Check the file permissions.', 'papyron-pdf' ) );
		}
        $url = esc_url_raw(wp_get_attachment_url($attachment_id), array('http', 'https'));
        if (!$url) return new WP_Error('missing_pdf_url', __('The PDF file has no usable URL.', 'papyron-pdf'));
        $existing = get_posts(array('post_type' => 'papyron_pdf', 'post_status' => 'publish', 'posts_per_page' => 1,
            'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact, bounded duplicate-prevention lookup; one validated document is requested.
            'meta_key' => '_papyron_attachment_id', 'meta_value' => (string) $attachment_id));
        if ($existing) return array('id' => (int) $existing[0], 'reused' => true);

        $title = sanitize_text_field($title) ?: get_the_title($attachment_id);
        $post_id = wp_insert_post(array('post_type' => 'papyron_pdf', 'post_status' => 'publish', 'post_title' => $title), true);
        if (is_wp_error($post_id)) return $post_id;
        update_post_meta($post_id, '_papyron_attachment_id', $attachment_id);
        update_post_meta($post_id, '_papyron_document', array('pdf_url' => $url));
        Papyron_Covers::ensure_from_pdf($post_id, $attachment_id);
        return array('id' => $post_id, 'reused' => false);
    }

	/** Create a book from the editor, applying its post type and category capabilities. */
    public static function ajax_create_document() {
		if ( ! self::can_publish_book() || ! check_ajax_referer( 'papyron_pdf_inserter', 'nonce', false ) ) {
			wp_send_json_error( __( 'Not authorized.', 'papyron-pdf' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The inserter nonce was verified above.
		$category_id = isset( $_POST['category_id'] ) && is_scalar( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$assign_category = $category_id && term_exists( $category_id, Papyron_Categories::TAXONOMY );
		if ( $assign_category && ! current_user_can( 'assign_term', $category_id ) ) {
			wp_send_json_error( __( 'Not authorized.', 'papyron-pdf' ), 403 );
		}
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$title         = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$uploaded_id   = 0;
        if (!$attachment_id && !empty($_FILES['pdf_file']) && is_array($_FILES['pdf_file'])) {
            $filename = sanitize_file_name($_FILES['pdf_file']['name'] ?? '');
            if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'pdf') wp_send_json_error(__('Select a PDF file.', 'papyron-pdf'), 400);
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
			$uploaded_id = media_handle_upload(
				'pdf_file',
				0,
				array(),
				array(
					'test_form' => false,
					'mimes'     => array( 'pdf' => 'application/pdf' ),
				)
			);
            if (is_wp_error($uploaded_id)) wp_send_json_error($uploaded_id->get_error_message(), 400);
            if (get_post_mime_type($uploaded_id) !== 'application/pdf') {
                wp_delete_attachment($uploaded_id, true);
                wp_send_json_error(__('The file is not a PDF.', 'papyron-pdf'), 400);
            }
            $attachment_id = $uploaded_id;
        }
        $result = self::create_document($attachment_id, $title);
        if (is_wp_error($result)) {
            if ($uploaded_id) wp_delete_attachment($uploaded_id, true);
            wp_send_json_error($result->get_error_message(), 400);
        }
        if ($assign_category && !$result['reused']) {
            wp_set_object_terms($result['id'], $category_id, Papyron_Categories::TAXONOMY);
        }
        wp_send_json_success($result);
    }
}
