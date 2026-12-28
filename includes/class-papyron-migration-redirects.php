<?php
/**
 * Permanent redirects captured while source plugins still supply permalinks.
 *
 * @package Papyron_PDF
 */

defined( 'ABSPATH' ) || exit;

/** Store only local paths and Papyron IDs, independently of source records. */
final class Papyron_Migration_Redirects {
	const OPTION = 'papyron_migration_redirects';

	/**
	 * Resolve a public standalone book, never its embedding article.
	 *
	 * @param int    $id Source post.
	 * @param string $type Expected post type.
	 * @return string
	 */
	public static function source_path( $id, $type ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || $type !== $post->post_type || ! post_type_exists( $type ) || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password ) {
			return '';
		}
		$url = get_permalink( $post );
		return $url ? Papyron_Books::path( $url ) : '';
	}

	/**
	 * Index Real3D by its shortcode ID, distinct from the WordPress ID.
	 *
	 * @param array $ids Real3D IDs.
	 * @return array
	 */
	public static function real3d( $ids ) {
		if ( ! post_type_exists( 'r3d' ) ) {
			return array();
		}
		$rows = array();
		foreach ( $ids as $key ) {
			$pair = Papyron_Migration::decision( $key );
			if ( $pair['conflict'] || empty( $pair['post_id'] ) ) {
				continue;
			}
			$book = get_option( 'real3dflipbook_' . $key );
			$path = self::source_path( $pair['post_id'], 'r3d' );
			if ( $path ) {
				$rows[ $key ] = array(
					'paths'  => array( $path ),
					'title'  => $book['name'] ?? 'PDF ' . $key,
					'target' => Papyron_Migration::map( $key ),
				);
			}
		}
		return $rows;
	}

	/**
	 * Preview mappings, including previously imported books.
	 *
	 * @param array  $rows Import records.
	 * @param string $source Source slug.
	 * @return bool Whether rules can be added.
	 */
	public static function preview( $rows, $source ) {
		$rules     = Papyron_Books::rules();
		$available = false;
		$items     = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['decision']['conflict'] ) ) {
				continue;
			}
			foreach ( $row['paths'] ?? array() as $path ) {
				$target = $row['target'];
				$label  = $row['title'];
				if ( $target && 'publish' === get_post_status( $target ) ) {
					$label = get_permalink( $target );
				} else {
					$label .= ' (' . __( 'URL assigned on publication', 'papyron-pdf' ) . ')';
				}
				if ( isset( $rules[ $path ] ) ) {
					$label .= $rules[ $path ] === $target ? ' · ' . __( 'Already mapped', 'papyron-pdf' ) : ' · ' . __( 'Conflict, skipped', 'papyron-pdf' );
				} else {
					$available = true;
				}
				$items[] = array( $path, $label );
			}
		}
		?>
		<div class="papyron-route-plan">
			<label><input type="checkbox" id="papyron-auto-<?php echo esc_attr( $source ); ?>" name="papyron_auto" value="1" 
			<?php
			checked( $available );
			disabled( ! $available );
			?>
			> <strong><?php esc_html_e( 'Create 301 redirects automatically', 'papyron-pdf' ); ?></strong></label>
			<p><?php esc_html_e( 'Only public standalone flipbook pages are eligible. Import before removing the source plugin. Redirects start when the new book is public and remain after uninstall. Existing rules are preserved.', 'papyron-pdf' ); ?></p>
			<details><summary><?php esc_html_e( 'Preview redirects', 'papyron-pdf' ); ?> (<?php echo count( $items ); ?>)</summary>
			<?php foreach ( $items as $item ) : ?>
				<p><code><?php echo esc_html( $item[0] ); ?></code> → <?php echo esc_html( $item[1] ); ?></p>
			<?php endforeach; ?>
			<?php if ( ! $items ) : ?>
				<p><?php esc_html_e( 'No eligible local permalinks found. Check the source plugin and permalink settings or add paths manually.', 'papyron-pdf' ); ?></p>
			<?php endif; ?>
			</details>
		</div>
		<?php
		return $available;
	}

	/**
	 * Add only missing paths. Never replace a manual mapping.
	 *
	 * @param array  $paths Validated source paths.
	 * @param int    $target Imported book.
	 * @param string $provider Source plugin.
	 * @param array  $records Source IDs by path.
	 * @return int
	 */
	public static function capture( $paths, $target, $provider = '', $records = array() ) {
		if ( ! $paths || ! $target || 'papyron_pdf' !== get_post_type( $target ) ) {
			return 0;
		}
		return (int) Papyron_Books::write_rules(
			static function () use ( $paths, $target, $provider, $records ) {
				$auto = get_option( self::OPTION, array() );
				$new  = array_diff_key( array_fill_keys( $paths, (int) $target ), Papyron_Books::rules() );
				if ( ! $new || ! update_option( self::OPTION, $auto + $new, false ) ) {
					return 0;
				}
				Papyron_Migration_Report::remember( $target, $provider, array_intersect_key( $records, $new ) );
				return count( $new );
			}
		);
	}

	/**
	 * Bind approval to the complete displayed batch, including destinations.
	 *
	 * @param array $auto Imported routes.
	 * @return string
	 */
	private static function revision( $auto ) {
		ksort( $auto );
		return 'papyron_undo_' . count( $auto ) . '_' . hash( 'sha256', wp_json_encode( $auto ) );
	}

	/** Display saved paths even after the source plugin is gone. */
	public static function recovery() {
		$auto = get_option( self::OPTION, array() );
		if ( ! $auto ) {
			return;
		}
		?>
		<form class="papyron-route-plan" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="papyron_undo_redirects">
			<?php wp_nonce_field( 'papyron_undo_redirects' ); ?>
			<?php wp_nonce_field( self::revision( $auto ), 'papyron_batch_revision', false ); ?>
			<details><summary><?php esc_html_e( 'Imported 301 redirects', 'papyron-pdf' ); ?> (<?php echo count( $auto ); ?>)</summary>
			<?php foreach ( $auto as $path => $id ) : ?>
				<?php $reason = Papyron_Availability::reason( $id ); ?>
				<p><code><?php echo esc_html( $path ); ?></code> → <a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a>
				<?php echo esc_html( $reason ? $reason : get_permalink( $id ) ); ?></p>
			<?php endforeach; ?>
			<p><?php esc_html_e( 'Remove all imported redirects across all plugins. Manual paths, books and shortcodes stay unchanged. Browsers may cache permanent redirects.', 'papyron-pdf' ); ?></p>
			<label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'Confirm removal', 'papyron-pdf' ); ?></label>
			<?php submit_button( __( 'Roll back imported redirects', 'papyron-pdf' ), 'secondary', 'submit', false ); ?>
			</details>
		</form>
		<?php
	}

	/**
	 * Remove only the reviewed batch, while holding the same lock as capture.
	 *
	 * @param string $revision Signed snapshot from the confirmation form.
	 * @return bool
	 */
	private static function remove_batch( $revision ) {
		return Papyron_Books::write_rules(
			static function () use ( $revision ) {
				$auto = get_option( self::OPTION, array() );
				if ( ! $auto || ! wp_verify_nonce( $revision, self::revision( $auto ) ) ) {
					return false;
				}
				return delete_option( self::OPTION );
			}
		);
	}

	/** Remove only migration-owned entries. */
	public static function rollback() {
		check_admin_referer( 'papyron_undo_redirects' );
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['confirm'] ) || '1' !== $_POST['confirm'] ) {
			wp_die( esc_html__( 'Not authorized.', 'papyron-pdf' ), '', array( 'response' => 403 ) );
		}
		$removed = isset( $_POST['papyron_batch_revision'] ) && is_string( $_POST['papyron_batch_revision'] ) && self::remove_batch( sanitize_text_field( wp_unslash( $_POST['papyron_batch_revision'] ) ) );
		if ( ! $removed ) {
			wp_die( esc_html__( 'Reload the migration preview and review the imported redirects again.', 'papyron-pdf' ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=papyron-migration' ) );
		exit;
	}
}
