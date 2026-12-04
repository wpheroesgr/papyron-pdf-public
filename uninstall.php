<?php
/**
 * Remove Papyron preferences and caches when WordPress uninstalls the plugin.
 *
 * @package Papyron_PDF
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete settings and cached migration discovery for the current site.
 */
function papyron_pdf_delete_site_settings() {
	delete_option( 'papyron_pdf_global' );
	delete_option( 'papyron_pdf_schema_version' );
	delete_option( 'papyron_pdf_category_rewrite_ready' );

	if ( wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'papyron_migration' );
	} else {
		wp_cache_delete( 'real3d_source_ids', 'papyron_migration' );
		wp_cache_delete( 'cover_generation', 'papyron_migration' );
		// The remaining cover lookup entries expire after one minute.
	}
}

// Keep books, categories, attachments, and content metadata, including migration rollback data.
if ( is_multisite() ) {
	$batch_size = 100;
	$offset     = 0;
	do {
		$site_ids = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => $batch_size,
				'offset'  => $offset,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			papyron_pdf_delete_site_settings();
			restore_current_blog();
		}
		$received = count( $site_ids );
		$offset  += $received;
	} while ( $received === $batch_size );
} else {
	papyron_pdf_delete_site_settings();
}

delete_metadata( 'user', 0, '_papyron_first_run_dismissed', '', true );
delete_metadata( 'user', 0, '_papyron_settings_import_preview', '', true );
