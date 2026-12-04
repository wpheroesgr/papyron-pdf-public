<?php
defined('ABSPATH') || exit;

final class Papyron_Theme_Compat {
    private static $block_footer = '';

    public static function open() {
        if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
            get_header();
            return;
        }

        // Render both template parts before wp_head() so their blocks can enqueue assets.
        ob_start();
        block_header_area();
        $header = ob_get_clean();
        ob_start();
        block_footer_area();
        self::$block_footer = ob_get_clean();
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
        wp_body_open();
        echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-rendered block template part.
    }

    public static function close() {
        if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
            get_footer();
            return;
        }

        echo self::$block_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-rendered block template part.
        self::$block_footer = '';
        wp_footer();
        ?>
</body>
</html>
<?php
    }
}
