<?php
defined('ABSPATH') || exit;

final class Papyron_External_Migration {
    private static $target_map = null;

    private static function sources() {
        return array(
            'pdf_embedder' => array('label' => 'PDF Embedder', 'tags' => array('pdf-embedder'), 'adapter' => 'Papyron_PDF_Embedder_Adapter'),
            'flowpaper' => array('label' => 'FlowPaper', 'tags' => array('flipbook'), 'adapter' => 'Papyron_FlowPaper_Adapter'),
            'dearflip' => array('label' => 'DearFlip', 'tags' => array('dflip'), 'adapter' => 'Papyron_DearFlip_Adapter', 'records' => 'dflip'),
            'pdfjs_viewer' => array('label' => 'PDF.js Viewer', 'tags' => array('pdfjs-viewer'), 'adapter' => 'Papyron_PDFJS_Viewer_Adapter'),
            'wonder_pdf' => array('label' => 'Wonder PDF Embed', 'tags' => array('wonderplugin_pdf', 'wonder_pdf'), 'adapter' => 'Papyron_Wonder_PDF_Adapter'),
            'embedpress_pdf' => array('label' => 'EmbedPress PDF', 'tags' => array('embedpress_pdf'), 'blocks' => array('embedpress/embedpress-pdf'), 'adapter' => 'Papyron_EmbedPress_PDF_Adapter'),
            'pdf_poster' => array('label' => 'PDF Poster', 'tags' => array('pdf_embed', 'pdf'), 'blocks' => array('pdfp/pdfposter', 'meta-box/document-embedder'), 'adapter' => 'Papyron_PDF_Poster_Adapter', 'records' => 'pdfposter', 'record_tag' => 'pdf'),
        );
    }

    private static function source($value) {
        $source = is_string($value) ? sanitize_key($value) : '';
        if (!isset(self::sources()[$source])) wp_die(esc_html__('Unknown migration source.', 'papyron-pdf'), '', array('response' => 400));
        return $source;
    }

