<?php
defined('ABSPATH') || exit;

final class Papyron_Settings {
    public static function enqueue_assets($hook) {
        if (!in_array($hook, array('post.php', 'post-new.php'), true)) return;
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'papyron_pdf') return;
        wp_enqueue_media();
        wp_enqueue_script('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.js', array('jquery', 'media-views'), filemtime(PAPYRON_PDF_PATH . 'assets/admin.js'), true);
        wp_enqueue_style('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.css', array(), filemtime(PAPYRON_PDF_PATH . 'assets/admin.css'));
        wp_add_inline_script('papyron-pdf-admin', 'window.papyronAdmin=' . wp_json_encode(array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('papyron_pdf_upload'), 'strings' => self::admin_strings())) . ';', 'before');
    }

    public static function admin_strings() {
        return array(
            'custom' => __('Custom', 'papyron-pdf'),
            'global' => __('Global', 'papyron-pdf'),
            'selected' => __('PDF selected. Save the book to apply this change.', 'papyron-pdf'),
            'removed' => __('PDF removed from this book. Save to apply this change.', 'papyron-pdf'),
            'mediaUnavailable' => __('Media Library is unavailable.', 'papyron-pdf'),
            'selectPdf' => __('Select PDF', 'papyron-pdf'),
            'usePdf' => __('Use this PDF', 'papyron-pdf'),
            'selectPdfFile' => __('Select a PDF file.', 'papyron-pdf'),
            'dropPdfFile' => __('Drop a PDF file.', 'papyron-pdf'),
            /* translators: %s: name of the PDF file being uploaded. */
            'uploading' => __('Uploading %s...', 'papyron-pdf'),
            'uploadFailed' => __('Upload failed.', 'papyron-pdf'),
            'unsaved' => __('Unsaved changes', 'papyron-pdf'),
            'saved' => __('All changes are saved.', 'papyron-pdf'),
            'leaveWarning' => __('You have unsaved Papyron changes. Leave this page?', 'papyron-pdf'),
            'reportCopied' => __('Safe diagnostics copied.', 'papyron-pdf'),
            'reportCopyFailed' => __('Could not copy the report. Select and copy it manually.', 'papyron-pdf'),
        );
    }

    public static function ajax_upload_pdf() {
        if (!current_user_can('upload_files') || !check_ajax_referer('papyron_pdf_upload', 'nonce', false)) wp_send_json_error(__('Not authorized.', 'papyron-pdf'), 403);
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        if (!$post_id || get_post_type($post_id) !== 'papyron_pdf' || !current_user_can('edit_post', $post_id)) wp_send_json_error(__('Invalid document.', 'papyron-pdf'), 403);
        if (empty($_FILES['file']) || !is_array($_FILES['file'])) wp_send_json_error(__('No file was selected.', 'papyron-pdf'), 400);
        $name = sanitize_file_name($_FILES['file']['name'] ?? '');
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') wp_send_json_error(__('Select a PDF file.', 'papyron-pdf'), 400);
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment = media_handle_upload(
			'file',
			$post_id,
			array(),
			array(
				'test_form' => false,
				'mimes'     => array( 'pdf' => 'application/pdf' ),
			)
		);
        if (is_wp_error($attachment)) wp_send_json_error($attachment->get_error_message(), 400);
        if (get_post_mime_type($attachment) !== 'application/pdf') {
            wp_delete_attachment($attachment, true);
            wp_send_json_error(__('The uploaded file is not a PDF.', 'papyron-pdf'), 400);
        }
        wp_send_json_success(array('id' => $attachment, 'url' => wp_get_attachment_url($attachment), 'name' => get_the_title($attachment)));
    }

	/**
	 * Keep book controls directly under the title.
	 *
	 * @param WP_Post $post Edited post.
	 */
	public static function book_editor( $post ) {
		if ( 'papyron_pdf' === $post->post_type ) {
			self::render( $post );
		}
	}

    public static function render($post) {
        $d = get_post_meta($post->ID, '_papyron_document', true);
        if (!is_array($d)) $d = array();
        $global = Papyron_Global_Settings::get();
        $buttons = is_array($d['buttons'] ?? null) ? $d['buttons'] : array();
        wp_nonce_field('papyron_document_save', 'papyron_document_nonce');
        $pdf_id = absint(get_post_meta($post->ID, '_papyron_attachment_id', true));
        $pdf_url = $d['pdf_url'] ?? '';
        if ($pdf_id && get_post_mime_type($pdf_id) !== 'application/pdf') $pdf_id = 0;
        echo '<div class="papyron-document-admin"><section class="papyron-admin-card papyron-file-card"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">PDF</span><div><h2>' . esc_html__('Source PDF', 'papyron-pdf') . '</h2><p>' . esc_html__('Choose the file readers will see in this book.', 'papyron-pdf') . '</p></div></div><div id="papyron-pdf-picker" class="papyron-card-body" data-post-id="' . esc_attr($post->ID) . '">';
        echo '<input id="papyron_pdf_id" name="papyron_document[pdf_id]" type="hidden" value="' . esc_attr($pdf_id) . '">';
        echo '<input id="papyron_pdf_url" name="papyron_document[pdf_url]" type="hidden" value="' . esc_attr($pdf_url) . '">';
        echo '<div class="papyron-current-file"' . (!$pdf_url ? ' hidden' : '') . '><strong>' . esc_html__('PDF:', 'papyron-pdf') . '</strong> <a class="papyron-current-link" href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html($pdf_url ? wp_basename(wp_parse_url($pdf_url, PHP_URL_PATH)) : '') . '</a> <button type="button" class="button papyron-select-pdf">' . esc_html__('Replace PDF', 'papyron-pdf') . '</button> <button type="button" class="button papyron-remove-pdf">' . esc_html__('Remove PDF', 'papyron-pdf') . '</button></div>';
        echo '<div class="papyron-empty-file"' . ($pdf_url ? ' hidden' : '') . '><div class="papyron-dropzone" role="button" tabindex="0">' . esc_html__('Drag and drop a PDF here, or', 'papyron-pdf') . ' <span>' . esc_html__('choose a file', 'papyron-pdf') . '</span></div><button type="button" class="button papyron-select-pdf">' . esc_html__('Choose from Media Library', 'papyron-pdf') . '</button></div>';
        echo '<p class="description">' . esc_html__('Removing the PDF disconnects it from this book. The Media Library file remains available.', 'papyron-pdf') . '</p><p class="papyron-upload-status" role="status" aria-live="polite"></p></div></section>';
		Papyron_Books::preview( $post );
        echo '<div class="papyron-setting-intro"><div><span class="papyron-kicker">' . esc_html__('BOOK PREFERENCES', 'papyron-pdf') . '</span><h2>' . esc_html__('Make this PDF your own', 'papyron-pdf') . '</h2><p>' . esc_html__('Turn on a switch to replace the global value for this PDF. Turn it off to inherit the global setting again.', 'papyron-pdf') . '</p></div><a class="button" href="' . esc_url(admin_url('admin.php?page=papyron-settings')) . '">' . esc_html__('View global settings', 'papyron-pdf') . ' <span aria-hidden="true">↗</span></a></div>';
        echo '<section class="papyron-admin-card"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">▣</span><div><h2>' . esc_html__('Viewer & layout', 'papyron-pdf') . '</h2><p>' . esc_html__('Control how this PDF first appears.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        /* translators: %d: the globally configured starting page. */
        self::override_field('start_page', __('Starting page', 'papyron-pdf'), 'number', $d, $global, sprintf(__('Page %d', 'papyron-pdf'), (int) $global['start_page']));
        /* translators: %d: the globally configured viewer height in pixels. */
        self::override_field('height', __('Viewer height (px)', 'papyron-pdf'), 'number', $d, $global, sprintf(__('%d px', 'papyron-pdf'), (int) $global['height']));
        self::override_field('fit_mode', __('Initial page fit', 'papyron-pdf'), 'fit', $d, $global, $global['fit_mode'] === 'width' ? __('Fit width', 'papyron-pdf') : __('Fit entire page', 'papyron-pdf'));
		self::choice_override_field(
			'pdf_links',
			__( 'PDF links', 'papyron-pdf' ),
			$d,
			true,
			array(
				'1' => __( 'Enable links', 'papyron-pdf' ),
				'0' => __( 'Disable links', 'papyron-pdf' ),
			)
		);
        self::choice_override_field('resume_last_page', __('Continue from last page', 'papyron-pdf'), $d, !empty($global['resume_last_page']), array('1' => __('Remember position', 'papyron-pdf'), '0' => __('Always use starting page', 'papyron-pdf')));
        echo '</div></section><fieldset class="papyron-admin-card papyron-control-settings"><legend class="screen-reader-text">' . esc_html__('Navigation and controls', 'papyron-pdf') . '</legend><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">⌘</span><div><h2>' . esc_html__('Navigation & controls', 'papyron-pdf') . '</h2><p>' . esc_html__('Choose which actions appear in this book toolbar.', 'papyron-pdf') . '</p></div></div><div class="papyron-card-body">';
        foreach (array('thumbnails' => __('Page thumbnails', 'papyron-pdf'), 'zoom' => __('Zoom buttons', 'papyron-pdf'), 'fullscreen' => __('Fullscreen button', 'papyron-pdf'), 'search' => __('Search in PDF', 'papyron-pdf'), 'share' => __('Copy link to this page', 'papyron-pdf'), 'print' => __('Print button', 'papyron-pdf'), 'download' => __('Download PDF link', 'papyron-pdf')) as $key => $label) {
            self::choice_field('buttons][' . $key, $label, $buttons, $global['buttons'][$key] ? '1' : '0', array('1' => __('Show', 'papyron-pdf'), '0' => __('Hide', 'papyron-pdf')), $key);
        }
        echo '</div></fieldset><div class="papyron-shortcode-card"><div><strong>' . esc_html__('Embed this PDF', 'papyron-pdf') . '</strong><span>' . esc_html__('Use this shortcode in a post or page.', 'papyron-pdf') . '</span></div><code>[papyron_pdf id="' . esc_html($post->ID) . '"]</code></div></div>';
    }

    private static function override_field($key, $label, $type, $document, $global, $global_label) {
        $custom = array_key_exists($key, $document);
        $id = 'papyron_' . $key;
        $toggle_id = $id . '_override';
        $panel_id = $id . '_custom';
        $value = $custom ? $document[$key] : $global[$key];
        /* translators: %s: the name of a book setting, such as Starting page. */
        $switch_label = sprintf(__('Use a custom %s for this PDF', 'papyron-pdf'), $label);
        /* translators: %s: the current global default for this book setting. */
        $global_default_label = sprintf(__('Global default: %s', 'papyron-pdf'), $global_label);
        echo '<div class="papyron-setting-row' . ($custom ? ' is-custom' : '') . '" data-papyron-setting="' . esc_attr($key) . '">';
        echo '<input class="papyron-override-toggle" id="' . esc_attr($toggle_id) . '" type="checkbox" name="papyron_document[override][' . esc_attr($key) . ']" value="1" data-papyron-override="' . esc_attr($id) . '" aria-controls="' . esc_attr($panel_id) . '"' . checked($custom, true, false) . '>';
        echo '<div class="papyron-setting-summary"><span class="papyron-setting-copy"><strong>' . esc_html($label) . '</strong><span class="papyron-default-note">' . esc_html($global_default_label) . '</span></span><span class="papyron-setting-switch"><span class="papyron-source-badge"><span class="papyron-source-global">' . esc_html__('Global', 'papyron-pdf') . '</span><span class="papyron-source-custom">' . esc_html__('Custom', 'papyron-pdf') . '</span></span><label for="' . esc_attr($toggle_id) . '"><span class="papyron-switch-track" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($switch_label) . '</span></label></span></div>';
        echo '<div class="papyron-setting-action" id="' . esc_attr($panel_id) . '">';
        if ($type === 'fit') {
            echo '<label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html($label) . '</label><select id="' . esc_attr($id) . '" name="papyron_document[' . esc_attr($key) . ']"><option value="page"' . selected($value, 'page', false) . '>' . esc_html__('Fit entire page', 'papyron-pdf') . '</option><option value="width"' . selected($value, 'width', false) . '>' . esc_html__('Fit width', 'papyron-pdf') . '</option></select>';
        } else {
            echo '<label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html($label) . '</label><input id="' . esc_attr($id) . '" name="papyron_document[' . esc_attr($key) . ']" type="' . esc_attr($type) . '" ' . ($key === 'start_page' ? 'min="1"' : ($key === 'height' ? 'min="300" max="1200"' : '')) . ' value="' . esc_attr($value) . '">';
        }
        echo '</div></div>';
    }

    private static function choice_field($key, $label, $document, $global_value, $choices, $document_key = null) {
        $document_key = $document_key ?? $key;
        $custom = array_key_exists($document_key, $document);
        $value = $custom ? (is_bool($document[$document_key]) ? ($document[$document_key] ? '1' : '0') : (string) $document[$document_key]) : $global_value;
        $id = 'papyron_' . str_replace('][', '_', $key);
        $toggle_id = $id . '_override';
        $panel_id = $id . '_custom';
        /* translators: %s: the name of a toolbar setting, such as Download PDF link. */
        $switch_label = sprintf(__('Use a custom %s for this PDF', 'papyron-pdf'), $label);
        /* translators: %s: the current global default choice for this book setting. */
        $global_default_label = sprintf(__('Global default: %s', 'papyron-pdf'), $choices[$global_value]);
        echo '<div class="papyron-setting-row' . ($custom ? ' is-custom' : '') . '" data-papyron-setting="' . esc_attr($document_key) . '">';
        echo '<input class="papyron-override-toggle" id="' . esc_attr($toggle_id) . '" type="checkbox" name="papyron_document[override][buttons][' . esc_attr($document_key) . ']" value="1" data-papyron-override="' . esc_attr($id) . '" aria-controls="' . esc_attr($panel_id) . '"' . checked($custom, true, false) . '>';
        echo '<div class="papyron-setting-summary"><span class="papyron-setting-copy"><strong>' . esc_html($label) . '</strong><span class="papyron-default-note">' . esc_html($global_default_label) . '</span></span><span class="papyron-setting-switch"><span class="papyron-source-badge"><span class="papyron-source-global">' . esc_html__('Global', 'papyron-pdf') . '</span><span class="papyron-source-custom">' . esc_html__('Custom', 'papyron-pdf') . '</span></span><label for="' . esc_attr($toggle_id) . '"><span class="papyron-switch-track" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($switch_label) . '</span></label></span></div>';
        echo '<div class="papyron-setting-action" id="' . esc_attr($panel_id) . '">';
        echo '<label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html($label) . '</label><select id="' . esc_attr($id) . '" name="papyron_document[' . esc_attr($key) . ']">';
        /* translators: %s: a selectable value, such as Show or Hide. */
        foreach ($choices as $choice => $text) echo '<option value="' . esc_attr($choice) . '"' . selected($value, (string) $choice, false) . '>' . sprintf(esc_html__('%s for this PDF', 'papyron-pdf'), esc_html($text)) . '</option>';
        echo '</select></div></div>';
    }

    private static function choice_override_field($key, $label, $document, $global_value, $choices) {
        $custom = array_key_exists($key, $document);
        $value = $custom ? (!empty($document[$key]) ? '1' : '0') : ($global_value ? '1' : '0');
        $id = 'papyron_' . $key;
        $toggle_id = $id . '_override';
        $panel_id = $id . '_custom';
        /* translators: %s: the current global default for this book setting. */
        $global_default_label = sprintf(__('Global default: %s', 'papyron-pdf'), $choices[$global_value ? '1' : '0']);
        /* translators: %s: the name of a book setting, such as Continue from last page. */
        $switch_label = sprintf(__('Use a custom %s for this PDF', 'papyron-pdf'), $label);
        echo '<div class="papyron-setting-row' . ($custom ? ' is-custom' : '') . '" data-papyron-setting="' . esc_attr($key) . '">';
        echo '<input class="papyron-override-toggle" id="' . esc_attr($toggle_id) . '" type="checkbox" name="papyron_document[override][' . esc_attr($key) . ']" value="1" data-papyron-override="' . esc_attr($id) . '" aria-controls="' . esc_attr($panel_id) . '"' . checked($custom, true, false) . '>';
        echo '<div class="papyron-setting-summary"><span class="papyron-setting-copy"><strong>' . esc_html($label) . '</strong><span class="papyron-default-note">' . esc_html($global_default_label) . '</span></span><span class="papyron-setting-switch"><span class="papyron-source-badge"><span class="papyron-source-global">' . esc_html__('Global', 'papyron-pdf') . '</span><span class="papyron-source-custom">' . esc_html__('Custom', 'papyron-pdf') . '</span></span><label for="' . esc_attr($toggle_id) . '"><span class="papyron-switch-track" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($switch_label) . '</span></label></span></div>';
        echo '<div class="papyron-setting-action" id="' . esc_attr($panel_id) . '"><label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html($label) . '</label><select id="' . esc_attr($id) . '" name="papyron_document[' . esc_attr($key) . ']">';
        foreach ($choices as $choice => $text) echo '<option value="' . esc_attr($choice) . '"' . selected($value, $choice, false) . '>' . esc_html($text) . '</option>';
        echo '</select></div></div>';
    }

    public static function save($post_id) {
		if ( ! isset( $_POST['papyron_document_nonce'] ) ||
			! is_string( $_POST['papyron_document_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['papyron_document_nonce'] ) ), 'papyron_document_save' ) ) {
			return;
		}
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nested settings array is unslashed here; each known field is sanitized and bounded below before storage.
        $input = isset($_POST['papyron_document']) && is_array($_POST['papyron_document']) ? wp_unslash($_POST['papyron_document']) : array();
        $old = get_post_meta($post_id, '_papyron_document', true);
        if (!is_array($old)) $old = array();
		$previous_pdf = absint( get_post_meta( $post_id, '_papyron_attachment_id', true ) );
		$attachment   = absint( $input['pdf_id'] ?? 0 );
        if ($attachment && get_post_mime_type($attachment) === 'application/pdf') {
            $old['pdf_url'] = esc_url_raw(wp_get_attachment_url($attachment), array('http', 'https'));
            update_post_meta($post_id, '_papyron_attachment_id', $attachment);
        } else {
            $pdf_url = isset($input['pdf_url']) && is_string($input['pdf_url']) ? $input['pdf_url'] : '';
            $old['pdf_url'] = esc_url_raw($pdf_url, array('http', 'https'));
            $attachment = $old['pdf_url'] ? attachment_url_to_postid($old['pdf_url']) : 0;
            if ($attachment && get_post_mime_type($attachment) === 'application/pdf') update_post_meta($post_id, '_papyron_attachment_id', $attachment);
            else { $attachment = 0; delete_post_meta($post_id, '_papyron_attachment_id'); }
        }
        unset($old['thumbnail_url']);
        $overrides = is_array($input['override'] ?? null) ? $input['override'] : array();
        foreach (array('start_page', 'height', 'fit_mode', 'resume_last_page', 'pdf_links') as $key) {
            if (empty($overrides[$key])) { unset($old[$key]); continue; }
            if ($key === 'start_page') $old[$key] = max(1, absint($input[$key] ?? 1));
            if ($key === 'height') $old[$key] = min(1200, max(300, absint($input[$key] ?? 720)));
            if ($key === 'fit_mode') $old[$key] = in_array($input[$key] ?? '', array('page', 'width'), true) ? $input[$key] : 'page';
			if ( 'pdf_links' === $key ) {
				$old[ $key ] = isset( $input[ $key ] ) && '1' === $input[ $key ];
			}
            if ($key === 'resume_last_page') $old[$key] = isset($input[$key]) && (string) $input[$key] === '1';
        }
        unset($old['rtl'], $old['toolbar_theme'], $old['background_color']);
        if (!is_array($old['buttons'] ?? null)) $old['buttons'] = array();
        $input_buttons    = is_array($input['buttons'] ?? null) ? $input['buttons'] : array();
        $button_overrides = is_array($overrides['buttons'] ?? null) ? $overrides['buttons'] : array();
        foreach (array('thumbnails', 'zoom', 'fullscreen', 'search', 'share', 'print', 'download') as $key) {
            if (empty($button_overrides[$key])) { unset($old['buttons'][$key]); continue; }
            $value = $input_buttons[$key] ?? '';
            if (in_array($value, array('0', '1'), true)) $old['buttons'][$key] = $value === '1';
        }
        if (!$old['buttons']) unset($old['buttons']);
        update_post_meta($post_id, '_papyron_document', $old);
		Papyron_Books::save_redirects( $post_id );
		$selected_cover = isset( $_POST['_thumbnail_id'] ) ? (int) $_POST['_thumbnail_id'] : 0;
		Papyron_Covers::refresh( $post_id, $previous_pdf, $attachment, $selected_cover );
    }
}
