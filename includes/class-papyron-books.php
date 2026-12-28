<?php
/**
 * Book management screens and legacy permalink routing.
 *
 * @package Papyron_PDF
 */

defined( 'ABSPATH' ) || exit;

/** Book-specific admin and routing hooks. */
final class Papyron_Books {
	const OPTION = 'papyron_book_redirects';

	/** Register hooks. */
	public static function register() {
		add_filter( 'manage_papyron_pdf_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_papyron_pdf_posts_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'template_redirect', array( self::class, 'redirect' ), -1 );
		add_action( 'before_delete_post', array( self::class, 'forget' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/** Load assets for book screens only. */
	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || 'papyron_pdf' !== $screen->post_type || ! in_array( $screen->base, array( 'edit', 'post' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'papyron-books', PAPYRON_PDF_URL . 'assets/books.css', array(), PAPYRON_PDF_BUILD );
		wp_enqueue_script( 'papyron-books', PAPYRON_PDF_URL . 'assets/books.js', array(), PAPYRON_PDF_BUILD, true );
	}

	/**
	 * Retain third-party columns.
	 *
	 * @param array $columns Existing headers.
	 * @return array
	 */
	public static function columns( $columns ) {
		$result = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$result['papyron_cover'] = __( 'Cover', 'papyron-pdf' );
				$result['title']         = $label;
				$result['papyron_code']  = __( 'Shortcode', 'papyron-pdf' );
				$result['author']        = __( 'Author', 'papyron-pdf' );
			} else {
				$result[ $key ] = $label;
			}
		}
		return $result;
	}

	/**
	 * Render list controls.
	 *
	 * @param string $key Column.
	 * @param int    $id Book ID.
	 */
	public static function cell( $key, $id ) {
		if ( 'papyron_cover' === $key ) {
			$image = Papyron_Covers::image_html( $id, 'thumbnail' );
			$link  = get_edit_post_link( $id );
			if ( $link ) {
				echo '<a href="' . esc_url( $link ) . '" aria-label="' . esc_attr( get_the_title( $id ) ) . '">';
			}
			echo $image ? wp_kses_post( $image ) : '<span class="papyron-placeholder">PDF</span>';
			if ( $link ) {
				echo '</a>';
			}
		} elseif ( 'papyron_code' === $key ) {
			?>
			<code>[papyron_pdf id="<?php echo absint( $id ); ?>"]</code>
			<button type="button" class="button button-small papyron-copy" aria-live="polite" data-done="<?php esc_attr_e( 'Copied', 'papyron-pdf' ); ?>" data-manual="<?php esc_attr_e( 'Press Ctrl+C or ⌘C', 'papyron-pdf' ); ?>"><?php esc_html_e( 'Copy', 'papyron-pdf' ); ?></button>
			<?php
		}
	}

	/**
	 * Provide an inert reader template and the global defaults.
	 *
	 * @param WP_Post $post Book.
	 */
	public static function preview( $post ) {
		$defaults = Papyron_Global_Settings::get();
		$settings = array( 'buttons' => array_fill_keys( array_keys( $defaults['buttons'] ), true ) );
		?>
		<section class="papyron-admin-card papyron-preview" data-defaults="<?php echo esc_attr( wp_json_encode( $defaults['buttons'] ) ); ?>" data-assets="<?php echo esc_url( PAPYRON_PDF_URL . 'assets/' ); ?>" data-build="<?php echo esc_attr( PAPYRON_PDF_BUILD ); ?>" data-share="<?php echo esc_url( 'publish' === $post->post_status ? get_permalink( $post ) : '' ); ?>">
			<div class="papyron-card-heading"><h2><?php esc_html_e( 'Live preview', 'papyron-pdf' ); ?></h2></div>
			<p><?php esc_html_e( 'Choose a PDF to preview this book.', 'papyron-pdf' ); ?></p>
			<template><?php echo Papyron_PDF::reader( $post->ID, $settings, '', array( 'startpage' => 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by reader(). ?></template>
		</section>
		<?php
		if ( current_user_can( 'manage_options' ) ) {
			self::fields( $post->ID );
		}
	}

	/**
	 * Show existing rules and let administrators pick a registered source.
	 *
	 * @param int $id Target book.
	 */
	private static function fields( $id ) {
		$manual = get_option( self::OPTION, array() );
		$auto   = get_option( Papyron_Migration_Redirects::OPTION, array() );
		$paths  = array_keys( $manual + $auto, $id, true );
		$types  = array_filter( array( 'r3d', 'dflip', 'pdfposter' ), 'post_type_exists' );
		?>
		<details class="papyron-admin-card papyron-routes" <?php echo $paths ? 'open' : ''; ?>>
			<summary><?php esc_html_e( '301 redirects', 'papyron-pdf' ); ?> (<?php echo count( $paths ); ?>)</summary>
			<p><?php esc_html_e( 'Enter old flipbook page URLs on this site, one per line. Saving replaces these rules. Clear to remove. Permanent redirects can stay cached after removal.', 'papyron-pdf' ); ?></p>
			<?php if ( $types ) : ?>
				<select aria-label="<?php esc_attr_e( 'Add a flipbook URL', 'papyron-pdf' ); ?>">
					<option value=""><?php esc_html_e( 'Add a flipbook URL', 'papyron-pdf' ); ?></option>
					<?php
					foreach ( get_posts(
						array(
							'post_type'   => array_values( $types ),
							'numberposts' => 100,
							'post_status' => 'publish',
						)
					) as $source ) {
						$url = get_permalink( $source );
						if ( $url && self::path( $url ) ) {
							echo '<option value="' . esc_url( $url ) . '">' . esc_html( $source->post_title . ' — ' . $url ) . '</option>';
						}
					}
					?>
				</select>
			<?php endif; ?>
			<?php wp_nonce_field( self::revision( $id, $manual, $auto ), 'papyron_paths_revision', false ); ?>
			<textarea class="widefat" rows="3" name="papyron_paths" aria-label="<?php esc_attr_e( 'Old flipbook URLs', 'papyron-pdf' ); ?>" placeholder="/flipbook/catalog/"><?php echo esc_textarea( implode( "\n", $paths ) ); ?></textarea>
			<p><?php esc_html_e( 'Destination after publication', 'papyron-pdf' ); ?> → <?php echo esc_html( get_permalink( $id ) ); ?></p>
		</details>
		<?php
	}

	/**
	 * Normalize exact local paths without interpreting encoded separators.
	 *
	 * @param string $url Relative path or full URL.
	 * @return string
	 */
	public static function path( $url ) {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! $parts || str_starts_with( $url, '//' ) || array_intersect( array_keys( $parts ), array( 'user', 'pass', 'query', 'fragment' ) ) ) {
			return '';
		}
		if ( ! str_starts_with( $url, '/' ) && ( ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || strtolower( $parts['host'] ?? '' ) !== strtolower( $home['host'] ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ) ) {
			return '';
		}
		$path = untrailingslashit( $parts['path'] ?? '' );
		$base = trailingslashit( $home['path'] ?? '/' );
		if ( ! str_starts_with( $path, $base ) || preg_match( '~%2f|%5c|//~i', $path ) ) {
			return '';
		}
		$relative = rawurldecode( substr( $path, strlen( $base ) ) );
		if ( ! preg_match( '~^[\pL\pN\pM_/-]+$~u', $relative ) || preg_match( '~^(?:wp-[^/]+|papyron-pdf|feed|index|xmlrpc|' . preg_quote( rest_get_url_prefix(), '~' ) . ')(?:/|$)~i', $relative ) ) {
			return '';
		}
		return $base . $relative;
	}

	/**
	 * Bind the editor to the paths and ownership of this book only.
	 *
	 * @param int   $id Book ID.
	 * @param array $manual Manual rules.
	 * @param array $auto Automatic rules.
	 * @return string
	 */
	private static function revision( $id, $manual, $auto ) {
		$owned    = array_keys( $manual, $id, true );
		$imported = array_keys( $auto, $id, true );
		sort( $owned );
		sort( $imported );
		return 'papyron_paths_' . $id . '_' . hash( 'sha256', wp_json_encode( array( $owned, $imported ) ) );
	}

	/**
	 * Serialize read-modify-write operations on the two site-wide options.
	 * Refresh the request cache after waiting for another writer.
	 *
	 * @param callable $write Callback to execute while holding the lock.
	 * @return mixed False on lock failure, otherwise the callback result.
	 */
	public static function write_rules( $write ) {
		global $wpdb;
		$lock = 'papyron_' . md5( DB_NAME . ':' . $wpdb->options );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Connection-scoped advisory locks have no WordPress API.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return false;
		}
		try {
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( Papyron_Migration_Redirects::OPTION, 'options' );
			return $write();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release the advisory lock on the same connection.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Save a whole set or keep the previous mappings on conflict.
	 *
	 * @param int $id Target book.
	 */
	public static function save_redirects( $id ) {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['papyron_paths'], $_POST['papyron_document_nonce'] ) || ! is_string( $_POST['papyron_paths'] ) || ! is_string( $_POST['papyron_document_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['papyron_document_nonce'] ) ), 'papyron_document_save' ) ) {
			return;
		}
		$revision = isset( $_POST['papyron_paths_revision'] ) && is_string( $_POST['papyron_paths_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['papyron_paths_revision'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate each URL with path() before storage, preserving percent encoding.
		$lines       = preg_split( '/\R/', wp_unslash( $_POST['papyron_paths'] ) );
		$destination = untrailingslashit( wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) );
		$result      = self::write_rules(
			static function () use ( $id, $revision, $lines, $destination ) {
				$manual = get_option( self::OPTION, array() );
				$auto   = get_option( Papyron_Migration_Redirects::OPTION, array() );
				if ( ! wp_verify_nonce( $revision, self::revision( $id, $manual, $auto ) ) ) {
					return false;
				}
				$other     = array_diff( $manual + $auto, array( $id ) );
				$requested = array();
				foreach ( $lines as $line ) {
					if ( '' === trim( $line ) ) {
						continue;
					}
					$path = self::path( trim( $line ) );
					if ( ! $path || isset( $other[ $path ] ) || $destination === $path ) {
						return 'invalid';
					}
					$requested[ $path ] = $id;
				}
				$new_manual = array_diff( $manual, array( $id ) ) + array_diff_key( $requested, $auto );
				$new_auto   = array_diff( $auto, array( $id ) ) + array_intersect_key( $auto, $requested );
				if ( array_diff_key( $manual, $new_manual ) || array_diff_key( $new_manual, $manual ) ) {
					update_option( self::OPTION, $new_manual, false );
				}
				if ( array_diff_key( $auto, $new_auto ) ) {
					update_option( Papyron_Migration_Redirects::OPTION, $new_auto, false );
				}
				return true;
			}
		);
		if ( true !== $result ) {
			set_transient( 'papyron_invalid_' . get_current_user_id(), 'invalid' === $result ? 'invalid' : 'stale', MINUTE_IN_SECONDS );
		}
	}

	/** Explain a rejected edit. */
	public static function notice() {
		$key = 'papyron_invalid_' . get_current_user_id();
		if ( 'papyron_pdf' === get_current_screen()->post_type && get_transient( $key ) ) {
			$reason = get_transient( $key );
			delete_transient( $key );
			if ( 'stale' === $reason ) {
				wp_admin_notice( __( 'Redirects unchanged. Reload this book and review the current paths before saving redirects again.', 'papyron-pdf' ), array( 'type' => 'warning' ) );
				return;
			}
			wp_admin_notice( __( 'Redirects unchanged. Use unique local page paths without query strings, file extensions or reserved routes.', 'papyron-pdf' ), array( 'type' => 'error' ) );
		}
	}

	/**
	 * Release paths when a book is permanently deleted.
	 *
	 * @param int $id Post ID.
	 */
	public static function forget( $id ) {
		if ( 'papyron_pdf' === get_post_type( $id ) ) {
			self::write_rules(
				static function () use ( $id ) {
					foreach ( array( self::OPTION, Papyron_Migration_Redirects::OPTION ) as $option ) {
						update_option( $option, array_diff( get_option( $option, array() ), array( $id ) ), false );
					}
				}
			);
		}
	}

	/** Combine manual and migration-owned paths, preferring manual rules. */
	public static function rules() {
		return get_option( self::OPTION, array() ) + get_option( Papyron_Migration_Redirects::OPTION, array() );
	}

	/**
	 * Resolve the live permalink only for public books with a PDF.
	 *
	 * @param int $id Papyron book ID.
	 * @return string
	 */
	public static function destination( $id ) {
		return Papyron_Availability::reason( $id ) ? '' : (string) get_permalink( $id );
	}

	/** Match pages before WordPress canonical redirects, including old 404s. */
	public static function redirect() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ) || ! in_array( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ), array( 'GET', 'HEAD' ), true ) || is_admin() || is_preview() || is_feed() || is_search() || is_singular( 'papyron_pdf' ) || is_front_page() || is_home() || is_embed() || is_trackback() ) {
			return;
		}
		$rules = self::rules();
		if ( ! $rules ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact path validation below before lookup.
		$uri  = wp_unslash( $_SERVER['REQUEST_URI'] );
		$path = self::path( explode( '?', $uri, 2 )[0] );
		if ( ! $path || empty( $rules[ $path ] ) ) {
			return;
		}
		$url = self::destination( $rules[ $path ] );
		if ( $url && rawurldecode( untrailingslashit( wp_parse_url( $url, PHP_URL_PATH ) ) ) !== $path && wp_validate_redirect( $url, '' ) === $url && wp_safe_redirect( $url, 301, 'Papyron PDF' ) ) {
			exit;
		}
	}
}
