<?php
/**
 * Incidents tab: lists the fatal errors that were caught.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incidents_Tab
 *
 * A paginated table of the incidents Lite detected, plus a small box with the e-mail settings.
 * Lite only lists: each row links to the Debug Pro tabs that fix the incident. Without Pro those
 * tabs show an upsell card, with Pro they are the real screens. The error message is shown with a
 * native <details> element. Rows can be deleted one by one or in bulk; a tiny script only adds the
 * "Select All" helpers and the delete confirmation, so the form also works without it.
 */
class Debug_This_Incidents_Tab extends Debug_This_Tab {

	/**
	 * Slug of the tab.
	 *
	 * @var string
	 */
	const TAB_SLUG = 'incidents';

	/**
	 * On multisite the tab shows server details and network-wide data, so only super admins may use it.
	 *
	 * @var bool
	 */
	const SUPER_ADMIN_ONLY = true;

	/**
	 * Rows per page.
	 *
	 * @var int
	 */
	const PER_PAGE = 20;

	/**
	 * Action name used by the e-mail settings form (admin-post.php) and its nonce.
	 *
	 * @var string
	 */
	const SAVE_ACTION = 'debug_this_save_incident_settings';

	/**
	 * Action name used by the delete form (admin-post.php) and its nonce.
	 *
	 * @var string
	 */
	const DELETE_ACTION = 'debug_this_delete_incidents';

	/**
	 * Name of the nonce field of the delete form.
	 *
	 * Not the default "_wpnonce": the e-mail settings form prints one on the same page, and ids must stay unique.
	 *
	 * @var string
	 */
	const DELETE_NONCE = 'debug_this_delete_nonce';

	/**
	 * Slug of the Pro tab that proposes AI fixes.
	 *
	 * @var string
	 */
	const AI_TAB = 'ai-assistant';

	/**
	 * Slug of the Pro tab with the recovery options of an incident.
	 *
	 * @var string
	 */
	const RECOVERY_TAB = 'recovery';

	/**
	 * Registers the tab, its content and the settings handler.
	 */
	public function __construct() {
		parent::__construct();
		add_action( 'admin_post_' . self::SAVE_ACTION, [ $this, 'handle_save' ] );
		add_action( 'admin_post_' . self::DELETE_ACTION, [ $this, 'handle_delete' ] );
	}

	/**
	 * Returns the tab definition (label, order, icon and unresolved-incidents badge).
	 *
	 * @return array{label:string,priority:int,icon:string,badge:int}
	 */
	public static function get_definition(): array {
		return [
			'label'    => __( 'Incidents', 'debug-this' ),
			'priority' => 25,
			'icon'     => 'dashicons-warning',
			// Unresolved incidents, shared (and cached) with the menu bubble; 0 hides the badge.
			'badge'    => Debug_This_Admin::get_unresolved_count(),
		];
	}

