<?php
defined('ABSPATH') || exit;

final class Papyron_Admin_Experience {
    const DISMISSED_META = '_papyron_first_run_dismissed';

    public static function first_run_guide() {
        if (!current_user_can('edit_posts') || get_user_meta(get_current_user_id(), self::DISMISSED_META, true)) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || ($screen->post_type !== 'papyron_pdf' && $screen->id !== 'stoa_page_papyron-settings')) return;
        $published = wp_count_posts('papyron_pdf')->publish ?? 0;
        if ($published > 0) return;
        $dismiss = wp_nonce_url(admin_url('admin-post.php?action=papyron_dismiss_guide'), 'papyron_dismiss_guide');
        echo '<div class="notice notice-info papyron-first-run"><h2>' . esc_html__('Publish your first PDF book', 'papyron-pdf') . '</h2><ol>';
        echo '<li><a href="' . esc_url(admin_url('post-new.php?post_type=papyron_pdf')) . '">' . esc_html__('Create a Papyron PDF book', 'papyron-pdf') . '</a></li>';
        echo '<li>' . esc_html__('Choose or upload its source PDF.', 'papyron-pdf') . '</li><li>' . esc_html__('Publish the book and preview the reader.', 'papyron-pdf') . '</li>';
        echo '<li>' . esc_html__('Insert it with the Papyron block or its shortcode.', 'papyron-pdf') . '</li></ol>';
        echo '<p><a class="button" href="' . esc_url(admin_url('post-new.php?post_type=papyron_pdf')) . '">' . esc_html__('Create first book', 'papyron-pdf') . '</a> <a href="' . esc_url($dismiss) . '">' . esc_html__('Dismiss this guide', 'papyron-pdf') . '</a></p></div>';
    }

    public static function dismiss_guide() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'papyron-pdf' ), '', array( 'response' => 403 ) );
		}
        check_admin_referer('papyron_dismiss_guide');
        update_user_meta(get_current_user_id(), self::DISMISSED_META, '1');
        wp_safe_redirect(wp_get_referer() ?: admin_url('edit.php?post_type=papyron_pdf'));
        exit;
    }

    public static function diagnostics() {
        global $wp_rewrite;
        $upload = wp_upload_dir(null, false);
        $checks = array(
            __('Papyron public version', 'papyron-pdf') => PAPYRON_PDF_VERSION,
            __('Papyron internal build', 'papyron-pdf') => PAPYRON_PDF_BUILD,
            __('WordPress', 'papyron-pdf') => get_bloginfo('version'),
            __('PHP', 'papyron-pdf') => PHP_VERSION,
            __('PDF.js worker', 'papyron-pdf') => is_readable(PAPYRON_PDF_PATH . 'assets/pdf.worker.min.js') ? __('Available', 'papyron-pdf') : __('Missing', 'papyron-pdf'),
            __('Uploads', 'papyron-pdf') => empty($upload['error']) && wp_is_writable($upload['basedir']) ? __('Writable', 'papyron-pdf') : __('Needs attention', 'papyron-pdf'),
            __('Permalinks', 'papyron-pdf') => $wp_rewrite->using_permalinks() ? __('Enabled', 'papyron-pdf') : __('Plain', 'papyron-pdf'),
            __('REST API', 'papyron-pdf') => rest_url() ? __('Available', 'papyron-pdf') : __('Unavailable', 'papyron-pdf'),
        );
        $lines = array();
        foreach ($checks as $label => $value) $lines[] = $label . ': ' . $value;
        echo '<section id="papyron-help-diagnostics" class="papyron-settings-section"><div class="papyron-section-heading"><span class="papyron-section-number">03</span><div><h2>' . esc_html__('Help & safe diagnostics', 'papyron-pdf') . '</h2><p>' . esc_html__('Read-only checks. The report contains no paths, URLs, PDF names, user data, or external requests.', 'papyron-pdf') . '</p></div></div><div class="papyron-diagnostics">';
        echo '<dl>';
        foreach ($checks as $label => $value) echo '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html($value) . '</dd></div>';
        echo '</dl><textarea class="papyron-diagnostics-report" readonly aria-label="' . esc_attr__('Safe diagnostics report', 'papyron-pdf') . '">' . esc_textarea(implode("\n", $lines)) . '</textarea><p><button type="button" class="button" data-papyron-copy-diagnostics>' . esc_html__('Copy safe report', 'papyron-pdf') . '</button> <a href="' . esc_url(admin_url('site-health.php')) . '">' . esc_html__('Open Site Health', 'papyron-pdf') . '</a></p><p class="papyron-diagnostics-status" role="status" aria-live="polite"></p></div></section>';
    }
}
