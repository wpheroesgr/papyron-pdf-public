<?php
/**
 * Administrator-only migration rehearsal and saved route inventory.
 *
 * @package Papyron_PDF
 */

defined( 'ABSPATH' ) || exit;

/** Build a local snapshot without document URLs, names, credentials or article text. */
final class Papyron_Migration_Report {
	/** Status codes remain stable in the export regardless of admin locale. */
	private static function labels() {
		return array(
			'ready'      => __( 'Ready to import', 'papyron-pdf' ),
			'skipped'    => __( 'Skipped', 'papyron-pdf' ),
			'restricted' => __( 'Restricted', 'papyron-pdf' ),
			'conflict'   => __( 'Conflict', 'papyron-pdf' ),
			'mapped'     => __( 'Already mapped', 'papyron-pdf' ),
			'waiting'    => __( 'Waiting', 'papyron-pdf' ),
			'active'     => __( 'Active', 'papyron-pdf' ),
		);
	}

	/**
	 * Remember a public record number on its target, never a document URL.
	 *
	 * @param int    $target Destination book.
	 * @param string $provider Provider slug.
	 * @param array  $records Local paths keyed to source post IDs.
	 */
	public static function remember( $target, $provider, $records ) {
		if ( ! $records ) {
			return;
		}
		$saved = (array) get_post_meta( $target, '_papyron_route_records', true );
		foreach ( $records as $path => $number ) {
			$saved[ $path ] = $provider . ':' . absint( $number );
		}
		update_post_meta( $target, '_papyron_route_records', $saved );
	}

	/**
	 * Classify one record or saved path. A restricted source can still have an active old route.
	 *
	 * @param string $key Provider and reference.
	 * @param string $path Local page path.
	 * @param int    $target Current destination.
	 * @param string $issue Blocking source decision.
	 * @param array  $rules Snapshot of registered rules.
	 * @return array
	 */
	private static function row( $key, $path, $target, $issue, $rules ) {
		$target = max( 0, (int) $target );
		$mapped = $path && isset( $rules[ $path ] );
		$error  = $target ? Papyron_Availability::reason( $target ) : '';
		$status = 'ready';
		$reason = __( 'New source record.', 'papyron-pdf' );
		if ( 'restricted' === $issue ) {
			$status = 'restricted';
			$reason = __( 'Check access before publishing. This source is excluded from migration.', 'papyron-pdf' );
		} elseif ( 'conflict' === $issue || ( $mapped && $rules[ $path ] !== $target ) ) {
			$status = 'conflict';
			$reason = __( 'Review the source identity, PDF or existing path owner.', 'papyron-pdf' );
		} elseif ( 'skipped' === $issue ) {
			$status = 'skipped';
			$reason = __( 'No supported public PDF reference.', 'papyron-pdf' );
		} elseif ( $error ) {
			$status = 'waiting';
			$reason = $error;
		} elseif ( $mapped ) {
			$status = 'active';
			$reason = __( 'The saved redirect has a public destination.', 'papyron-pdf' );
		} elseif ( $target ) {
			$status = 'mapped';
			$reason = $path ? __( 'Book imported. Path not yet saved.', 'papyron-pdf' ) : __( 'Book imported without a standalone path.', 'papyron-pdf' );
		} elseif ( ! $path ) {
			$reason = __( 'No standalone path. Only the book can be imported.', 'papyron-pdf' );
		}
		$destination = $target && ! $error ? get_permalink( $target ) : '';
		return array(
			'source'      => $key,
			'path'        => $path,
			'book'        => $target,
			'destination' => $destination ? (string) wp_parse_url( $destination, PHP_URL_PATH ) : '',
			'status'      => $status,
			'reason'      => $reason,
		);
	}

