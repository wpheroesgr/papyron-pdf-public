<?php
defined('ABSPATH') || exit;

final class Papyron_Covers {
    private static $linked_covers = array();

    public static function clear_linked_article_cover_cache() {
        self::$linked_covers = array();
    }

    public static function image_html($document_id, $size = 'medium') {
        $document_id = absint($document_id);
		$document_post = get_post( $document_id );
		if ( ! $document_post || '' !== $document_post->post_password ) {
			return '';
		}
		$pdf_id = absint( get_post_meta( $document_id, '_papyron_attachment_id', true ) );
		if ( ! $pdf_id ) {
			$document = get_post_meta( $document_id, '_papyron_document', true );
			if ( is_array( $document ) && ! empty( $document['pdf_url'] ) ) {
				$pdf_id = attachment_url_to_postid( $document['pdf_url'] );
			}
		}
		if ( $pdf_id && ! Papyron_PDF::attachment_can_be_embedded( $pdf_id, $document_id ) ) {
			return '';
		}
        $attributes = array('loading' => 'lazy', 'decoding' => 'async', 'alt' => get_the_title($document_id));
        $featured = get_post_thumbnail_id($document_id);
		if ( $featured && wp_attachment_is_image( $featured ) && Papyron_PDF::attachment_can_be_embedded( $featured, $document_id ) ) {
			return wp_get_attachment_image( $featured, $size, false, $attributes );
		}

        $article_cover = self::linked_article_cover($document_id);
		if ( $article_cover && Papyron_PDF::attachment_can_be_embedded( $article_cover ) ) {
			return wp_get_attachment_image( $article_cover, $size, false, $attributes );
		}

        if (!$pdf_id || get_post_mime_type($pdf_id) !== 'application/pdf') return '';
        $metadata = wp_get_attachment_metadata($pdf_id);
        $preview = $metadata['sizes'][$size]['file'] ?? $metadata['sizes']['full']['file'] ?? '';
        $pdf_url = wp_get_attachment_url($pdf_id);
        if (!$preview || !$pdf_url) return '';
        $preview_url = trailingslashit(dirname($pdf_url)) . rawurlencode(wp_basename($preview));
        return '<img src="' . esc_url($preview_url) . '" alt="' . esc_attr($attributes['alt']) . '" loading="lazy" decoding="async">';
    }

    public static function prime_linked_article_covers($document_ids) {
        $document_ids = array_values(array_unique(array_filter(array_map('absint', (array) $document_ids))));
        $pending = array_values(array_filter($document_ids, static fn($id) => !array_key_exists($id, self::$linked_covers)));
        if (!$pending) return;
        $sources = array();
        foreach ($pending as $document_id) {
            self::$linked_covers[$document_id] = 0;
            $source_id = absint(get_post_meta($document_id, '_papyron_real3d_id', true));
            if ($source_id) $sources[$source_id] = $document_id;
        }
        global $wpdb;
        foreach (array_chunk($pending, 20) as $chunk) {
            $patterns = array();
            foreach ($chunk as $document_id) {
                $patterns[] = '%' . $wpdb->esc_like('[papyron_pdf id="' . $document_id . '"') . '%';
                $source_id = array_search($document_id, $sources, true);
                if (false !== $source_id) $patterns[] = '%' . $wpdb->esc_like('[real3dflipbook id="' . $source_id . '"') . '%';
            }
            $conditions = implode(' OR ', array_fill(0, count($patterns), 'p.post_content LIKE %s'));
            $sql = "SELECT p.post_content, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id' WHERE p.post_type IN ('post','page') AND p.post_status = 'publish' AND p.post_password = '' AND ({$conditions}) ORDER BY p.ID ASC";
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names/placeholders are generated locally; chunked pending-ID scans replace an N+1 query and results are held in the request cache above.
            $rows = $wpdb->get_results($wpdb->prepare($sql, $patterns));
            foreach ($rows as $row) {
                $cover_id = absint($row->meta_value);
				if ( ! $cover_id || ! wp_attachment_is_image( $cover_id ) || ! Papyron_PDF::attachment_can_be_embedded( $cover_id ) ) {
					continue;
				}
                if (preg_match_all('/\[papyron_pdf\b[^\]]*\bid=["\']?([0-9]+)/i', $row->post_content, $matches)) {
                    foreach ($matches[1] as $matched) {
                        $matched = absint($matched);
                        if (array_key_exists($matched, self::$linked_covers) && !self::$linked_covers[$matched]) self::$linked_covers[$matched] = $cover_id;
                    }
                }
                if ($sources && preg_match_all('/\[real3dflipbook\b[^\]]*\bid=["\']?([0-9]+)/i', $row->post_content, $matches)) {
                    foreach ($matches[1] as $matched) {
                        $matched = absint($matched);
                        if (isset($sources[$matched]) && !self::$linked_covers[$sources[$matched]]) self::$linked_covers[$sources[$matched]] = $cover_id;
                    }
                }
            }
        }
    }