    private static function guard($action) {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Not authorized.', 'papyron-pdf'), '', array('response' => 403));
        check_admin_referer($action);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action-specific nonce is verified immediately above.
        $source = isset($_POST['source']) && is_string($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : '';
        return self::source($source);
    }

    private static function target($source, $key) {
        if (null === self::$target_map) {
            self::$target_map = array();
            foreach (self::post_ids('papyron_pdf') as $id) {
                $hash = get_post_meta($id, '_papyron_external_key', true);
                if ( is_string( $hash ) && '' !== $hash ) {
					self::$target_map[ $hash ] = isset( self::$target_map[ $hash ] ) ? -1 : (int) $id;
				}
            }
        }
        return self::$target_map[hash('sha256', $source . '|' . $key)] ?? 0;
    }

    private static function post_ids($post_type) {
        $ids = array(); $page = 1; $batch_size = 500;
        do {
            $batch = get_posts(array('post_type' => $post_type, 'post_status' => 'any', 'posts_per_page' => $batch_size, 'paged' => $page,
                'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true, 'update_post_meta_cache' => true, 'update_post_term_cache' => false));
            $ids = array_merge($ids, $batch); $page++;
        } while (count($batch) === $batch_size);
        return $ids;
    }

	private static function published_target( $source, $book ) {
		$id = $book ? self::target( $source, $book['key'] ) : 0;
		if ( ! $id || self::decision( $source, $book )['conflict'] ) {
			return 0;
		}
		return Papyron_Availability::reason( $id ) ? 0 : $id;
	}

    private static function resolve($source, $atts, $content = '', $tag = '') {
        if (!is_array($atts)) return null;
        $adapter = self::sources()[$source]['adapter'] ?? null;
        if (!$adapter) return null;
        $reference = $adapter::extract($atts, is_string($content) ? $content : '', is_string($tag) ? $tag : '');
        if (!empty($reference['restricted'])) return null;
        $key = $reference['key'] ?? ''; $url = $reference['url'] ?? ''; $title = $reference['title'] ?? '';
        if (!is_string($url) || !wp_http_validate_url($url)) return null;
        $path = wp_parse_url($url, PHP_URL_PATH);
        $attachment = attachment_url_to_postid($url);
		if ( $attachment && ! Papyron_PDF::attachment_can_be_embedded( $attachment ) ) {
			return null;
		}
        if ((!is_string($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') && (!$attachment || get_post_mime_type($attachment) !== 'application/pdf')) return null;
        $url = esc_url_raw($url, array('http', 'https'));
        if (!$key) $key = 'url:' . $url;
        if (!$title) $title = sanitize_text_field(rawurldecode(pathinfo((string) $path, PATHINFO_FILENAME)));
        if (!$title) $title = __('Imported PDF', 'papyron-pdf');
        $cover = isset($reference['cover']) ? absint($reference['cover']) : 0;
		if ( $cover && ( ! wp_attachment_is_image( $cover ) || ! Papyron_PDF::attachment_can_be_embedded( $cover ) ) ) {
			$cover = 0;
		}
        return array('key' => $key, 'url' => $url, 'title' => $title, 'attachment' => $attachment, 'cover' => $cover);
    }

    private static function candidate_posts($source) {
        global $wpdb;
        $config = self::sources()[$source];
        $markers = array();
        foreach ($config['tags'] as $tag) $markers[] = '[' . $tag;
        foreach ($config['blocks'] ?? array() as $block) $markers[] = '<!-- wp:' . $block;
        if (!$markers) return array();
        $posts = array(); $batch_size = 500;
        foreach ($markers as $marker) {
            $last_id = 0;
            do {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration must inspect current source content; keyset pagination keeps each uncached query bounded.
                $batch = $wpdb->get_results($wpdb->prepare("SELECT ID, post_content, post_status, post_password FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('revision','attachment','pdfposter') AND post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s ORDER BY ID ASC LIMIT %d", $last_id, '%' . $wpdb->esc_like($marker) . '%', $batch_size));
                foreach ($batch as $post) {
                    $posts[$post->ID] = $post;
                    $last_id = (int) $post->ID;
                }
            } while (count($batch) === $batch_size);
        }
        ksort($posts, SORT_NUMERIC);
        return array_values($posts);
    }

    private static function block_references($source, $blocks) {
        $references = array();
        $names = self::sources()[$source]['blocks'] ?? array();
        foreach ($blocks as $block) {
            if (in_array($block['blockName'] ?? '', $names, true)) {
                $references[] = self::resolve($source, $block['attrs'] ?? array(), '', $block['blockName']);
            }
            if (!empty($block['innerBlocks'])) $references = array_merge($references, self::block_references($source, $block['innerBlocks']));
        }
        return $references;
    }

    private static function block_count($source, $blocks) {
        $count = 0; $names = self::sources()[$source]['blocks'] ?? array();
        foreach ($blocks as $block) {
            if (in_array($block['blockName'] ?? '', $names, true)) $count++;
            if (!empty($block['innerBlocks'])) $count += self::block_count($source, $block['innerBlocks']);
        }
        return $count;
    }

	/**
	 * Recheck the record behind an ID when applying an earlier scan.
	 *
	 * @param string $source Provider slug.
	 * @param array  $book Resolved reference.
	 * @return array
	 */
	private static function decision( $source, $book ) {
		if ( 'dearflip' !== $source || ! str_starts_with( $book['key'], 'id:' ) ) {
			return array( 'conflict' => self::target( $source, $book['key'] ) < 0 );
		}

		$current = self::resolve( $source, array( 'id' => substr( $book['key'], 3 ) ) );
		if ( ! $current || $current['url'] !== $book['url'] ) {
			return array( 'conflict' => true );
		}
		return Papyron_Migration_Identity::inspect( $source . ':' . $book['key'], $book['url'], self::target( $source, $book['key'] ) );
	}

    public static function scan($source) {
		self::$target_map = null;
        if (!isset(self::sources()[$source])) return array('books' => array(), 'posts' => array(), 'shortcodes' => 0, 'unresolved' => 0);
        $config = self::sources()[$source]; $tags = $config['tags'];
        $posts = self::candidate_posts($source);
        $pattern = '/' . get_shortcode_regex($tags) . '/s';
        $result = array('books' => array(), 'posts' => array(), 'shortcodes' => 0, 'unresolved' => 0);
        foreach ($posts as $post) {
            $count = 0;
            $restricted_container = $post->post_status !== 'publish' || $post->post_password !== '';
            if (preg_match_all($pattern, $post->post_content, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $tag = strtolower($match[2]);
                    if (!in_array($tag, $tags, true) || ($match[1] === '[' && $match[6] === ']')) continue;
                    $count++; $result['shortcodes']++;
                    if ($restricted_container) { $result['unresolved']++; continue; }
                    $resolved = self::resolve($source, shortcode_parse_atts($match[3]), $match[5] ?? '', $tag);
                    if (!$resolved) { $result['unresolved']++; continue; }
                    $resolved['target'] = self::target($source, $resolved['key']);
                    $result['books'][$resolved['key']] = $resolved;
                }
            }
            $blocks = parse_blocks($post->post_content);
            if ($restricted_container) {
                $restricted_blocks = self::block_count($source, $blocks);
                $count += $restricted_blocks; $result['shortcodes'] += $restricted_blocks; $result['unresolved'] += $restricted_blocks;
            }
            foreach ($restricted_container ? array() : self::block_references($source, $blocks) as $resolved) {
                $count++; $result['shortcodes']++;
                if (!$resolved) { $result['unresolved']++; continue; }
                $resolved['target'] = self::target($source, $resolved['key']);
                $result['books'][$resolved['key']] = $resolved;
            }
            if ($count) $result['posts'][$post->ID] = $count;
        }
        if (!empty($config['records'])) {
            $book_ids = self::post_ids($config['records']);
            foreach ($book_ids as $old_id) {
                $resolved = self::resolve($source, array('id' => (string) $old_id), '', $config['record_tag'] ?? $tags[0]);
				if ( ! $resolved ) {
					++$result['unresolved'];
					$post                          = get_post( $old_id );
					$meta                          = 'pdf_poster' === $source ? get_post_meta( $old_id, '_fpdf', true ) : array();
					$restricted                    = $post && ( 'publish' !== $post->post_status || '' !== $post->post_password || ! empty( $meta['protect'] ) || ! empty( $meta['watermark_enable'] ) );
					$result['excluded'][ $old_id ] = $restricted ? 'restricted' : 'skipped';
					continue;
				}
				$resolved['target']             = self::target($source, $resolved['key']);
				$path                           = Papyron_Migration_Redirects::source_path( $old_id, $config['records'] );
				$resolved['records']            = $result['books'][ $resolved['key'] ]['records'] ?? array();
				$resolved['records'][ $old_id ] = $path;
				$resolved['paths']              = $result['books'][ $resolved['key'] ]['paths'] ?? array();
				if ( $path ) {
					$resolved['paths'][] = $path;
				}
                $result['books'][$resolved['key']] = $resolved;
            }
        }
		foreach ( $result['books'] as $key => $book ) {
			$result['books'][ $key ]['decision'] = self::decision( $source, $book );
		}
        return $result;
    }

    private static function redirect($source, $status) {
        wp_safe_redirect(add_query_arg(array('external_source' => $source, 'external_status' => $status), admin_url('admin.php?page=papyron-migration#papyron-external-migration')));
        exit;
    }

    public static function import() {
        $source = self::guard('papyron_external_import');
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() verified the import nonce.
		$auto = isset( $_POST['papyron_auto'] ) && '1' === $_POST['papyron_auto'];
		self::import_source( $source, $auto );
        self::redirect($source, 'imported');
    }

    public static function import_source($source, $auto = true) {
        $scan = self::scan($source); $created = 0;
        foreach ($scan['books'] as $book) {
			$pair = self::decision( $source, $book );
			if ( $pair['conflict'] ) {
				continue;
			}
			Papyron_Migration_Identity::remember( $pair );
			$paths   = $auto ? ( $book['paths'] ?? array() ) : array();
			$records = array_flip( array_filter( $book['records'] ?? array() ) );
			if ( $book['target'] ) {
				Papyron_Migration_Redirects::capture( $paths, $book['target'], $source, $records );
				continue;
			}
            $id = wp_insert_post(array('post_type' => 'papyron_pdf', 'post_status' => 'draft', 'post_title' => $book['title']), true);
            if (is_wp_error($id)) continue;
            update_post_meta($id, '_papyron_external_key', hash('sha256', $source . '|' . $book['key']));
            self::$target_map[hash('sha256', $source . '|' . $book['key'])] = (int) $id;
            update_post_meta($id, '_papyron_document', array('pdf_url' => $book['url']));
            if (!empty($book['cover'])) set_post_thumbnail($id, $book['cover']);
            if ($book['attachment']) {
                update_post_meta($id, '_papyron_attachment_id', $book['attachment']);
            }
			$pair = self::decision( $source, $book );
			if ( ! $pair['conflict'] ) {
				Papyron_Migration_Identity::remember( $pair );
				Papyron_Migration_Redirects::capture( $paths, $id, $source, $records );
			}
            $created++;
            if ($created >= 20) break;
        }
        return $created;
    }

    public static function rewrite() {
        $source = self::guard('papyron_external_rewrite');
        self::rewrite_source($source);
        self::redirect($source, 'rewritten');
    }

    public static function rewrite_source($source) {
        if (!isset(self::sources()[$source])) return 0;
        $changed = 0;
        $scan = self::scan($source); $config = self::sources()[$source]; $tags = $config['tags'];
        $pattern = '/' . get_shortcode_regex($tags) . '/s';
        foreach (array_keys($scan['posts']) as $post_id) {
            $post = get_post($post_id);
            if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || metadata_exists('post', $post_id, '_papyron_external_original_' . $source)) continue;
            $new = preg_replace_callback($pattern, function($match) use ($source, $tags) {
                $tag = strtolower($match[2]);
                if (!in_array($tag, $tags, true) || ($match[1] === '[' && $match[6] === ']')) return $match[0];
                $book = self::resolve($source, shortcode_parse_atts($match[3]), $match[5] ?? '', $tag);
                $target = self::published_target($source, $book);
                return $target ? '[papyron_pdf id="' . $target . '"]' : $match[0];
            }, $post->post_content);
			if ( ! is_string( $new ) ) {
				continue;
			}
			if ( ! empty( $config['blocks'] ) ) {
				$blocks = parse_blocks( $new );
				$rewritten_blocks = self::rewrite_blocks( $source, $blocks );
				if ( $rewritten_blocks !== $blocks ) {
					$new = serialize_blocks( $rewritten_blocks );
				}
			}
            if ($new === $post->post_content) continue;
			update_post_meta( $post_id, '_papyron_external_original_' . $source, wp_slash( $post->post_content ) );
			$updated = wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $new ) ), true );
            if (is_wp_error($updated)) {
                delete_post_meta($post_id, '_papyron_external_original_' . $source);
                continue;
            }
			update_post_meta( $post_id, '_papyron_external_hash_' . $source, hash( 'sha256', (string) get_post_field( 'post_content', $post_id, 'raw' ) ) );
            $changed++;
        }
        return $changed;
    }

    private static function rewrite_blocks($source, $blocks) {
        $names = self::sources()[$source]['blocks'] ?? array();
        foreach ($blocks as &$block) {
            if (in_array($block['blockName'] ?? '', $names, true)) {
                $book = self::resolve($source, $block['attrs'] ?? array(), '', $block['blockName']);
                $target = self::published_target($source, $book);
                if ($target) {
                    $shortcode = '[papyron_pdf id="' . $target . '"]';
                    $block = array('blockName' => 'core/shortcode', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => $shortcode, 'innerContent' => array($shortcode));
                    continue;
                }
            }
            if (!empty($block['innerBlocks'])) $block['innerBlocks'] = self::rewrite_blocks($source, $block['innerBlocks']);
        }
        unset($block);
        return $blocks;
    }

    public static function rollback() {
        $source = self::guard('papyron_external_rollback');
        $result = self::rollback_source($source);
        self::redirect($source, $result['conflicts'] ? 'conflicts' : 'restored');
    }

    public static function rollback_source($source) {
        if (!isset(self::sources()[$source])) return array('restored' => 0, 'conflicts' => 0);
        $ids = get_posts(array('post_type' => 'any', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Rollback intentionally enumerates only posts marked by this source-specific migration key.
            'meta_key' => '_papyron_external_hash_' . $source));
        $conflicts = 0; $restored = 0;
        foreach ($ids as $id) {
            $post = get_post($id);
            $hash = get_post_meta($id, '_papyron_external_hash_' . $source, true);
            if (!$post || !is_string($hash) || !hash_equals($hash, hash('sha256', $post->post_content))) { $conflicts++; continue; }
            $original = get_post_meta($id, '_papyron_external_original_' . $source, true);
            if (!is_string($original)) continue;
            if (is_wp_error(wp_update_post(array('ID' => $id, 'post_content' => wp_slash($original)), true))) continue;
            delete_post_meta($id, '_papyron_external_hash_' . $source);
            delete_post_meta($id, '_papyron_external_original_' . $source);
            $restored++;
        }
        return array('restored' => $restored, 'conflicts' => $conflicts);
    }

    public static function render() {
        $sources = self::sources();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin source selection; no state is changed.
        $selected = isset($_GET['external_source']) ? sanitize_key(wp_unslash($_GET['external_source'])) : 'pdf_embedder';
        if (!isset($sources[$selected])) $selected = 'pdf_embedder';
        $scan = self::scan($selected);
        $pending = count(array_filter($scan['books'], static fn($book) => !$book['target']));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice selection; no state is changed.
        $status = isset($_GET['external_status']) ? sanitize_key(wp_unslash($_GET['external_status'])) : '';
        $notices = array('imported' => __('Import batch completed. Review each draft’s access rules before publishing.', 'papyron-pdf'), 'rewritten' => __('Eligible shortcodes were replaced. Other references were kept.', 'papyron-pdf'), 'restored' => __('Shortcodes restored.', 'papyron-pdf'), 'conflicts' => __('Some posts changed after migration and were left unchanged.', 'papyron-pdf'));
        echo '<section id="papyron-external-migration" class="papyron-settings-section"><div class="papyron-section-heading"><span class="papyron-section-number">04</span><div><h2>' . esc_html__('Import from other PDF plugins', 'papyron-pdf') . '</h2><p>' . esc_html__('Review source shortcodes and affected posts, import books, then replace mapped references. Source content remains available for rollback.', 'papyron-pdf') . '</p></div></div>';
        echo '<nav class="papyron-settings-nav" aria-label="' . esc_attr__('Migration sources', 'papyron-pdf') . '">';
        foreach ($sources as $key => $source) echo '<a ' . ($key === $selected ? 'aria-current="page" ' : '') . 'href="' . esc_url(add_query_arg('external_source', $key, admin_url('admin.php?page=papyron-migration#papyron-external-migration'))) . '">' . esc_html($source['label']) . '</a>';
        echo '</nav>';
		Papyron_Migration_Report::render( Papyron_Migration_Report::build( $selected, $scan ) );
        if (isset($notices[$status])) echo '<div class="notice notice-info inline"><p>' . esc_html($notices[$status]) . '</p></div>';
        echo '<div class="papyron-migration-stats">';
        Papyron_Migration_Metric::output(count($scan['books']), __('Unique PDFs', 'papyron-pdf'));
        Papyron_Migration_Metric::output(count($scan['posts']), __('Affected posts', 'papyron-pdf'));
        Papyron_Migration_Metric::output($scan['shortcodes'], __('References', 'papyron-pdf'));
        Papyron_Migration_Metric::output($scan['unresolved'], __('Needs manual review', 'papyron-pdf'));
        echo '</div><section class="papyron-admin-card"><div class="papyron-card-body"><h3>' . esc_html__('Preview of source books', 'papyron-pdf') . '</h3>';
		foreach ( $scan['books'] as $book ) {
			if ( 'dearflip' === $selected && str_starts_with( $book['key'], 'id:' ) ) {
				Papyron_Migration_Identity::review( $selected, (int) substr( $book['key'], 3 ), $book['decision'] );
			}
		}
        if (!$scan['books']) echo '<p>' . esc_html__('No compatible PDF references found.', 'papyron-pdf') . '</p>';
        else {
            echo '<div class="papyron-migration-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('PDF', 'papyron-pdf') . '</th><th>' . esc_html__('Status', 'papyron-pdf') . '</th></tr></thead><tbody>';
			foreach ( array_slice( $scan['books'], 0, 100 ) as $book ) {
				$book_status = __( 'Pending import', 'papyron-pdf' );
				if ( $book['target'] ) {
					$book_status = self::published_target( $selected, $book ) ? __( 'Published', 'papyron-pdf' ) : __( 'Needs manual review', 'papyron-pdf' );
				}
				if ( ! empty( $book['decision']['conflict'] ) ) {
					$book_status = __( 'Mapping conflict', 'papyron-pdf' );
				}
				$edit_url = $book['target'] > 0 ? get_edit_post_link( $book['target'], 'raw' ) : '';
				echo '<tr><td>' . esc_html( $book['title'] ) . '<br><small>' . esc_html( $book['url'] ) . '</small></td><td>';
				if ( $edit_url ) {
					echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html( $book_status ) . '</a>';
				} else {
					echo esc_html( $book_status );
				}
				echo '</td></tr>';
			}
            echo '</tbody></table></div>';
        }
        echo '<p>' . esc_html__('References without a usable PDF URL, private source record, or supported access model need manual review and will not be changed.', 'papyron-pdf') . '</p>';
        echo '<p>' . esc_html__('Viewer appearance, passwords, role restrictions, annotations, watermarks, and analytics are not transferred. Imports start as drafts. Publish only books intended for public access before replacing their references.', 'papyron-pdf') . '</p>';
        if ($scan['posts']) {
            echo '<h3>' . esc_html__('Posts that contain source shortcodes', 'papyron-pdf') . '</h3><div class="papyron-migration-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__('Post', 'papyron-pdf') . '</th><th>' . esc_html__('Shortcodes', 'papyron-pdf') . '</th></tr></thead><tbody>';
            foreach (array_slice($scan['posts'], 0, 100, true) as $id => $count) echo '<tr><td><a href="' . esc_url(get_edit_post_link($id)) . '">' . esc_html(get_the_title($id)) . '</a></td><td>' . esc_html($count) . '</td></tr>';
            echo '</tbody></table></div>';
        }
        foreach (array('import' => __('Import next 20 books', 'papyron-pdf'), 'rewrite' => __('Replace mapped shortcodes', 'papyron-pdf'), 'rollback' => __('Restore original shortcodes', 'papyron-pdf')) as $action => $label) {
            echo '<form class="papyron-external-action" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="papyron_external_' . esc_attr($action) . '"><input type="hidden" name="source" value="' . esc_attr($selected) . '">';
            wp_nonce_field('papyron_external_' . $action);
			$available = 'import' === $action && isset( $sources[ $selected ]['records'] ) && Papyron_Migration_Redirects::preview( $scan['books'], $selected );
            submit_button($label, $action === 'rollback' ? 'secondary' : 'primary', 'submit', false, $action === 'import' && !$pending && !$available ? array('disabled' => 'disabled') : array());
            echo '</form>';
        }
        echo '</div></section></section>';
    }
}

final class Papyron_Migration_Metric {
    public static function output($value, $label) {
        echo '<div class="papyron-migration-metric"><strong>' . esc_html($value) . '</strong><span>' . esc_html($label) . '</span></div>';
    }
}

final class Papyron_PDF_Embedder_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        return array('url' => $atts['url'] ?? '');
    }
}