	/**
	 * Prints the tab: the e-mail settings, then the table of incidents.
	 *
	 * @return void
	 */
	public function render(): void {
		// Read-only view parameters: a page number and a row to highlight. Neither changes any data.
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$open = isset( $_GET['incident'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_GET['incident'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Result of a save or delete this very user just made (stored for them before the redirect).
		$this->render_notice();

		// A link to one incident (e-mail, Debug Pro) carries no page number: jump to the page that lists it.
		// An explicit "paged" is left alone, so the pagination links keep working.
		if ( '' !== $open && ! isset( $_GET['paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$page = Debug_This_Incident_Store::page_of( $open, self::PER_PAGE );
		}

		$this->render_settings();

		$data = Debug_This_Incident_Store::page( $page, self::PER_PAGE );

		if ( empty( $data['items'] ) ) {
			echo '<p>' . esc_html__( 'No fatal errors have been caught. If one happens, it will be listed here.', 'debug-this' ) . '</p>';

			return;
		}

		// Small script for "Select All", the selection counter and the delete confirmation. Footer, only on this tab.
		wp_enqueue_script(
			'debug-this-incidents',
			DEBUG_THIS_URL . 'assets/js/debug-this-incidents.js',
			[],
			DEBUG_THIS_VERSION,
			true
		);

		// What Debug Pro stored for these incidents (applied files, autonomous result), read in a single query.
		// The list never decrypts a proposal: it only learns which incidents have one ("proposal_stored").
		$payloads = Debug_This_Incident_Store::get_payloads( array_column( $data['items'], 'id' ) );

		// Only the opened incident (?incident=<id>) has its proposal decrypted: at most one decryption per page load.
		// It exists in $payloads only when it is on this page.
		if ( '' !== $open && ! empty( $payloads[ $open ]['proposal_stored'] ) ) {
			$payloads[ $open ] = Debug_This_Incident_Store::get_payload( $open );
		}

		// The diff table of a changed file is styled by the core "revisions" stylesheet; load it only when needed.
		if ( ! empty( $payloads ) ) {
			wp_enqueue_style( 'revisions' );
		}

		$this->render_table( $data['items'], (string) $open, $payloads );
		$this->render_pagination( (int) $data['total'], $page );
	}

	/**
	 * Saves the e-mail settings (admin-post.php handler).
	 *
	 * @return void
	 */
	public function handle_save(): void {
		$this->authorize( self::SAVE_ACTION );

		// The nonce was verified by authorize() above. A checkbox that is not ticked is not posted at all.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by authorize().
		$enabled = isset( $_POST['email_enabled'] );
		$raw     = isset( $_POST['emails'] ) ? sanitize_textarea_field( wp_unslash( $_POST['emails'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// The settings class drops invalid and duplicate addresses and caps the list.
		Debug_This_Incident_Settings::save( $enabled, $raw );

		$this->finish( 'success', __( 'Settings saved.', 'debug-this' ) );
	}

	/**
	 * Prints the box with the e-mail on/off switch and the extra recipients.
	 *
	 * @return void
	 */
	protected function render_settings(): void {
		$settings = Debug_This_Incident_Settings::get();
		?>
		<form class="mb-6" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<?php wp_nonce_field( self::SAVE_ACTION ); ?>

			<h2><?php esc_html_e( 'E-mail alerts', 'debug-this' ); ?></h2>
			<p class="description">
				<?php
				/* translators: %s: the site admin e-mail address. */
				echo esc_html( sprintf( __( 'An e-mail is sent when a fatal error is caught (at most one per error per hour). The site admin (%s) always receives it.', 'debug-this' ), (string) get_option( 'admin_email' ) ) );
				?>
			</p>

			<p>
				<label>
					<input type="checkbox" name="email_enabled" value="1" <?php checked( $settings['email_enabled'] ); ?> />
					<?php esc_html_e( 'Send an e-mail when a fatal error is caught', 'debug-this' ); ?>
				</label>
			</p>

			<p>
				<label for="debug-this-incident-emails"><strong><?php esc_html_e( 'Extra recipients', 'debug-this' ); ?></strong></label><br />
				<textarea id="debug-this-incident-emails" name="emails" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $settings['emails'] ) ); ?></textarea>
				<span class="description">
					<?php
					/* translators: %d: the most extra recipients accepted. */
					echo esc_html( sprintf( __( 'One address per line, at most %d. Invalid addresses are ignored.', 'debug-this' ), Debug_This_Incident_Settings::MAX_EMAILS ) );
					?>
				</span>
			</p>

			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'debug-this' ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * Prints the table of incidents.
	 *
	 * @param array<int,array<string,mixed>>    $items    Incidents of the page.
	 * @param string                            $open     Id of the row to highlight, or an empty string.
	 * @param array<string,array<string,mixed>> $payloads Stored AI data of the incidents, keyed by incident id.
	 *
	 * @return void
	 */
	protected function render_table( array $items, string $open, array $payloads = [] ): void {
		?>
		<?php // One form wraps the whole table: the row checkboxes, both toolbars and every delete button post together. ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-debug-this-incidents-form>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>" />
			<?php wp_nonce_field( self::DELETE_ACTION, self::DELETE_NONCE, false ); ?>

			<?php $this->render_toolbar(); ?>

		<?php // "data-open" is the id of the highlighted row: Debug Pro's script opens that row's details. ?>
		<table class="widefat striped debug-this-incidents" data-open="<?php echo esc_attr( $open ); ?>">
			<thead>
				<tr>
					<?php // Empty header: the cells below only hold the row checkboxes. ?>
					<th scope="col" class="w-10"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'debug-this' ); ?></span></th>
					<th><?php esc_html_e( 'Incident ID', 'debug-this' ); ?></th>
					<th><?php esc_html_e( 'Time', 'debug-this' ); ?></th>
					<th><?php esc_html_e( 'Culprit', 'debug-this' ); ?></th>
					<th><?php esc_html_e( 'What was done', 'debug-this' ); ?></th>
					<th><?php esc_html_e( 'Status', 'debug-this' ); ?></th>
					<th><?php esc_html_e( 'Error', 'debug-this' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'debug-this' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $incident ) { ?>
					<tr id="incident-<?php echo esc_attr( (string) $incident['id'] ); ?>"<?php echo (string) $incident['id'] === $open ? ' style="background:#fff8e5;"' : ''; ?>>
						<td>
							<?php // The id is hex only; it is escaped again for the attribute. ?>
							<input type="checkbox" name="incidents[]" value="<?php echo esc_attr( (string) $incident['id'] ); ?>" class="m-0" />
						</td>
						<?php // The incident id is hex only (generated by the store); it is escaped on output anyway. ?>
						<td><code><?php echo esc_html( (string) $incident['id'] ); ?></code></td>
						<td>
							<?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $incident['time'] ) ); ?>
							<?php if ( (int) $incident['count'] > 1 ) { ?>
								<span class="description">&times;<?php echo esc_html( (string) (int) $incident['count'] ); ?></span>
							<?php } ?>
						</td>
						<td>
							<?php echo esc_html( '' !== (string) $incident['culprit_slug'] ? (string) ( $incident['culprit_name'] ?? $incident['culprit_slug'] ) : __( 'Not identified', 'debug-this' ) ); ?>
							<?php if ( '' !== (string) $incident['culprit_type'] ) { ?>
								<span class="description">(<?php echo esc_html( (string) $incident['culprit_type'] ); ?>)</span>
							<?php } ?>
						</td>
						<td><?php echo esc_html( Debug_This_Incident_Labels::action( $incident ) ); ?></td>
						<?php // The class lets Debug Pro refresh the status in place after an AI fix, approve or undo. ?>
						<td class="debug-this-status"><?php echo esc_html( Debug_This_Incident_Labels::status( (string) $incident['status'] ) ); ?></td>
						<td><?php $this->render_error( $incident, $payloads[ (string) $incident['id'] ] ?? [], (string) $incident['id'] === $open ); ?></td>
						<td>
							<?php // The fix links (or Pro's buttons) first, then Delete, which exists for every incident. ?>
							<div class="flex flex-col items-start gap-2">
								<div><?php $this->render_fix_links( $incident ); ?></div>
								<?php $this->render_delete_button( (string) $incident['id'] ); ?>
							</div>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>

			<?php $this->render_toolbar(); ?>
		</form>
		<?php
	}

	/**
	 * Prints the error, the incident details and what the AI did, inside one native <details> element.
	 *
	 * The message was masked by the redactor before it was stored, and is escaped here. The AI part
	 * only appears when Debug Pro stored something for the incident. Only the opened incident's proposal is
	 * decrypted (see render()); the others carry a flag and a link.
	 *
	 * @param array<string,mixed> $incident An incident.
	 * @param array<string,mixed> $payload  Stored AI data of the incident (empty when Debug Pro never touched it).
	 * @param bool                $is_open  Whether this is the incident named by the "incident" view parameter: its details start open.
	 *
	 * @return void
	 */
	protected function render_error( array $incident, array $payload = [], bool $is_open = false ): void {
		$message = (string) ( $incident['message'] ?? '' );

		// Nothing to show: no message and no AI data.
		if ( '' === $message && empty( $payload ) ) {
			echo '<span class="description">&mdash;</span>';

			return;
		}
		?>
		<details<?php echo $is_open ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Display details', 'debug-this' ); ?></summary>
			<?php if ( '' !== $message ) { ?>
				<p><code><?php echo esc_html( (string) ( $incident['error_type'] ?? '' ) . ': ' . $message ); ?></code></p>
				<p class="description">
					<?php
					/* translators: 1: file path, 2: line number. */
					echo esc_html( sprintf( __( 'In %1$s, line %2$d.', 'debug-this' ), (string) ( $incident['file'] ?? '' ), (int) ( $incident['line'] ?? 0 ) ) );
					?>
				</p>
			<?php } ?>
			<?php $this->render_incident_details( $incident ); ?>
			<?php $this->render_ai_section( (string) ( $incident['id'] ?? '' ), $payload ); ?>
		</details>
		<?php
	}

	/**
	 * Prints the links to the Pro tabs that fix an incident.
	 *
	 * The links only exist when a plugin or theme was identified, as there is nothing to fix otherwise.
	 * Without Debug Pro the tabs show an upsell card. With it, Pro hooks "debug_this_incident_fix_cell"
	 * and prints its own buttons (the incident is passed as the only argument) instead of these links.
	 *
	 * @param array<string,mixed> $incident An incident.
	 *
	 * @return void
	 */
	protected function render_fix_links( array $incident ): void {
		if ( '' === (string) $incident['culprit_slug'] ) {
			echo '<span class="description">&mdash;</span>';

			return;
		}

		// When Debug Pro is active it owns the cell: its "Fix with AI" button runs the AI on this very page,
		// so the links below (which only lead to Pro's tabs, or to an upsell without Pro) are not needed.
		if ( has_action( 'debug_this_incident_fix_cell' ) ) {
			do_action( 'debug_this_incident_fix_cell', $incident );

			return;
		}

		// The id is hex only (it was generated by the store), and is cleaned again before it goes in a URL.
		$id = preg_replace( '/[^a-f0-9]/', '', (string) $incident['id'] );

		printf(
			'<a href="%1$s" class="">%2$s</a><hr><a href="%3$s" class="">%4$s</a>',
			esc_url( add_query_arg( 'incident', $id, Debug_This_Admin::get_tab_url( self::AI_TAB ) ) ),
			esc_html__( 'Fix with AI', 'debug-this' ),
			esc_url( add_query_arg( 'incident', $id, Debug_This_Admin::get_tab_url( self::RECOVERY_TAB ) ) ),
			esc_html__( 'Recovery options', 'debug-this' )
		);
	}

	/**
	 * Prints the page links when there is more than one page.
	 *
	 * @param int $total Total number of incidents.
	 * @param int $page  Current page.
	 *
	 * @return void
	 */
	protected function render_pagination( int $total, int $page ): void {
		$total_pages = (int) ceil( $total / self::PER_PAGE );

		if ( $total_pages < 2 ) {
			return;
		}

		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			(string) paginate_links(
				[
					'base'      => add_query_arg( 'paged', '%#%', Debug_This_Admin::get_tab_url( self::TAB_SLUG ) ),
					'format'    => '',
					'current'   => $page,
					'total'     => $total_pages,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				]
			)
		);
		echo '</div></div>';
	}

	/**
	 * Deletes incidents (admin-post.php handler).
	 *
	 * Serves both the single "Delete" button of a row (posts "delete_one") and the "Delete selected"
	 * buttons of the toolbars (post the ticked "incidents[]"). A single delete wins when both are present,
	 * because the user clicked that row on purpose, whatever else was ticked.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		$this->authorize( self::DELETE_ACTION, self::DELETE_NONCE );

		$raw = [];

		// The nonce was verified by authorize() above.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by authorize().
		if ( isset( $_POST['delete_one'] ) ) {
			$raw = [ sanitize_text_field( wp_unslash( $_POST['delete_one'] ) ) ];
		} elseif ( isset( $_POST['incidents'] ) && is_array( $_POST['incidents'] ) ) {
			// Each value is unslashed and sanitized as text here, then reduced to hex below.
			$raw = array_map( 'sanitize_text_field', wp_unslash( $_POST['incidents'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Ids are hex only (the store generates them), so anything else is dropped. Duplicates and empties go too.
		$ids = array_values( array_unique( array_filter( array_map( [ $this, 'clean_id' ], $raw ) ) ) );

		// The store keeps at most MAX_INCIDENTS rows, so a longer list can only be a forged request.
		$ids     = array_slice( $ids, 0, Debug_This_Incident_Store::MAX_INCIDENTS );
		$deleted = [] !== $ids ? Debug_This_Incident_Store::delete_many( $ids ) : 0;

		if ( $deleted > 0 ) {
			// The admin notice would keep pointing at a deleted incident, so it is dismissed once nothing is left to fix.
			if ( 0 === Debug_This_Incident_Store::count_unresolved() ) {
				Debug_This_Incident_Store::clear_notice();
			}

			/**
			 * Fires after incidents were deleted from the list.
			 *
			 * Add-ons (Debug Pro) use it to remove what they keep for an incident, such as backups.
			 *
			 * @param string[] $ids Ids that were asked to be deleted.
			 */
			do_action( 'debug_this_incidents_deleted', $ids );
		}

		if ( $deleted < 1 ) {
			$this->finish( 'warning', __( 'No incidents were selected.', 'debug-this' ) );
		}

		$this->finish(
			'success',
			sprintf(
				/* translators: %d: number of incidents deleted. */
				_n( '%d incident deleted.', '%d incidents deleted.', $deleted, 'debug-this' ),
				$deleted
			)
		);
	}

	/**
	 * Reduces an incident id to its hex characters.
	 *
	 * @param mixed $id Raw id.
	 *
	 * @return string
	 */
	protected function clean_id( $id ): string {
		return preg_replace( '/[^a-f0-9]/', '', (string) $id );
	}

	/**
	 * Prints the bar above and below the table: "Select All", "Delete selected" and the selection counter.
	 *
	 * It is printed twice, so it uses data attributes (not ids) that the script finds with querySelectorAll.
	 * The script switches the label of "Select All" and disables "Delete selected" while nothing is ticked.
	 *
	 * @return void
	 */
	protected function render_toolbar(): void {
		/* translators: %d: number of incidents ticked in the list. */
		$count_template = __( '%d selected', 'debug-this' );
		?>
		<div class="flex flex-wrap items-center gap-2 my-3">
			<button
				type="button"
				class="button"
				data-debug-this-select-all
				data-label-select="<?php echo esc_attr__( 'Select All', 'debug-this' ); ?>"
				data-label-clear="<?php echo esc_attr__( 'Deselect All', 'debug-this' ); ?>"
			><?php esc_html_e( 'Select All', 'debug-this' ); ?></button>

			<button
				type="submit"
				class="button"
				data-debug-this-bulk-delete
				data-confirm="<?php echo esc_attr__( 'Delete the selected incidents? This cannot be undone.', 'debug-this' ); ?>"
			><?php esc_html_e( 'Delete selected', 'debug-this' ); ?></button>

			<?php // "%d" is replaced by the script with the number of ticked rows. ?>
			<span class="description" data-debug-this-selected-count data-template="<?php echo esc_attr( $count_template ); ?>"></span>
		</div>
		<?php
	}

	/**
	 * Prints the Delete button of one row.
	 *
	 * It is a submit button of the table form (a form cannot be nested inside the form), named "delete_one",
	 * so only its own id is posted as the one to delete.
	 *
	 * @param string $id Incident id.
	 *
	 * @return void
	 */
	protected function render_delete_button( string $id ): void {
		?>
		<button
			type="submit"
			name="delete_one"
			value="<?php echo esc_attr( $this->clean_id( $id ) ); ?>"
			class="button-link text-red-700 hover:text-red-900 cursor-pointer"
			data-confirm="<?php echo esc_attr__( 'Delete this incident? This cannot be undone.', 'debug-this' ); ?>"
		><?php esc_html_e( 'Delete', 'debug-this' ); ?></button>
		<?php
	}

	/**
	 * Prints the facts of an incident that the table columns do not show.
	 *
	 * @param array<string,mixed> $incident An incident.
	 *
	 * @return void
	 */
	protected function render_incident_details( array $incident ): void {
		$format = 'Y-m-d H:i:s';
		$rows   = [
			__( 'First seen', 'debug-this' ) => wp_date( $format, (int) ( $incident['time'] ?? 0 ) ),
		];

		// The last occurrence and the counter only mean something once the error repeated.
		if ( (int) ( $incident['count'] ?? 1 ) > 1 ) {
			$rows[ __( 'Last seen', 'debug-this' ) ]   = wp_date( $format, (int) ( $incident['last_time'] ?? 0 ) );
			$rows[ __( 'Occurrences', 'debug-this' ) ] = (string) (int) $incident['count'];
		}

		// These fields exist only when the recorder could identify them.
		if ( '' !== (string) ( $incident['culprit_version'] ?? '' ) ) {
			$rows[ __( 'Culprit version', 'debug-this' ) ] = (string) $incident['culprit_version'];
		}

		if ( '' !== (string) ( $incident['url'] ?? '' ) ) {
			$rows[ __( 'Request', 'debug-this' ) ] = (string) $incident['url'];
		}

		$rows[ __( 'Incident ID', 'debug-this' ) ] = (string) ( $incident['id'] ?? '' );

		echo '<ul>';

		foreach ( $rows as $label => $value ) {
			echo '<li><strong>' . esc_html( (string) $label ) . ':</strong> ' . esc_html( $value ) . '</li>';
		}

		echo '</ul>';
	}

	/**
	 * Prints what Debug Pro's AI found and did for an incident.
	 *
	 * Reads the stored payload: "proposal" (cause, explanation, recommendations, files), "applied"
	 * (the files written) and "autonomous" (the result of an automatic fix). Everything in it comes from
	 * an AI answer, so every value is escaped and nothing is trusted to have the expected type.
	 *
	 * Only the opened incident carries its decrypted proposal. Another incident that has one carries
	 * "proposal_stored" and gets a link that opens it; one whose proposal cannot be read carries
	 * "proposal_unreadable" and gets a message.
	 *
	 * @param string              $id      Incident id (used only for the link).
	 * @param array<string,mixed> $payload Stored AI data of the incident.
	 *
	 * @return void
	 */
	protected function render_ai_section( string $id, array $payload ): void {
		$proposal   = isset( $payload['proposal'] ) && is_array( $payload['proposal'] ) ? $payload['proposal'] : [];
		$applied    = isset( $payload['applied'] ) && is_array( $payload['applied'] ) ? $payload['applied'] : [];
		$auto       = isset( $payload['autonomous'] ) && is_array( $payload['autonomous'] ) ? $payload['autonomous'] : [];
		$unreadable = ! empty( $payload['proposal_unreadable'] );
		$stored     = ! empty( $payload['proposal_stored'] );

		// Debug Pro never analysed this incident.
		if ( empty( $proposal ) && empty( $auto ) && ! $unreadable && ! $stored ) {
			return;
		}

		echo '<h4>' . esc_html__( 'What the AI did', 'debug-this' ) . '</h4>';

		// Result of an automatic (Autonomous WP) run, with the sentence Pro stored about it.
		if ( ! empty( $auto ) ) {
			$labels = [
				'fixed'   => __( 'Fixed automatically', 'debug-this' ),
				'skipped' => __( 'No automatic fix was attempted', 'debug-this' ),
			];
			$result = $labels[ (string) ( $auto['result'] ?? '' ) ] ?? __( 'The automatic fix did not work', 'debug-this' );

			$this->render_text_block( __( 'Result', 'debug-this' ), $result . ( isset( $auto['at'] ) ? ' (' . wp_date( 'Y-m-d H:i', (int) $auto['at'] ) . ')' : '' ) );
			$this->render_text_block( __( 'Details', 'debug-this' ), (string) ( $auto['detail'] ?? '' ) );
		}

		// A proposal that cannot be read (other security keys, or it was changed) is never shown.
		if ( $unreadable ) {
			echo '<p>' . esc_html__( 'The AI proposal of this incident was saved with other security keys or was changed, so it cannot be shown.', 'debug-this' ) . '</p>';
		}

		// The proposal wins; the autonomous record keeps a copy of the cause and the solution as a fallback.
		$cause       = (string) ( $proposal['cause'] ?? ( $auto['cause'] ?? '' ) );
		$explanation = (string) ( $proposal['explanation'] ?? ( $auto['explanation'] ?? '' ) );

		$this->render_text_block( __( 'Cause', 'debug-this' ), $cause );
		$this->render_text_block( __( 'Solution', 'debug-this' ), $explanation );

		$this->render_recommendations( isset( $proposal['recommendations'] ) && is_array( $proposal['recommendations'] ) ? $proposal['recommendations'] : [] );
		$this->render_changed_files( isset( $proposal['files'] ) && is_array( $proposal['files'] ) ? $proposal['files'] : [], $applied );

		// Not decrypted on the list: a link opens this incident, which decrypts its proposal.
		if ( $stored ) {
			$url = add_query_arg( 'incident', $id, Debug_This_Admin::get_tab_url( self::TAB_SLUG ) ) . '#incident-' . $id;

			echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Show the AI proposal', 'debug-this' ) . '</a></p>';
		}
	}

	/**
	 * Prints a bold label followed by a paragraph of text, or nothing when the text is empty.
	 *
	 * @param string $label Label.
	 * @param string $text  Plain text (line breaks are kept).
	 *
	 * @return void
	 */
	protected function render_text_block( string $label, string $text ): void {
		if ( '' === trim( $text ) ) {
			return;
		}

		// The text is escaped first; only the <br> tags that nl2br() adds are allowed through.
		echo '<p><strong>' . esc_html( $label ) . '</strong><br />' . wp_kses( nl2br( esc_html( $text ) ), [ 'br' => [] ] ) . '</p>';
	}

	/**
	 * Prints the AI recommendations (title and detail) as a list.
	 *
	 * @param array<int,mixed> $recommendations Items with "title" and "detail".
	 *
	 * @return void
	 */
	protected function render_recommendations( array $recommendations ): void {
		$items = [];

		foreach ( $recommendations as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$title  = (string) ( $item['title'] ?? '' );
			$detail = (string) ( $item['detail'] ?? '' );

			if ( '' !== $title || '' !== $detail ) {
				$items[] = '<li><strong>' . esc_html( $title ) . '</strong> ' . esc_html( $detail ) . '</li>';
			}
		}

		if ( empty( $items ) ) {
			return;
		}

		echo '<p><strong>' . esc_html__( 'Recommendations', 'debug-this' ) . '</strong></p><ul>' . implode( '', $items ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part was escaped above.
	}

	/**
	 * Prints the files the AI changed (or proposed to change), each with its diff.
	 *
	 * @param array<int,mixed> $files   Proposal files: "path", "original" and "proposed".
	 * @param array<int,mixed> $applied Files written to disk: "path" and "version_id".
	 *
	 * @return void
	 */
	protected function render_changed_files( array $files, array $applied ): void {
		// Paths that really reached the disk; the others were only proposed.
		// A set: the path is the KEY and `true` is a placeholder, so the loop below tests membership with isset().
		$applied_paths = [];

		foreach ( $applied as $item ) {
			if ( is_array( $item ) && isset( $item['path'] ) ) {
				$applied_paths[ (string) $item['path'] ] = true;
			}
		}

		$files = array_filter( $files, 'is_array' );

		if ( empty( $files ) ) {
			return;
		}

		echo '<p><strong>' . esc_html( [] !== $applied_paths ? __( 'Files changed', 'debug-this' ) : __( 'Files proposed (not applied)', 'debug-this' ) ) . '</strong></p>';

		foreach ( $files as $file ) {
			$path  = (string) ( $file['path'] ?? '' );
			$state = isset( $applied_paths[ $path ] ) ? __( 'applied', 'debug-this' ) : __( 'not applied', 'debug-this' );

			// The site root is cut off, so the screen never prints the server's directory layout.
			$short = ltrim( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $path ) ), '/' );
			?>
			<details>
				<summary><code><?php echo esc_html( $short ); ?></code> <span class="description">(<?php echo esc_html( $state ); ?>)</span></summary>
				<?php $this->render_diff( (string) ( $file['original'] ?? '' ), (string) ( $file['proposed'] ?? '' ) ); ?>
			</details>
			<?php
		}
	}

	/**
	 * Prints the line diff between the original and the proposed content of a file.
	 *
	 * Very large files are skipped: building a diff of them would slow the page down for little value.
	 *
	 * @param string $original Content before the fix.
	 * @param string $proposed Content after the fix.
	 *
	 * @return void
	 */
	protected function render_diff( string $original, string $proposed ): void {
		// About 100 KB of text on both sides together.
		if ( ( strlen( $original ) + strlen( $proposed ) ) > 100000 ) {
			echo '<p class="description">' . esc_html__( 'The file is too large to show the changes here.', 'debug-this' ) . '</p>';

			return;
		}

		// Core builds (and escapes) the diff table; it returns an empty string when nothing differs.
		$diff = wp_text_diff( $original, $proposed );

		if ( '' === $diff ) {
			echo '<p class="description">' . esc_html__( 'No changes in this file.', 'debug-this' ) . '</p>';

			return;
		}

		echo $diff; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_text_diff() escapes the file content itself.
	}
}