    private static function linked_article_cover($document_id) {
        self::prime_linked_article_covers(array($document_id));
        return self::$linked_covers[$document_id] ?? 0;
    }

	/**
	 * Detach only a generated image tied to the previous PDF. Never delete media.
	 *
	 * @param int $book Book being edited.
	 * @param int $previous Previous PDF attachment.
	 * @param int $current Current PDF attachment.
	 * @param int $selected Featured image in the submitted editor.
	 */
	public static function refresh( $book, $previous, $current, $selected ) {
		$featured = (int) get_post_thumbnail_id( $book );
		$tracked  = (int) get_post_meta( $book, '_papyron_auto_cover_id', true );
		if ( $featured && $featured !== $tracked && $tracked ) {
			delete_post_meta( $book, '_papyron_auto_cover_id' );
			return;
		}
		if ( $selected > 0 && $selected !== $featured ) {
			return;
		}
		if ( $featured ) {
			$source = (int) get_post_meta( $featured, '_papyron_pdf_cover_source', true );
			$owned  = $tracked === $featured || ( ! $tracked && (int) wp_get_post_parent_id( $featured ) === $book );
			if ( ! $owned || ! $source || $source !== $previous || $previous === $current ) {
				return;
			}
			delete_post_meta( $book, '_thumbnail_id', $featured );
			delete_post_meta( $book, '_papyron_auto_cover_id' );
		}
		if ( $current ) {
			self::ensure_from_pdf( $book, $current );
		}
	}

	/**
	 * Remember automatic selections per book, including reused images.
	 *
	 * @param int $book Book ID.
	 * @param int $image Generated image ID.
	 * @return bool
	 */
	private static function assign_generated( $book, $image ) {
		if ( ! set_post_thumbnail( $book, $image ) ) {
			return false;
		}
		update_post_meta( $book, '_papyron_auto_cover_id', $image );
		return true;
	}

	/**
	 * Ensure a generated attachment is available to this book.
	 *
	 * @param int $image Generated image ID.
	 * @param int $book Book ID.
	 * @return bool
	 */
	private static function image_allowed( $image, $book ) {
		return wp_attachment_is_image( $image ) && Papyron_PDF::attachment_can_be_embedded( $image, $book );
	}

    public static function ensure_from_pdf($document_id, $pdf_id) {
        $document_id = absint($document_id);
        $pdf_id = absint($pdf_id);
        if (!$document_id || !$pdf_id || has_post_thumbnail($document_id) || get_post_mime_type($pdf_id) !== 'application/pdf') return false;
		$document = get_post( $document_id );
		if ( ! $document || '' !== $document->post_password || ! Papyron_PDF::attachment_can_be_embedded( $pdf_id, $document_id ) ) {
			return false;
		}

        $existing = get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1,
            'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact, bounded legacy-cover reuse lookup; one result is requested and validated as an image.
            'meta_key' => '_papyron_pdf_cover_source', 'meta_value' => (string) $pdf_id));
		if ( $existing && self::image_allowed( $existing[0], $document_id ) ) {
			return self::assign_generated( $document_id, $existing[0] );
		}

        $pdf_file = get_attached_file($pdf_id);
        if (!$pdf_file || !is_readable($pdf_file)) return false;
        $metadata = wp_get_attachment_metadata($pdf_id);
        if (empty($metadata['sizes']['full']['file'])) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $metadata = wp_generate_attachment_metadata($pdf_id, $pdf_file);
            if (!empty($metadata['sizes']['full']['file'])) wp_update_attachment_metadata($pdf_id, $metadata);
        }
        if (empty($metadata['sizes']['full']['file'])) return false;

        $preview_file = dirname($pdf_file) . '/' . wp_basename($metadata['sizes']['full']['file']);
        if (!is_readable($preview_file)) return false;
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $cover_id = wp_insert_attachment(array('post_mime_type' => 'image/jpeg', 'post_title' => get_the_title($document_id) . ' cover',
            'post_status' => 'inherit'), $preview_file, $document_id, true);
        if (is_wp_error($cover_id)) return false;
        update_post_meta($cover_id, '_papyron_pdf_cover_source', $pdf_id);
        wp_update_attachment_metadata($cover_id, wp_generate_attachment_metadata($cover_id, $preview_file));
		return self::assign_generated( $document_id, $cover_id );
    }
}