final class Papyron_FlowPaper_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        return array('url' => $atts['pdf'] ?? '');
    }
}

final class Papyron_DearFlip_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        if (!empty($atts['source'])) return array('url' => $atts['source']);
        if (empty($atts['id']) || !ctype_digit((string) $atts['id'])) return array();
        $id = absint($atts['id']);
		$post = get_post( $id );
		if ( ! $post || 'dflip' !== $post->post_type || 'publish' !== $post->post_status ) {
			return array();
		}
		if ( '' !== $post->post_password ) {
			return array( 'restricted' => true );
		}
        $legacy = get_post_meta($id, '_dflip_data', true);
        if (!is_array($legacy) || ($legacy['source_type'] ?? 'pdf') !== 'pdf') return array();
        return array('key' => 'id:' . $id, 'url' => $legacy['pdf_source'] ?? '', 'title' => get_the_title($id));
    }
}

final class Papyron_PDFJS_Viewer_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        $attachment = isset($atts['attachment_id']) ? absint($atts['attachment_id']) : 0;
        if ($attachment && get_post_mime_type($attachment) === 'application/pdf') {
            return array('url' => wp_get_attachment_url($attachment), 'title' => get_the_title($attachment));
        }
        return array('url' => $atts['url'] ?? '');
    }
}