	/**
	 * Reconcile a primary or external scan with saved paths.
	 *
	 * @param string $provider Source slug.
	 * @param array  $scan Real3D IDs or external scan.
	 * @return array
	 */
	public static function build( $provider, $scan ) {
		$rules   = Papyron_Books::rules();
		$auto    = get_option( Papyron_Migration_Redirects::OPTION, array() );
		$rows    = array();
		$history = array();
		if ( 'real3d' === $provider ) {
			foreach ( $scan as $id ) {
				$decision = Papyron_Migration::decision( $id );
				$path     = Papyron_Migration_Redirects::source_path( $decision['post_id'] ?? 0, 'r3d' );
				$issue    = $decision['issue'] ?? ( $decision['conflict'] ? 'conflict' : '' );
				$rows[]   = self::row( 'real3d:' . $id, $path, Papyron_Migration::map( $id ), $issue, $rules );
			}
		} else {
			foreach ( $scan['books'] as $book ) {
				$issue = $book['decision']['conflict'] ? 'conflict' : '';
				$ids   = $book['records'] ?? array();
				if ( ! $ids ) {
					$key    = str_starts_with( $book['key'], 'id:' ) ? absint( substr( $book['key'], 3 ) ) : substr( hash( 'sha256', $book['key'] ), 0, 16 );
					$rows[] = self::row( $provider . ':' . $key, '', $book['target'], $issue, $rules );
				}
				foreach ( $ids as $id => $path ) {
					$rows[] = self::row( $provider . ':' . $id, $path, $book['target'], $issue, $rules );
				}
			}
			foreach ( $scan['excluded'] ?? array() as $id => $issue ) {
				$rows[] = self::row( $provider . ':' . $id, '', 0, $issue, $rules );
			}
		}
		$indexed = array_column( $rows, null, 'source' );
		foreach ( $auto as $path => $target ) {
			$records = get_post_meta( $target, '_papyron_route_records', true );
			$old_id  = absint( get_post_meta( $target, '_papyron_real3d_id', true ) );
			$key     = $records[ $path ] ?? ( $old_id ? 'real3d:' . $old_id : 'legacy:' . $target );
			if ( ! preg_match( '/^(real3d|dearflip|pdf_poster|legacy):[0-9]+$/D', $key ) ) {
				$key = 'legacy:' . $target;
			}
			if ( ! str_starts_with( $key, $provider . ':' ) && ! ( 'real3d' === $provider && str_starts_with( $key, 'legacy:' ) ) ) {
				continue;
			}
			$saved = self::row( $key, $path, $target, '', $rules );
			$live  = $indexed[ $key ] ?? null;
			if ( ! $live ) {
				$saved['review'] = __( 'Source unavailable. Saved path retained.', 'papyron-pdf' );
			} elseif ( $live['path'] !== $path || $live['book'] !== $target || in_array( $live['status'], array( 'restricted', 'skipped', 'conflict' ), true ) ) {
				$saved['review'] = __( 'Source changed. Review this saved path before removing the old plugin.', 'papyron-pdf' );
			}
			$history[] = $saved;
		}
		$counts = array_fill_keys( array_keys( self::labels() ), 0 );
		foreach ( $rows as $row ) {
			++$counts[ $row['status'] ];
		}
		return array(
			'provider'          => $provider,
			'counts'            => $counts,
			'records'           => $rows,
			'saved'             => $history,
			'rollback_all'      => count( $auto ),
			'unresolved_embeds' => max( 0, ( $scan['unresolved'] ?? 0 ) - count( $scan['excluded'] ?? array() ) ),
		);
	}

	/**
	 * Show the same data exported by the local download button.
	 *
	 * @param array $report Public path inventory and record counts.
	 */
	public static function render( $report ) {
		if ( ! current_user_can( 'manage_options' ) || ( ! $report['records'] && ! $report['saved'] && ! $report['unresolved_embeds'] ) ) {
			return;
		}
		$labels = self::labels();
		?>
		<details class="papyron-route-plan papyron-report">
			<summary><?php esc_html_e( 'Migration report', 'papyron-pdf' ); ?> · <?php echo esc_html( $report['provider'] ); ?> (<?php echo count( $report['records'] ); ?>)</summary>
			<p>
			<?php foreach ( $report['counts'] as $status => $total ) : ?>
				<span><?php echo esc_html( $labels[ $status ] . ' (' . $total . ')' ); ?></span>
			<?php endforeach; ?>
			</p>
			<p><?php esc_html_e( 'Unresolved embeds', 'papyron-pdf' ); ?> (<?php echo (int) $report['unresolved_embeds']; ?>) · <?php esc_html_e( 'Rollback removes imported paths across all sources', 'papyron-pdf' ); ?> (<?php echo (int) $report['rollback_all']; ?>)</p>
			<button class="button" type="button" data-report="<?php echo esc_attr( wp_json_encode( $report ) ); ?>"><?php esc_html_e( 'Download report (JSON)', 'papyron-pdf' ); ?></button>
			<?php
			foreach ( array(
				'records' => __( 'Current records', 'papyron-pdf' ),
				'saved'   => __( 'Saved imported paths', 'papyron-pdf' ),
			) as $group => $title ) :
				?>
																	<?php
																	if ( ! $report[ $group ] ) {
																		continue; }
																	?>
				<div class="papyron-migration-table-wrap">
					<table class="widefat striped">
						<caption><?php echo esc_html( $title ); ?> (<?php echo count( $report[ $group ] ); ?>)</caption>
						<thead><tr><th><?php esc_html_e( 'Source', 'papyron-pdf' ); ?></th><th><?php esc_html_e( 'Old path', 'papyron-pdf' ); ?></th><th><?php esc_html_e( 'Destination', 'papyron-pdf' ); ?></th><th><?php esc_html_e( 'Status', 'papyron-pdf' ); ?></th></tr></thead>
						<tbody>
																	<?php foreach ( $report[ $group ] as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['source'] ); ?></td>
								<td><?php echo esc_html( $row['path'] ); ?></td>
								<td><?php echo esc_html( $row['destination'] ? $row['destination'] : ( $row['book'] ? '#' . $row['book'] : '—' ) ); ?></td>
								<td><strong><?php echo esc_html( $labels[ $row['status'] ] ); ?></strong><br><?php echo esc_html( $row['reason'] ); ?>
																		<?php if ( isset( $row['review'] ) ) : ?>
									<br><strong><?php echo esc_html( $row['review'] ); ?></strong>
								<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endforeach; ?>
		</details>
		<?php
	}
}
