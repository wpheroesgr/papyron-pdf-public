<?php
defined('ABSPATH') || exit;

final class Papyron_Migration {
    private static $source_map = null;

    public static function clear_source_ids_cache($option) {
        if (is_string($option) && str_starts_with($option, 'real3dflipbook_')) wp_cache_delete('real3d_source_ids', 'papyron_migration');
    }

    public static function bump_cover_cache_generation($meta_id, $object_id, $meta_key) {
        unset($meta_id, $object_id);
        if ($meta_key !== '_thumbnail_id') return;
        $generation = (int) wp_cache_get('cover_generation', 'papyron_migration');
        wp_cache_set('cover_generation', $generation + 1, 'papyron_migration');
    }

    public static function register_menu() {
		$stoa = Papyron_PDF::uses_stoa_admin();
		$parent = $stoa ? 'admin.php' : 'edit.php?post_type=papyron_pdf';
		$hook = add_submenu_page($parent, __('Migration', 'papyron-pdf'), __('Migration', 'papyron-pdf'), 'manage_options', 'papyron-migration', array(__CLASS__, 'render_page'));
        add_action('admin_enqueue_scripts', function($current_hook) use ($hook) {
			if ($current_hook !== $hook) return;
            wp_enqueue_style('papyron-pdf-admin', PAPYRON_PDF_URL . 'assets/admin.css', array(), PAPYRON_PDF_BUILD);
            wp_enqueue_style('papyron-pdf-migration', PAPYRON_PDF_URL . 'assets/migration.css', array('papyron-pdf-admin'), PAPYRON_PDF_BUILD);
        });
    }