final class Papyron_Wonder_PDF_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        return array('url' => $atts['src'] ?? '');
    }
}

final class Papyron_EmbedPress_PDF_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        $protected = $atts['protection_content'] ?? false;
        $protected = is_string($protected) ? in_array(strtolower(trim($protected)), array('1', 'true', 'yes', 'on'), true) : (bool) $protected;
        $locked = !empty($atts['lockContent']) || !empty($atts['lock_content']) || $protected || !empty($atts['protection_password']) || !empty($atts['contentPassword']);
        if ($locked) return array('restricted' => true);
        $url = $tag === 'embedpress/embedpress-pdf' ? ($atts['href'] ?? '') : trim(wp_strip_all_tags($content));
        if (!$url && !empty($atts['url'])) $url = $atts['url'];
        return array('url' => $url, 'title' => $atts['fileName'] ?? '');
    }
}

final class Papyron_PDF_Poster_Adapter {
    public static function extract($atts, $content = '', $tag = '') {
        if ($tag === 'pdf_embed') return array('url' => $atts['url'] ?? '', 'title' => $atts['title'] ?? '');
        if ($tag === 'pdfp/pdfposter') return self::from_block($atts);
        if ($tag === 'meta-box/document-embedder') {
            $selected = $atts['selected'] ?? ($atts['data']['tringle_text'] ?? '');
            $atts = array('id' => is_scalar($selected) ? (string) $selected : '');
        }
        if (empty($atts['id']) || !ctype_digit((string) $atts['id'])) return array();
        $id = absint($atts['id']);
        $post = get_post($id);
        if (!$post || $post->post_type !== 'pdfposter' || $post->post_status !== 'publish') return array();
		if ( '' !== $post->post_password ) {
			return array( 'restricted' => true );
		}
        foreach (parse_blocks($post->post_content) as $block) {
            if (($block['blockName'] ?? '') !== 'pdfp/pdfposter') continue;
            $reference = self::from_block($block['attrs'] ?? array());
            if (!$reference) return array();
            $reference['title'] = $post->post_title;
            $reference['cover'] = get_post_thumbnail_id($id);
            return $reference;
        }
        $meta = get_post_meta($id, '_fpdf', true);
        if (!is_array($meta) || ($meta['flipbook_source_type'] ?? 'pdf') !== 'pdf' || !empty($meta['protect']) || !empty($meta['watermark_enable'])) return array();
        $attachment = isset($meta['source_id']) ? absint($meta['source_id']) : 0;
        $url        = $meta['source'] ?? '';
        if ($attachment && get_post_mime_type($attachment) === 'application/pdf') $url = wp_get_attachment_url($attachment);
        if (!$url) return array();
        return array('url' => $url, 'title' => $post->post_title, 'cover' => get_post_thumbnail_id($id));
    }

	/**
	 * Read a PDF Poster block's source and access flags.
	 *
	 * @param array $atts Block attributes.
	 * @return array Normalized PDF reference or restriction flag.
	 */
    private static function from_block($atts) {
        $watermark = $atts['watermark'] ?? array();
        if (($atts['flipbookSourceType'] ?? 'pdf') !== 'pdf' || !empty($atts['protect']) || (is_array($watermark) && !empty($watermark['enabled']))) return array('restricted' => true);
        $attachment = isset($atts['fileId']) ? absint($atts['fileId']) : 0;
        $url        = $atts['file'] ?? '';
        if (!$url && $attachment && get_post_mime_type($attachment) === 'application/pdf') $url = wp_get_attachment_url($attachment);
        return array('url' => $url, 'title' => $atts['title'] ?? '');
    }
}
