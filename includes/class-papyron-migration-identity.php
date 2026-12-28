<?php
/**
 * Verify migration references independently of numeric source IDs.
 *
 * @package Papyron_PDF
 */

defined( 'ABSPATH' ) || exit;

/** A conflict never doubles as an unmapped book. */
final class Papyron_Migration_Identity {
	const META = '_papyron_migration_identity';

	/**
	 * Normalize only safe URL equivalences. Queries can distinguish files.
	 *
	 * @param string $url File URL.
	 * @return string
	 */
	private static function normalize( $url ) {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		$port = $parts['port'] ?? 0;
		$port = $port && ( 'https' === $scheme ? 443 : 80 ) !== $port ? ':' . $port : '';
		$path = preg_replace_callback(
			'/%[0-9a-f]{2}/i',
			static function ( $encoded ) {
				$char = rawurldecode( $encoded[0] );
				return preg_match( '/^[a-zA-Z0-9._~-]$/', $char ) ? $char : strtoupper( $encoded[0] );
			},
			$parts['path'] ?? '/'
		);
		return $scheme . '://' . strtolower( $parts['host'] ) . $port . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * Return an explicit decision, including an opaque version for confirmation.
	 *
	 * @param string $source Provider and stable key.
	 * @param string $url Current source URL.
	 * @param int    $target Mapped book, zero if new, negative if ambiguous.
	 * @return array
	 */
	public static function inspect( $source, $url, $target ) {
		$from = self::normalize( $url );
		if ( ! $from || $target < 0 ) {
			return array( 'conflict' => true );
		}
		$attachment = attachment_url_to_postid( $from );
		if ( $attachment && ! Papyron_PDF::attachment_can_be_embedded( $attachment, $target ) ) {
			return array( 'conflict' => true );
		}
		if ( ! $target ) {
			return array( 'conflict' => false );
		}
		$document = get_post_meta( $target, '_papyron_document', true );
		$to       = self::normalize( $document['pdf_url'] ?? '' );
		$linked   = (int) get_post_meta( $target, '_papyron_attachment_id', true );
		if ( ! $to || 'papyron_pdf' !== get_post_type( $target ) || ( $linked && ( ! Papyron_PDF::attachment_can_be_embedded( $linked, $target ) || self::normalize( wp_get_attachment_url( $linked ) ) !== $to ) ) ) {
			return array( 'conflict' => true );
		}
		$version = hash( 'sha256', wp_json_encode( array( $source, $from, $to, $target, $attachment, $linked ) ) );
		$saved   = get_post_meta( $target, self::META, true );
		$valid   = '' === $saved ? $from === $to : $version === $saved;
		return array(
			'conflict' => ! $valid,
			'version'  => $version,
			'from'     => $from,
			'to'       => $to,
			'target'   => $target,
		);
	}

	/**
	 * Record a verified pair on import. Do not depend on source installation for routing.
	 *
	 * @param array $decision Current decision.
	 */
	public static function remember( $decision ) {
		if ( empty( $decision['conflict'] ) && isset( $decision['version'] ) ) {
			update_post_meta( $decision['target'], self::META, $decision['version'] );
		}
	}

	/**
	 * Show conflicting PDF pairs outside the import forms.
	 *
	 * @param string $provider Source name.
	 * @param int    $key Source record ID.
	 * @param array  $decision Current decision.
	 */
	public static function review( $provider, $key, $decision ) {
		if ( empty( $decision['conflict'] ) ) {
			return;
		}
		?>
		<div class="papyron-route-plan">
			<strong><?php echo esc_html( $provider . ' #' . $key . ' — ' . __( 'Migration paused for this record', 'papyron-pdf' ) ); ?></strong>
			<?php if ( empty( $decision['version'] ) ) : ?>
				<p><?php esc_html_e( 'Check source access, duplicate IDs and missing or inconsistent PDF attachments before trying again.', 'papyron-pdf' ); ?></p>
				<?php if ( ( $decision['target'] ?? 0 ) > 0 && 'draft' === get_post_status( $decision['target'] ) ) : ?>
					<a href="<?php echo esc_url( get_edit_post_link( $decision['target'] ) ); ?>"><?php esc_html_e( 'Review this draft and its access rules before publishing', 'papyron-pdf' ); ?></a>
				<?php endif; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Source PDF', 'papyron-pdf' ); ?> <code><?php echo esc_html( $decision['from'] ); ?></code></p>
				<p><a href="<?php echo esc_url( get_edit_post_link( $decision['target'] ) ); ?>"><?php echo esc_html( get_the_title( $decision['target'] ) . ' #' . $decision['target'] ); ?></a> → <code><?php echo esc_html( $decision['to'] ); ?></code></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="papyron_confirm_mapping">
					<input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>">
					<input type="hidden" name="record" value="<?php echo absint( $key ); ?>">
					<?php wp_nonce_field( 'papyron_pair_' . $decision['version'] ); ?>
					<label><input required type="checkbox" name="confirm" value="1"> <?php esc_html_e( 'I verified both PDFs. Use this book for future imports and shortcode replacements.', 'papyron-pdf' ); ?></label>
					<?php submit_button( __( 'Confirm this mapping', 'papyron-pdf' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Rebuild the pair before accepting the nonce bound to the displayed files. */
	public static function confirm() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not authorized.', 'papyron-pdf' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Recompute the nonce action from live records before verifying it.
		$provider  = isset( $_POST['provider'] ) && is_string( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$key       = isset( $_POST['record'] ) ? absint( $_POST['record'] ) : 0;
		$confirmed = isset( $_POST['confirm'] ) && '1' === $_POST['confirm'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$decision = array();
		if ( 'real3d' === $provider && $key ) {
			$decision = Papyron_Migration::decision( $key );
		} elseif ( 'dearflip' === $provider && $key ) {
			$decision = Papyron_External_Migration::scan( $provider )['books'][ 'id:' . $key ]['decision'] ?? array();
		}
		if ( ! $confirmed || empty( $decision['conflict'] ) || empty( $decision['version'] ) || ! current_user_can( 'edit_post', $decision['target'] ) ) {
			wp_die( esc_html__( 'Mapping changed or unavailable. Refresh the migration preview.', 'papyron-pdf' ), '', array( 'response' => 409 ) );
		}
		check_admin_referer( 'papyron_pair_' . $decision['version'] );
		update_post_meta( $decision['target'], self::META, $decision['version'] );
		wp_safe_redirect( add_query_arg( 'external_source', $provider, admin_url( 'admin.php?page=papyron-migration' ) ) );
		exit;
	}
}
