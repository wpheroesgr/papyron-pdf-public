<?php
defined('ABSPATH') || exit;

final class Papyron_Settings_Transfer {
    private const PREVIEW_META = '_papyron_settings_import_preview';

    private static function guard($action) {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to manage these settings.', 'papyron-pdf'), '', array('response' => 403));
        check_admin_referer($action);
    }

    private static function redirect($status) {
        wp_safe_redirect(add_query_arg('papyron_transfer', $status, admin_url('admin.php?page=papyron-settings#papyron-settings-transfer')));
        exit;
    }

    public static function export() {
        self::guard('papyron_export_settings');
        $payload = array(
            'format' => 'papyron-pdf-settings',
            'schema' => 1,
            'settings' => Papyron_Global_Settings::sanitize(Papyron_Global_Settings::get()),
        );
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="papyron-settings.json"');
        header('X-Content-Type-Options: nosniff');
        wp_send_json($payload, 200, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function preview() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to manage these settings.', 'papyron-pdf'), '', array('response' => 403));
        check_admin_referer('papyron_preview_settings');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action-specific nonce is verified immediately above.
        if (empty($_FILES['settings_file']) || !is_array($_FILES['settings_file'])) self::redirect('invalid');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; raw PHP upload metadata is type/size/upload validated before use.
        $file = $_FILES['settings_file'];
        $error = isset($file['error']) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_NO_FILE;
        $size = isset($file['size']) && is_int($file['size']) ? $file['size'] : 0;
        $tmp_name = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
        if ($error !== UPLOAD_ERR_OK || $size > 131072 || $size < 2 || !is_uploaded_file($tmp_name)) self::redirect('invalid');
        $raw = file_get_contents($tmp_name);
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['format'] ?? '') !== 'papyron-pdf-settings' || ($data['schema'] ?? 0) !== 1 || !isset($data['settings']) || !is_array($data['settings'])) self::redirect('invalid');
        $expected = Papyron_Global_Settings::defaults();
        $optional_defaults = array('library_open_animation' => $expected['library_open_animation']);
        $data['settings'] = array_merge($optional_defaults, $data['settings']);
        foreach (array_keys($expected) as $key) {
            if (!array_key_exists($key, $data['settings'])) self::redirect('invalid');
            if ($key !== 'buttons' && !is_scalar($data['settings'][$key])) self::redirect('invalid');
        }
        if (!is_array($data['settings']['buttons'])) self::redirect('invalid');
        foreach (array_keys($expected['buttons']) as $key) {
            if (!in_array($key, array('search', 'share'), true) && !array_key_exists($key, $data['settings']['buttons'])) self::redirect('invalid');
        }
        $data['settings']['buttons'] = array_merge($expected['buttons'], $data['settings']['buttons']);
        $sanitized = Papyron_Global_Settings::sanitize($data['settings']);
        update_user_meta(get_current_user_id(), self::PREVIEW_META, array('settings' => $sanitized, 'time' => time()));
        self::redirect('preview');
    }

    public static function apply() {
        self::guard('papyron_apply_settings');
        $candidate = get_user_meta(get_current_user_id(), self::PREVIEW_META, true);
        if (!is_array($candidate) || !is_array($candidate['settings'] ?? null) || time() - absint($candidate['time'] ?? 0) > HOUR_IN_SECONDS) self::redirect('expired');
        update_option(Papyron_Global_Settings::OPTION, Papyron_Global_Settings::sanitize($candidate['settings']));
        delete_user_meta(get_current_user_id(), self::PREVIEW_META);
        self::redirect('applied');
    }

    public static function render() {
        $candidate = get_user_meta(get_current_user_id(), self::PREVIEW_META, true);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice selection; it changes no state.
        $status = isset($_GET['papyron_transfer']) ? sanitize_key(wp_unslash($_GET['papyron_transfer'])) : '';
        $notices = array('invalid' => __('The settings file is invalid or incomplete.', 'papyron-pdf'), 'expired' => __('The import preview expired. Upload the file again.', 'papyron-pdf'), 'applied' => __('Papyron settings imported.', 'papyron-pdf'));
        echo '<section id="papyron-settings-transfer" class="papyron-settings-section"><div class="papyron-section-heading"><span class="papyron-section-number">03</span><div><h2>' . esc_html__('Move settings between sites', 'papyron-pdf') . '</h2><p>' . esc_html__('Export a JSON file and preview its values before importing on another site. Books and uploaded files are not included.', 'papyron-pdf') . '</p></div></div>';
        if (isset($notices[$status])) echo '<div class="notice notice-info inline"><p>' . esc_html($notices[$status]) . '</p></div>';
        echo '<div class="papyron-settings-grid"><section class="papyron-admin-card"><div class="papyron-card-heading"><div><h3>' . esc_html__('Export', 'papyron-pdf') . '</h3></div></div><div class="papyron-card-body"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="papyron_export_settings">';
        wp_nonce_field('papyron_export_settings');
        submit_button(__('Download settings JSON', 'papyron-pdf'), 'secondary', 'submit', false);
        echo '</form></div></section><section class="papyron-admin-card"><div class="papyron-card-heading"><div><h3>' . esc_html__('Import', 'papyron-pdf') . '</h3></div></div><div class="papyron-card-body"><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="papyron_preview_settings">';
        wp_nonce_field('papyron_preview_settings');
        echo '<label for="papyron-settings-file">' . esc_html__('Choose a Papyron settings JSON file', 'papyron-pdf') . '</label> <input id="papyron-settings-file" type="file" name="settings_file" accept="application/json,.json" required> ';
        submit_button(__('Preview import', 'papyron-pdf'), 'secondary', 'submit', false);
        echo '</form></div></section></div>';
        if (is_array($candidate) && is_array($candidate['settings'] ?? null) && time() - absint($candidate['time'] ?? 0) <= HOUR_IN_SECONDS) {
            $current = Papyron_Global_Settings::get();
            $changes = array();
            foreach ($candidate['settings'] as $key => $value) if ($value !== ($current[$key] ?? null)) $changes[] = $key;
            echo '<section class="papyron-admin-card"><div class="papyron-card-body"><h3>' . esc_html__('Import preview', 'papyron-pdf') . '</h3><p>' . esc_html(sprintf(
                /* translators: %d: number of settings that will change. */
                __('%d settings will change.', 'papyron-pdf'), count($changes))) . '</p>';
            if ($changes) {
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Setting', 'papyron-pdf') . '</th><th>' . esc_html__('Current', 'papyron-pdf') . '</th><th>' . esc_html__('Imported', 'papyron-pdf') . '</th></tr></thead><tbody>';
                foreach ($changes as $key) {
                    $before = $current[$key] ?? null; $after = $candidate['settings'][$key];
                    echo '<tr><th>' . esc_html($key) . '</th><td>' . esc_html(self::display_value($before)) . '</td><td>' . esc_html(self::display_value($after)) . '</td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="papyron_apply_settings">';
            wp_nonce_field('papyron_apply_settings');
            submit_button(__('Apply imported settings', 'papyron-pdf'), 'primary', 'submit', false);
            echo '</form></div></section>';
        }
        echo '</section>';
    }

    private static function display_value($value) {
        if (is_array($value)) return implode(', ', array_map(static fn($key, $item) => $key . ': ' . ($item ? __('On', 'papyron-pdf') : __('Off', 'papyron-pdf')), array_keys($value), $value));
        if (is_bool($value)) return $value ? __('On', 'papyron-pdf') : __('Off', 'papyron-pdf');
        return (string) $value;
    }
}