    private static function source_ids() {
        global $wpdb;
        $cached = wp_cache_get('real3d_source_ids', 'papyron_migration');
        if (is_array($cached)) return $cached;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Prefix discovery has no equivalent core API; the short result is cached below.
        $names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('real3dflipbook_') . '%'));
        $ids = array();
        foreach ($names as $name) {
            if (preg_match('/^real3dflipbook_([0-9]+)$/', $name, $match)) $ids[] = (int) $match[1];
        }
        sort($ids, SORT_NUMERIC);
        wp_cache_set('real3d_source_ids', $ids, 'papyron_migration', MINUTE_IN_SECONDS);
        return $ids;
    }

    public static function map($source_id) {
        if (null === self::$source_map) {
            self::$source_map = array();
            $posts = get_posts(array('post_type' => 'papyron_pdf', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids'));
            update_meta_cache('post', $posts);
            foreach ($posts as $post_id) {
                $mapped_source = absint(get_post_meta($post_id, '_papyron_real3d_id', true));
                if ( $mapped_source ) {
					self::$source_map[ $mapped_source ] = isset( self::$source_map[ $mapped_source ] ) ? -1 : (int) $post_id;
				}
            }
        }
        return self::$source_map[absint($source_id)] ?? 0;
    }

	/**
	 * Source post IDs by Real3D key for this operation.
	 *
	 * @var array|null
	 */
	private static $records;

	/** Refresh both sides before each preview, batch and rewrite. */
	private static function refresh() {
		self::$source_map = null;
		self::$records    = null;
	}

	/**
	 * Reject ambiguous or restricted source records before any automated change.
	 *
	 * @param int $key Real3D ID.
	 * @return array
	 */
	public static function decision( $key ) {
		$source  = get_option( 'real3dflipbook_' . $key );
		$blocked = array(
			'conflict' => true,
			'target'   => self::map( $key ),
		);
		if ( ! is_array( $source ) || empty( $source['pdfUrl'] ) || ! is_string( $source['pdfUrl'] ) ) {
			return $blocked + array( 'issue' => 'skipped' );
		}
		$settings = array_merge( (array) get_option( 'real3dflipbook_global', array() ), $source );
		if ( ! empty( $settings['protect'] ) || ! in_array( $settings['access'] ?? '', array( '', 'free', 'all', 'public', 'everyone' ), true ) ) {
			return $blocked + array( 'issue' => 'restricted' );
		}
		if ( isset( $source['id'] ) && (int) $source['id'] !== $key ) {
			return $blocked;
		}
		if ( null === self::$records ) {
			self::$records = array();

			$posts = get_posts(
				array(
					'post_type'   => 'r3d',
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'numberposts' => -1,
				)
			);
			foreach ( $posts as $post ) {
				$id = absint( get_post_meta( $post->ID, 'flipbook_id', true ) );
				if ( $id ) {
					self::$records[ $id ][] = $post->ID;
				}
			}
		}
		$records = self::$records[ $key ] ?? array();
		$linked  = absint( $source['post_id'] ?? 0 );
		$post_id = $linked ? $linked : ( $records[0] ?? 0 );
		if ( count( $records ) > 1 || ( $records && $post_id !== $records[0] ) ) {
			return $blocked;
		}
		if ( $post_id ) {
			$post   = get_post( $post_id );
			$stored = absint( get_post_meta( $post_id, 'flipbook_id', true ) );
			if ( $post && ( 'publish' !== $post->post_status || '' !== $post->post_password ) ) {
				return $blocked + array( 'issue' => 'restricted' );
			}
			if ( ! $post || 'r3d' !== $post->post_type || ( $stored && $stored !== $key ) ) {
				return $blocked;
			}
		}
		return Papyron_Migration_Identity::inspect( 'real3d:' . $key . ':' . $linked, $source['pdfUrl'], self::map( $key ) ) + array( 'post_id' => $post_id );
	}

    private static function source_button_enabled($value) {
        if (is_array($value)) $value = $value['enabled'] ?? false;
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private static function presentation_settings($source) {
        return array(
            'height' => min(1200, max(300, absint($source['height'] ?? 720))),
            'buttons' => array(
                'thumbnails' => self::source_button_enabled($source['btnThumbs'] ?? true),
                'zoom' => self::source_button_enabled($source['btnZoomIn'] ?? true) || self::source_button_enabled($source['btnZoomOut'] ?? true),
                'fullscreen' => self::source_button_enabled($source['btnExpand'] ?? true),
                'print' => self::source_button_enabled($source['btnPrint'] ?? false),
                'download' => self::source_button_enabled($source['btnDownloadPdf'] ?? true),
            ),
        );
    }

    private static function copy_article_cover($source_id, $document_id) {
        if (has_post_thumbnail($document_id)) return;
        global $wpdb;
        $old = '%[real3dflipbook id="' . (int) $source_id . '"]%';
        $new = '%[papyron_pdf id="' . (int) $document_id . '"]%';
        $generation = (int) wp_cache_get('cover_generation', 'papyron_migration');
        $cache_key = 'cover_posts_' . md5($old . '|' . $new . '|' . wp_cache_get_last_changed('posts') . '|' . $generation);
        $articles = wp_cache_get($cache_key, 'papyron_migration');
        if (false === $articles) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- A bounded shortcode-content lookup has no core equivalent; IDs are cached and every thumbnail is validated.
            $articles = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_password = '' AND (post_content LIKE %s OR post_content LIKE %s)", $old, $new));
            wp_cache_set($cache_key, $articles, 'papyron_migration', MINUTE_IN_SECONDS);
        }
        foreach ($articles as $article_id) {
            $cover_id = get_post_thumbnail_id($article_id);
			if ( ! $cover_id || ! wp_attachment_is_image( $cover_id ) || ! Papyron_PDF::attachment_can_be_embedded( $cover_id, $document_id ) ) {
				continue;
			}
            set_post_thumbnail($document_id, $cover_id);
            return;
        }
    }

    private static function occurrences() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Destructive migration preview must read current content; parsed results are request-local and must not become stale.
        $posts = $wpdb->get_results($wpdb->prepare("SELECT ID, post_type, post_status, post_password, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type NOT IN ('revision', 'attachment') AND post_status NOT IN ('trash', 'auto-draft')", '%' . $wpdb->esc_like('[real3dflipbook') . '%'));
        $items = array(); $total = 0; $unmapped = 0;
		$ready = 0;
        $pattern = '/' . get_shortcode_regex(array('real3dflipbook')) . '/s';
        foreach ($posts as $post) {
            if (!preg_match_all($pattern, $post->post_content, $matches, PREG_SET_ORDER)) continue;
            $count = 0;
            foreach ($matches as $match) {
                if (strtolower($match[2]) !== 'real3dflipbook' || ('[' === $match[1] && ']' === $match[6])) continue;
                $count++; $total++;
				if ( 'publish' === $post->post_status && '' === $post->post_password && self::shortcode_target( $match ) ) {
					++$ready;
				} else {
					++$unmapped;
				}
            }
            if ($count) $items[] = array('id' => (int) $post->ID, 'type' => $post->post_type, 'status' => $post->post_status, 'count' => $count);
        }
        return array('posts' => $items, 'total' => $total, 'unmapped' => $unmapped, 'ready' => $ready);
    }

	private static function shortcode_target( $shortcode ) {
		if ( 'real3dflipbook' !== strtolower( $shortcode[2] ) || ( '[' === $shortcode[1] && ']' === $shortcode[6] ) ) {
			return 0;
		}
		$atts = shortcode_parse_atts( $shortcode[3] );
		if ( empty( $atts['id'] ) || ! ctype_digit( (string) $atts['id'] ) ) {
			return 0;
		}
		$pair = self::decision( (int) $atts['id'] );
		if ( $pair['conflict'] || isset( $atts['pdf'] ) || isset( $atts['pdfurl'] ) ) {
			return 0;
		}
		$id = $pair['target'] ?? 0;
		$book = $id ? get_post( $id ) : null;
		return $book && ! Papyron_Availability::reason( $id ) ? $id : 0;
	}

    public static function render_page() {
        if (!current_user_can('manage_options')) return;
		self::refresh();
        $ids = self::source_ids(); $imported = 0;
        foreach ($ids as $id) if (self::map($id) > 0) $imported++;
        $scan = self::occurrences();
        wp_enqueue_script('papyron-migration', PAPYRON_PDF_URL . 'assets/migration.js', array(), PAPYRON_PDF_BUILD, true);
        $documents = get_posts(array('post_type' => 'papyron_pdf', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids'));
        $missing_covers = 0;
        foreach ($documents as $document_id) {
            if (!has_post_thumbnail($document_id)) $missing_covers++;
        }
        wp_add_inline_script('papyron-migration', 'window.papyronMigration=' . wp_json_encode(array(
            'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('papyron_migration'),
            'total' => count($ids), 'documents' => count($documents),
            'strings' => array(
                'requestFailed' => __('Request failed.', 'papyron-pdf'),
				/* translators: %d: newly saved redirect count. */
				'redirectsSaved' => __( 'New 301 redirects saved: %d. Refresh to review.', 'papyron-pdf' ),
                'startingImport' => __('Starting book import…', 'papyron-pdf'),
                /* translators: %s: comma-separated source book IDs that could not be imported. */
                'importIdsFailed' => __('Could not import IDs: %s', 'papyron-pdf'),
                /* translators: 1: processed books, 2: total books, 3: created books, 4: skipped books. */
                'importProgress' => __('Processed %1$d / %2$d; created %3$d; skipped %4$d.', 'papyron-pdf'),
                /* translators: %d: number of conflicting mappings. */
                'mappingConflicts' => __( 'Mappings requiring review: %d. Refresh the preview to check them.', 'papyron-pdf' ),
                /* translators: 1: created books, 2: skipped books. */
                'importDone' => __('Import finished. Created %1$d drafts; skipped %2$d. Review access rules before publishing the drafts.', 'papyron-pdf'),
                'confirmRewrite' => __('Replace eligible Real3D shortcodes with published Papyron books? Originals will be stored for rollback.', 'papyron-pdf'),
                'replacing' => __('Replacing mapped shortcodes…', 'papyron-pdf'),
                /* translators: %d: number of posts updated. */
                'rewriteDone' => __('Updated %d posts. Refresh this page to verify.', 'papyron-pdf'),
                'confirmRollback' => __('Restore content changed by Papyron migration? Later edits will be preserved.', 'papyron-pdf'),
                'restoring' => __('Restoring eligible posts…', 'papyron-pdf'),
                /* translators: 1: restored posts, 2: posts with later edits. */
                'rollbackDone' => __('Restored %1$d posts; %2$d had later edits and were left unchanged. Refresh this page to verify.', 'papyron-pdf'),
                'checkingCovers' => __('Checking missing covers…', 'papyron-pdf'),
                /* translators: 1: checked books, 2: total books, 3: generated covers, 4: skipped covers, 5: failed covers. */
                'coverProgress' => __('Checked %1$d / %2$d; generated %3$d; skipped %4$d; failed %5$d.', 'papyron-pdf'),
                /* translators: %s: comma-separated Papyron book IDs whose covers could not be generated. */
                'coverFailures' => __('Could not generate covers for Papyron IDs: %s.', 'papyron-pdf'),
                'refreshCovers' => __('Refresh this page to view the new count.', 'papyron-pdf'),
                /* translators: 1: generated covers, 2: skipped covers, 3: optional follow-up message. */
                'coverDone' => __('Cover check finished. Generated %1$d; skipped %2$d. %3$s', 'papyron-pdf'),
            ),
        )) . ';', 'before');
        echo '<div class="wrap papyron-migration-page"><header class="papyron-settings-hero"><div><span class="papyron-kicker">' . esc_html__('PAPYRON PDF / MIGRATION', 'papyron-pdf') . '</span><h1>' . esc_html__('Bring your books over', 'papyron-pdf') . '</h1><p>' . esc_html__('Move Real3D books into Papyron, update their shortcodes, and prepare missing covers. The original Real3D records are preserved.', 'papyron-pdf') . '</p></div><div class="papyron-hero-mark" aria-hidden="true">P</div></header>';
        echo '<div class="papyron-migration-stats">';
        self::metric(count($ids), __('Source books', 'papyron-pdf'), __('Real3D records found', 'papyron-pdf'));
        self::metric($imported, __('Imported books', 'papyron-pdf'), __('Already in Papyron', 'papyron-pdf'));
        /* translators: %d: number of legacy shortcodes found in posts and pages. */
        $legacy_shortcodes = sprintf(__('%d legacy shortcodes', 'papyron-pdf'), $scan['total']);
        self::metric(count($scan['posts']), __('Affected posts', 'papyron-pdf'), $legacy_shortcodes);
        self::metric($scan['unmapped'], __('Shortcodes needing review', 'papyron-pdf'), $scan['unmapped'] ? __('Review drafts and protected posts', 'papyron-pdf') : __('Ready for review', 'papyron-pdf'), $scan['unmapped'] > 0);
        echo '</div>';
        echo '<div class="papyron-migration-notice"><span aria-hidden="true">!</span><p>' . esc_html__('Run this on staging first and back up your site before changing post content. Review the affected posts below after importing.', 'papyron-pdf') . '</p></div>';
		foreach ( $ids as $key ) {
			Papyron_Migration_Identity::review( 'real3d', $key, self::decision( $key ) );
		}
		Papyron_Migration_Report::render( Papyron_Migration_Report::build( 'real3d', $ids ) );
		Papyron_Migration_Redirects::recovery();
		Papyron_Migration_Redirects::preview( Papyron_Migration_Redirects::real3d( $ids ), 'primary' );
        echo '<div class="papyron-migration-steps">';
        /* translators: 1: imported books, 2: total source books. */
        $import_status = sprintf(__('%1$d of %2$d imported', 'papyron-pdf'), $imported, count($ids));
        echo '<section class="papyron-admin-card papyron-migration-step"><div class="papyron-card-heading"><span class="papyron-migration-step-number">01</span><div><h2>' . esc_html__('Import PDF books', 'papyron-pdf') . '</h2><p>' . esc_html__('Start with the source records.', 'papyron-pdf') . '</p></div></div><div class="papyron-migration-step-body"><p>' . esc_html__('Import valid Real3D records as drafts. Review each book’s access rules before publishing it.', 'papyron-pdf') . '</p><span class="papyron-migration-step-status">' . esc_html($import_status) . '</span></div><div class="papyron-migration-step-footer"><button id="papyron-import" type="button" class="button button-primary"' . disabled(count($ids), 0, false) . '>' . esc_html__('Import Real3D books', 'papyron-pdf') . '</button></div></section>';
        /* translators: 1: legacy shortcodes found, 2: shortcodes without a matching imported book. */
        $rewrite_status = sprintf(__('%1$d found · %2$d need review', 'papyron-pdf'), $scan['total'], $scan['unmapped']);
        echo '<section class="papyron-admin-card papyron-migration-step"><div class="papyron-card-heading"><span class="papyron-migration-step-number">02</span><div><h2>' . esc_html__('Replace shortcodes', 'papyron-pdf') . '</h2><p>' . esc_html__('Connect existing posts to Papyron.', 'papyron-pdf') . '</p></div></div><div class="papyron-migration-step-body"><p>' . esc_html__('Replace references in public posts when their Papyron book is published and unlocked. Original content is saved for rollback.', 'papyron-pdf') . '</p><span class="papyron-migration-step-status">' . esc_html($rewrite_status) . '</span></div><div class="papyron-migration-step-footer"><button id="papyron-rewrite" type="button" class="button button-primary"' . disabled(!$scan['ready'], true, false) . '>' . esc_html__('Replace mapped shortcodes', 'papyron-pdf') . '</button></div></section>';
        /* translators: %d: number of PDF books without a cover image. */
        $cover_status = sprintf(__('%d books need covers', 'papyron-pdf'), $missing_covers);
        echo '<section class="papyron-admin-card papyron-migration-step"><div class="papyron-card-heading"><span class="papyron-migration-step-number">03</span><div><h2>' . esc_html__('Generate missing covers', 'papyron-pdf') . '</h2><p>' . esc_html__('Finish the visual library.', 'papyron-pdf') . '</p></div></div><div class="papyron-migration-step-body"><p>' . esc_html__('Create first-page thumbnails for PDFs without a featured image. Existing covers are never replaced.', 'papyron-pdf') . '</p><span class="papyron-migration-step-status">' . esc_html($cover_status) . '</span></div><div class="papyron-migration-step-footer"><button id="papyron-thumbnails" type="button" class="button button-primary"' . disabled($missing_covers, 0, false) . '>' . esc_html__('Generate missing covers', 'papyron-pdf') . '</button></div></section>';
        echo '</div>';
        echo '<div id="papyron-progress-panel" class="papyron-progress-panel" hidden><div class="papyron-progress-top"><strong>' . esc_html__('Migration activity', 'papyron-pdf') . '</strong><span id="papyron-progress-percent"></span></div><div class="papyron-progress-track" aria-hidden="true"><span id="papyron-progress-fill"></span></div><p id="papyron-progress" role="status" aria-live="polite"></p></div>';
        echo '<section class="papyron-admin-card papyron-migration-recovery"><div><span class="papyron-kicker">' . esc_html__('RECOVERY', 'papyron-pdf') . '</span><h2>' . esc_html__('Need to undo shortcode changes?', 'papyron-pdf') . '</h2><p>' . esc_html__('Restore posts that have not been edited since replacement. Later edits stay in place and are reported as conflicts.', 'papyron-pdf') . '</p></div><button id="papyron-rollback" type="button" class="button">' . esc_html__('Rollback shortcode replacements', 'papyron-pdf') . '</button></section>';
        echo '<section class="papyron-admin-card papyron-migration-posts"><div class="papyron-card-heading"><span class="papyron-card-icon" aria-hidden="true">▤</span><div><h2>' . esc_html__('Posts using the old shortcode', 'papyron-pdf') . '</h2><p>' . esc_html__('Review these posts before replacing references.', 'papyron-pdf') . '</p></div><a class="button papyron-migration-refresh" href="' . esc_url(admin_url('admin.php?page=papyron-migration')) . '">' . esc_html__('Refresh results', 'papyron-pdf') . '</a></div>';
        if (!$scan['posts']) {
            echo '<p class="papyron-migration-empty">' . esc_html__('No posts or pages currently contain the Real3D shortcode.', 'papyron-pdf') . '</p>';
        } else {
            echo '<div class="papyron-migration-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Post', 'papyron-pdf') . '</th><th>' . esc_html__('Type', 'papyron-pdf') . '</th><th>' . esc_html__('Status', 'papyron-pdf') . '</th><th>' . esc_html__('Shortcodes', 'papyron-pdf') . '</th></tr></thead><tbody>';
            foreach ($scan['posts'] as $item) {
                echo '<tr><td><a href="' . esc_url(get_edit_post_link($item['id'])) . '">' . esc_html(get_the_title($item['id'])) . '</a><span class="papyron-post-id">#' . esc_html($item['id']) . '</span></td><td>' . esc_html($item['type']) . '</td><td>' . esc_html($item['status']) . '</td><td>' . esc_html($item['count']) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
        Papyron_External_Migration::render();
        echo '</div>';
    }

    private static function metric($value, $label, $detail, $attention = false) {
        echo '<div class="papyron-migration-metric' . ( $attention ? ' is-attention' : '' ) . '"><strong>' . esc_html($value) . '</strong><span>' . esc_html($label) . '</span><small>' . esc_html($detail) . '</small></div>';
    }

    private static function authorize() {
        if (!current_user_can('manage_options') || !check_ajax_referer('papyron_migration', 'nonce', false)) wp_send_json_error(__('Not authorized', 'papyron-pdf'), 403);
    }

    public static function ajax_import_batch() {
        self::authorize();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() verifies the action-specific AJAX nonce immediately above.
        $offset = isset($_POST['offset']) ? max(0, absint($_POST['offset'])) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Authorized above, exact checkbox value only.
		$auto = isset( $_POST['papyron_auto'] ) && '1' === $_POST['papyron_auto'];
		wp_send_json_success( self::import_batch( $offset, $auto ) );
	}

	public static function import_batch( $offset, $auto = true ) {
		self::refresh();
        $ids = self::source_ids(); $slice = array_slice($ids, $offset, 10); $result = array('created' => 0, 'skipped' => 0, 'errors' => array());
		$rows = $auto ? Papyron_Migration_Redirects::real3d( $slice ) : array();
        foreach ($slice as $id) {
			$pair = self::decision( $id );
			if ( $pair['conflict'] ) {
				++$result['skipped'];
				$result['conflicts'][] = $id;
				continue;
			}
			$source   = get_option( 'real3dflipbook_' . $id );
			$existing = $pair['target'] ?? 0;
			Papyron_Migration_Identity::remember( $pair );
            if ($existing) {
                $document = get_post_meta($existing, '_papyron_document', true);
                if (!is_array($document)) $document = array();
                self::copy_article_cover($id, $existing);
                $pdf_id = absint(get_post_meta($existing, '_papyron_attachment_id', true));
                if (!$pdf_id && !empty($document['pdf_url'])) $pdf_id = attachment_url_to_postid($document['pdf_url']);
                if ($pdf_id && 'publish' === get_post_status($existing)) Papyron_Covers::ensure_from_pdf($existing, $pdf_id);
                $result['skipped']++;
                continue;
            }
			if ( ! is_array( $source ) || empty( $source['pdfUrl'] ) || ! is_string( $source['pdfUrl'] ) || ! wp_http_validate_url( $source['pdfUrl'] ) ) {
				++$result['skipped'];
				continue;
			}
			$attachment = attachment_url_to_postid( $source['pdfUrl'] );
			if ( $attachment && ! Papyron_PDF::attachment_can_be_embedded( $attachment ) ) {
				++$result['skipped'];
				continue;
			}
            $post_id = wp_insert_post(array('post_type' => 'papyron_pdf', 'post_status' => 'draft', 'post_title' => sanitize_text_field($source['name'] ?? 'PDF ' . $id)), true);
            if (is_wp_error($post_id)) { $result['errors'][] = $id; continue; }
            update_post_meta($post_id, '_papyron_real3d_id', $id);
            self::$source_map[$id] = (int) $post_id;
            update_post_meta($post_id, '_papyron_document', array_merge(array(
                'pdf_url'    => esc_url_raw($source['pdfUrl']),
                'start_page' => max(1, absint($source['startPage'] ?? 1)),
                'view_mode'  => sanitize_key($source['viewMode'] ?? 'flip'),
            ), self::presentation_settings($source)));
            wp_update_post(array('ID' => $post_id, 'post_content' => '[papyron_pdf id="' . $post_id . '"]'));
            if ($attachment) update_post_meta($post_id, '_papyron_attachment_id', $attachment);
			Papyron_Migration_Identity::remember( self::decision( $id ) );
            self::copy_article_cover($id, $post_id);
            $result['created']++;
        }
		$result['redirects'] = 0;
		foreach ( $rows as $key => $row ) {
			$pair = self::decision( $key );
			if ( ! $pair['conflict'] && ! empty( $pair['target'] ) ) {
				$result['redirects'] += Papyron_Migration_Redirects::capture( $row['paths'], $pair['target'] );
			}
		}
        $result['next'] = $offset + count($slice); $result['total'] = count($ids);
		return $result;
    }

    public static function ajax_generate_thumbnails() {
        self::authorize();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() verifies the action-specific AJAX nonce immediately above.
        $offset = isset($_POST['offset']) ? max(0, absint($_POST['offset'])) : 0;
        $ids = get_posts(array('post_type' => 'papyron_pdf', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC'));
        $result = array('generated' => 0, 'skipped' => 0, 'failed' => array());
        foreach (array_slice($ids, $offset, 2) as $id) {
            $document = get_post_meta($id, '_papyron_document', true);
            if (!is_array($document) || has_post_thumbnail($id)) { $result['skipped']++; continue; }
            $attachment = absint(get_post_meta($id, '_papyron_attachment_id', true));
            if (!$attachment && !empty($document['pdf_url'])) $attachment = attachment_url_to_postid($document['pdf_url']);
            if (!$attachment || get_post_mime_type($attachment) !== 'application/pdf') { $result['failed'][] = $id; continue; }
            if (Papyron_Covers::ensure_from_pdf($id, $attachment)) $result['generated']++;
            else $result['failed'][] = $id;
        }
        $result['next'] = $offset + min(2, max(0, count($ids) - $offset));
        $result['total'] = count($ids);
        wp_send_json_success($result);
    }

	/** Authorize and handle a request to replace eligible legacy shortcodes. */
    public static function ajax_rewrite_shortcodes() {
        self::authorize();
		wp_send_json_success( array( 'changed' => self::rewrite_shortcodes() ) );
	}

	/** Replace references to reviewed, public books in public posts. */
	public static function rewrite_shortcodes() {
		self::refresh();
        $scan = self::occurrences();
        $changed = 0; $pattern = '/' . get_shortcode_regex(array('real3dflipbook')) . '/s';
        foreach ($scan['posts'] as $item) {
			$post = get_post( $item['id'] );
			if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
				continue;
			}
			$previous_hash = get_post_meta( $post->ID, '_papyron_rewritten_hash', true );
			if ( '' !== $previous_hash && ( ! is_string( $previous_hash ) || ! hash_equals( $previous_hash, hash( 'sha256', $post->post_content ) ) ) ) {
				continue;
			}
            $new = preg_replace_callback($pattern, function($m) {
                $id = self::shortcode_target($m);
                return $id ? '[papyron_pdf id="' . $id . '"]' : $m[0];
            }, $post->post_content);
			if ( ! is_string( $new ) || $new === $post->post_content ) {
				continue;
			}
			if ( ! metadata_exists( 'post', $post->ID, '_papyron_original_content' ) ) {
				update_post_meta( $post->ID, '_papyron_original_content', wp_slash( $post->post_content ) );
			}
			$updated = wp_update_post( array( 'ID' => $post->ID, 'post_content' => wp_slash( $new ) ), true );
			if ( ! is_wp_error( $updated ) ) {
				update_post_meta( $post->ID, '_papyron_rewritten_hash', hash( 'sha256', (string) get_post_field( 'post_content', $post->ID, 'raw' ) ) );
				++$changed;
			}
        }
		return $changed;
    }

	/** Authorize and handle a request to roll back prior shortcode replacements. */
    public static function ajax_rollback_shortcodes() {
        self::authorize();
        $posts = get_posts(array('post_type' => 'any', 'post_status' => 'any', 'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Rollback intentionally enumerates only posts marked by the migration hash.
            'meta_key'                       => '_papyron_rewritten_hash'));
        $restored = 0; $conflicts = 0;
        foreach ($posts as $post) {
            $hash = get_post_meta($post->ID, '_papyron_rewritten_hash', true);
            if (!is_string($hash) || !hash_equals($hash, hash('sha256', $post->post_content))) { $conflicts++; continue; }
            $original = get_post_meta($post->ID, '_papyron_original_content', true);
            if (!is_string($original)) continue;
            $result = wp_update_post(array('ID' => $post->ID, 'post_content' => wp_slash($original)), true);
            if (!is_wp_error($result)) { delete_post_meta($post->ID, '_papyron_rewritten_hash'); delete_post_meta($post->ID, '_papyron_original_content'); $restored++; }
        }
        wp_send_json_success(array('restored' => $restored, 'conflicts' => $conflicts));
    }
}
