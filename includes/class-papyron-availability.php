<?php
/**
 * Local PDF availability for readers and migration targets.
 *
 * @package Papyron_PDF
 */

defined( 'ABSPATH' ) || exit;

/** Only reject known failures. Never probe remote storage. */
final class Papyron_Availability {
	/**
	 * Return an administrator-facing reason, or an empty string when usable.
	 *
	 * @param int  $id Book ID.
	 * @param bool $reader Allow a visitor who already unlocked a password.
	 * @return string
	 */
	public static function reason( $id, $reader = false ) {
		$book = $id ? get_post( $id ) : null;
		if ( ! $book || 'papyron_pdf' !== $book->post_type || 'publish' !== $book->post_status || ( '' !== $book->post_password && ( ! $reader || post_password_required( $book ) ) ) ) {
			return __( 'Waiting for public book', 'papyron-pdf' );
		}
		$document = get_post_meta( $id, '_papyron_document', true );
		$url      = $document['pdf_url'] ?? '';
		$parts    = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true ) || ! esc_url_raw( $url, array( 'http', 'https' ) ) ) {
			return __( 'Missing or invalid PDF URL.', 'papyron-pdf' );
		}
		$attachment = absint( get_post_meta( $id, '_papyron_attachment_id', true ) );
		if ( ! $attachment ) {
			$attachment = attachment_url_to_postid( preg_split( '/[?#]/', $url, 2 )[0] );
		}
		if ( $attachment ) {
			if ( 'attachment' !== get_post_type( $attachment ) || 'application/pdf' !== get_post_mime_type( $attachment ) ) {
				return __( 'The PDF attachment was removed or replaced.', 'papyron-pdf' );
			}
			if ( ! Papyron_PDF::attachment_can_be_embedded( $attachment, $id ) ) {
				return __( 'The PDF attachment or its parent is restricted.', 'papyron-pdf' );
			}
		}
		return self::local_error( $parts, $url, $attachment );
	}

	/**
	 * Check static PDF paths only within the configured local roots.
	 *
	 * @param array  $parts Parsed URL.
	 * @param string $url PDF URL.
	 * @param int    $attachment Media ID, if known.
	 * @return string
	 */
	private static function local_error( $parts, $url, $attachment ) {
		$site = wp_parse_url( site_url( '/' ) );
		$path = rawurldecode( $parts['path'] ?? '' );
		if ( 0 !== strcasecmp( $site['host'], $parts['host'] ) || ( $site['port'] ?? null ) !== ( $parts['port'] ?? null ) || ! str_ends_with( strtolower( $path ), '.pdf' ) ) {
			return '';
		}
		/** Allow same-host storage integrations to declare a virtual PDF path. */
		if ( apply_filters( 'papyron_pdf_is_offloaded', false, $url, $attachment ) ) {
			return '';
		}
		$error = __( 'Local PDF missing, unreadable or invalid. Restore or replace the file to resume redirects.', 'papyron-pdf' );
		if ( str_contains( $path, "\0" ) || str_contains( $path, '\\' ) || in_array( '..', explode( '/', $path ), true ) ) {
			return $error;
		}
		$uploads = wp_get_upload_dir();
		$roots   = array(
			array( trailingslashit( $uploads['baseurl'] ), $uploads['basedir'] ),
			array( site_url( '/' ), ABSPATH ),
		);
		foreach ( $roots as list( $base, $dir ) ) {
			$prefix = rawurldecode( wp_parse_url( $base, PHP_URL_PATH ) ?? '/' );
			if ( ! str_starts_with( $path, $prefix ) ) {
				continue;
			}
			if ( wp_is_stream( $dir ) ) {
				return '';
			}
			$file = trailingslashit( $dir ) . substr( $path, strlen( $prefix ) );
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				return $error;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local header read only.
			$header = file_get_contents( $file, false, null, 0, 1024 );
			return is_string( $header ) && str_contains( $header, '%PDF-' ) ? '' : $error;
		}
		return '';
	}
}
