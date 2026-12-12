<?php
/**
 * Admin screens: the task board, automation settings, the order box and the dashboard widget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Admin {

	const PAGE = 'storekeep';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_storekeep_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'order_meta_box' ), 30 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STOREKEEP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		$counts = Storekeep_Tasks::counts_for_user( get_current_user_id() );
		$bubble = $counts['mine'] ? ' <span class="awaiting-mod count-' . absint( $counts['mine'] ) . '"><span>' . number_format_i18n( $counts['mine'] ) . '</span></span>' : '';
		add_submenu_page(
			'woocommerce',
			'Storekeep',
			'Storekeep' . $bubble,
			apply_filters( 'storekeep_capability', 'manage_woocommerce' ),
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Task board', 'storekeep' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'storekeep' ) . '</a>'
		);
		return $links;
	}

	private static function is_order_screen() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}
		$ids = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		return in_array( $screen->id, $ids, true );
	}

	public static function assets( $hook ) {
		$on_board = 'woocommerce_page_' . self::PAGE === $hook;
		if ( ! $on_board && ! self::is_order_screen() ) {
			return;
		}
		wp_enqueue_style( 'storekeep-admin', STOREKEEP_URL . 'assets/admin.css', array(), STOREKEEP_VERSION );
		wp_enqueue_script( 'storekeep-admin', STOREKEEP_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), STOREKEEP_VERSION, true );

		$users = array();
		foreach ( Storekeep_Tasks::assignable_users() as $u ) {
			$users[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name );
		}
		wp_localize_script(
			'storekeep-admin',
			'Storekeep',
			array(
				'ajax'       => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'storekeep' ),
				'me'         => get_current_user_id(),
				'today'      => current_time( 'Y-m-d' ),
				'statuses'   => Storekeep_Tasks::statuses(),
				'priorities' => Storekeep_Tasks::priorities(),
				'users'      => $users,
				'openTask'   => isset( $_GET['task'] ) ? absint( $_GET['task'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only opens a task on the board.
				'i18n'       => array(
					'newTask'     => __( 'New task', 'storekeep' ),
					'editTask'    => __( 'Edit task', 'storekeep' ),
					'unassigned'  => __( 'Unassigned', 'storekeep' ),
					'noTasks'     => __( 'No tasks here.', 'storekeep' ),
					'noOrderTask' => __( 'No tasks for this order yet.', 'storekeep' ),
					'overdue'     => __( 'Overdue', 'storekeep' ),
					'confirmDel'  => __( 'Delete this task? This cannot be undone.', 'storekeep' ),
					'error'       => __( 'Something went wrong. Please try again.', 'storekeep' ),
					'markDone'    => __( 'Mark as done', 'storekeep' ),
					'reopen'      => __( 'Reopen', 'storekeep' ),
				),
			)
		);
	}

	/* ---------- Page ---------- */

	public static function render_page() {
		if ( ! storekeep_user_can() ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'storekeep' ) );
		}
		$tab = isset( $_GET['tab'] ) && 'settings' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'settings' : 'board'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which tab to show.
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		?>
		<div class="wrap storekeep-wrap">
			<div class="storekeep-hero">
				<div class="storekeep-hero-text">
					<span class="storekeep-logo" aria-hidden="true"><span class="dashicons dashicons-yes-alt"></span></span>
					<div>
						<h1>Storekeep</h1>
						<p><?php esc_html_e( 'Everything your shop team needs to do, in one place.', 'storekeep' ); ?></p>
					</div>
				</div>
				<?php if ( 'board' === $tab ) : ?>
					<button type="button" class="storekeep-btn storekeep-btn-primary" id="storekeep-add"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add task', 'storekeep' ); ?></button>
				<?php endif; ?>
			</div>
			<hr class="wp-header-end">
			<nav class="storekeep-tabs" aria-label="<?php esc_attr_e( 'Storekeep sections', 'storekeep' ); ?>">
				<a href="<?php echo esc_url( $url ); ?>" class="<?php echo 'board' === $tab ? 'is-active' : ''; ?>" <?php echo 'board' === $tab ? 'aria-current="page"' : ''; ?>><span class="dashicons dashicons-columns" aria-hidden="true"></span><?php esc_html_e( 'Board', 'storekeep' ); ?></a>
				<a href="<?php echo esc_url( $url . '&tab=settings' ); ?>" class="<?php echo 'settings' === $tab ? 'is-active' : ''; ?>" <?php echo 'settings' === $tab ? 'aria-current="page"' : ''; ?>><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Automations', 'storekeep' ); ?></a>
			</nav>
			<?php
			if ( 'settings' === $tab ) {
				self::render_settings();
			} else {
				self::render_board();
			}
			?>
		</div>
		<?php
	}

	private static function render_board() {
		$stats = array(
			'open'    => array( __( 'Open tasks', 'storekeep' ), 'dashicons-list-view' ),
			'overdue' => array( __( 'Overdue', 'storekeep' ), 'dashicons-warning' ),
			'today'   => array( __( 'Due today', 'storekeep' ), 'dashicons-clock' ),
			'done'    => array( __( 'Done (14 days)', 'storekeep' ), 'dashicons-yes' ),
		);
		?>
		<div class="storekeep-stats">
			<?php foreach ( $stats as $key => $s ) : ?>
				<div class="storekeep-stat storekeep-stat-<?php echo esc_attr( $key ); ?>">
					<span class="storekeep-stat-icon dashicons <?php echo esc_attr( $s[1] ); ?>" aria-hidden="true"></span>
					<div><strong data-stat="<?php echo esc_attr( $key ); ?>">0</strong><span><?php echo esc_html( $s[0] ); ?></span></div>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="storekeep-toolbar">
			<span class="dashicons dashicons-filter" aria-hidden="true"></span>
			<label class="screen-reader-text" for="storekeep-f-assignee"><?php esc_html_e( 'Assigned to', 'storekeep' ); ?></label>
			<select id="storekeep-f-assignee">
				<option value=""><?php esc_html_e( 'Everyone', 'storekeep' ); ?></option>
				<option value="me"><?php esc_html_e( 'My tasks', 'storekeep' ); ?></option>
				<option value="none"><?php esc_html_e( 'Unassigned', 'storekeep' ); ?></option>
				<?php foreach ( Storekeep_Tasks::assignable_users() as $u ) : ?>
					<option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="storekeep-f-source"><?php esc_html_e( 'Created by', 'storekeep' ); ?></label>
			<select id="storekeep-f-source">
				<option value=""><?php esc_html_e( 'All types', 'storekeep' ); ?></option>
				<?php foreach ( Storekeep_Tasks::sources() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="storekeep-f-priority"><?php esc_html_e( 'Priority', 'storekeep' ); ?></label>
			<select id="storekeep-f-priority">
				<option value=""><?php esc_html_e( 'All priorities', 'storekeep' ); ?></option>
				<?php foreach ( Storekeep_Tasks::priorities() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="storekeep-f-search"><?php esc_html_e( 'Search tasks', 'storekeep' ); ?></label>
			<input type="search" id="storekeep-f-search" placeholder="<?php esc_attr_e( 'Search tasks…', 'storekeep' ); ?>">
		</div>

		<div class="storekeep-board" id="storekeep-board">
			<?php foreach ( Storekeep_Tasks::statuses() as $key => $label ) : ?>
				<section class="storekeep-col storekeep-col-<?php echo esc_attr( $key ); ?>" data-status="<?php echo esc_attr( $key ); ?>">
					<header><h2><span class="storekeep-dot" aria-hidden="true"></span><?php echo esc_html( $label ); ?></h2><span class="storekeep-count">0</span></header>
					<div class="storekeep-list" data-status="<?php echo esc_attr( $key ); ?>"></div>
				</section>
			<?php endforeach; ?>
		</div>
		<p class="storekeep-hint"><?php esc_html_e( 'Drag a card to change its status. Done shows tasks finished in the last 14 days.', 'storekeep' ); ?></p>
		<?php
		self::render_modal();
	}

	/** The add/edit form, shared by the board and the order screen. */
	public static function render_modal() {
		?>
		<div class="storekeep-modal" id="storekeep-modal" hidden>
			<div class="storekeep-modal-box" role="dialog" aria-modal="true" aria-labelledby="storekeep-modal-title">
				<form id="storekeep-form">
					<div class="storekeep-modal-head">
						<h2 id="storekeep-modal-title"></h2>
						<button type="button" class="storekeep-close" id="storekeep-x" aria-label="<?php esc_attr_e( 'Close', 'storekeep' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
					</div>
					<input type="hidden" name="id" value="">
					<input type="hidden" name="object_type" value="">
					<input type="hidden" name="object_id" value="">
					<p><label for="storekeep-title"><?php esc_html_e( 'Title', 'storekeep' ); ?></label>
					<input type="text" id="storekeep-title" name="title" class="widefat" required maxlength="255"></p>
					<p><label for="storekeep-desc"><?php esc_html_e( 'Details', 'storekeep' ); ?></label>
					<textarea id="storekeep-desc" name="description" class="widefat" rows="5"></textarea></p>
					<div class="storekeep-grid">
						<p><label for="storekeep-status"><?php esc_html_e( 'Status', 'storekeep' ); ?></label>
						<select id="storekeep-status" name="status">
							<?php foreach ( Storekeep_Tasks::statuses() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></p>
						<p><label for="storekeep-priority"><?php esc_html_e( 'Priority', 'storekeep' ); ?></label>
						<select id="storekeep-priority" name="priority">
							<?php foreach ( Storekeep_Tasks::priorities() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></p>
						<p><label for="storekeep-assignee"><?php esc_html_e( 'Assigned to', 'storekeep' ); ?></label>
						<select id="storekeep-assignee" name="assignee">
							<option value="0"><?php esc_html_e( 'Unassigned', 'storekeep' ); ?></option>
							<?php foreach ( Storekeep_Tasks::assignable_users() as $u ) : ?>
								<option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name ); ?></option>
							<?php endforeach; ?>
						</select></p>
						<p><label for="storekeep-due"><?php esc_html_e( 'Due date', 'storekeep' ); ?></label>
						<input type="date" id="storekeep-due" name="due_date"></p>
					</div>
					<p class="storekeep-linked" hidden></p>
					<p class="storekeep-error" role="alert" hidden></p>
					<div class="storekeep-modal-actions">
						<button type="button" class="button-link button-link-delete" id="storekeep-delete" hidden><?php esc_html_e( 'Delete', 'storekeep' ); ?></button>
						<span class="storekeep-spacer"></span>
						<button type="button" class="storekeep-btn" id="storekeep-cancel"><?php esc_html_e( 'Cancel', 'storekeep' ); ?></button>
						<button type="submit" class="storekeep-btn storekeep-btn-primary"><?php esc_html_e( 'Save task', 'storekeep' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/* ---------- Settings ---------- */

	private static function user_select( $name, $selected, $id = '' ) {
		echo '<select name="' . esc_attr( $name ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><option value="0">' . esc_html__( 'Unassigned', 'storekeep' ) . '</option>';
		foreach ( Storekeep_Tasks::assignable_users() as $u ) {
			echo '<option value="' . esc_attr( $u->ID ) . '"' . selected( (int) $selected, (int) $u->ID, false ) . '>' . esc_html( $u->display_name ) . '</option>';
		}
		echo '</select>';
	}

	private static function render_settings() {
		$s     = Storekeep_Settings::get();
		$saved = isset( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a notice.
		$help  = array(
			'order'        => __( 'When an order reaches one of the statuses below.', 'storekeep' ),
			'low_stock'    => __( 'When a product drops to its low-stock level.', 'storekeep' ),
			'out_of_stock' => __( 'When a product sells out. Closes its low-stock task.', 'storekeep' ),
			'refund'       => __( 'When an order is refunded, fully or partly.', 'storekeep' ),
			'review'       => __( 'When a customer reviews a product.', 'storekeep' ),
		);
		$icons = array(
			'order'        => 'dashicons-cart',
			'low_stock'    => 'dashicons-archive',
			'out_of_stock' => 'dashicons-warning',
			'refund'       => 'dashicons-undo',
			'review'       => 'dashicons-star-filled',
		);
		?>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'storekeep' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="storekeep-settings">
			<input type="hidden" name="action" value="storekeep_save_settings">
			<?php wp_nonce_field( 'storekeep_settings' ); ?>
			<p class="storekeep-lead"><?php esc_html_e( 'Choose which store events create a task automatically, who gets it, and when it is due.', 'storekeep' ); ?></p>

			<div class="storekeep-autos">
			<?php foreach ( Storekeep_Settings::triggers() as $key => $label ) : $row = $s[ $key ]; $fid = 'storekeep-' . $key; ?>
				<section class="storekeep-auto storekeep-auto-<?php echo esc_attr( $key ); ?>">
					<header>
						<span class="storekeep-auto-icon dashicons <?php echo esc_attr( $icons[ $key ] ); ?>" aria-hidden="true"></span>
						<div class="storekeep-auto-title">
							<h2><?php echo esc_html( $label ); ?></h2>
							<p><?php echo esc_html( $help[ $key ] ); ?></p>
						</div>
						<label class="storekeep-switch">
							<input type="checkbox" name="storekeep[<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( ! empty( $row['enabled'] ) ); ?>>
							<span class="storekeep-switch-ui" aria-hidden="true"></span>
							<?php /* translators: %s: event name */ ?>
							<span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Create tasks for: %s', 'storekeep' ), $label ) ); ?></span>
						</label>
					</header>
					<div class="storekeep-auto-fields">
						<p><label for="<?php echo esc_attr( $fid ); ?>-assignee"><?php esc_html_e( 'Assign to', 'storekeep' ); ?></label>
						<?php self::user_select( 'storekeep[' . $key . '][assignee]', $row['assignee'], $fid . '-assignee' ); ?></p>
						<p><label for="<?php echo esc_attr( $fid ); ?>-priority"><?php esc_html_e( 'Priority', 'storekeep' ); ?></label>
						<select id="<?php echo esc_attr( $fid ); ?>-priority" name="storekeep[<?php echo esc_attr( $key ); ?>][priority]">
							<?php foreach ( Storekeep_Tasks::priorities() as $p => $p_label ) : ?>
								<option value="<?php echo esc_attr( $p ); ?>" <?php selected( $row['priority'], $p ); ?>><?php echo esc_html( $p_label ); ?></option>
							<?php endforeach; ?>
						</select></p>
						<p><label for="<?php echo esc_attr( $fid ); ?>-due"><?php esc_html_e( 'Due in (days)', 'storekeep' ); ?></label>
						<input type="number" min="0" max="365" id="<?php echo esc_attr( $fid ); ?>-due" name="storekeep[<?php echo esc_attr( $key ); ?>][due_days]" value="<?php echo esc_attr( $row['due_days'] ); ?>"></p>
					</div>
					<?php if ( 'order' === $key ) : ?>
						<fieldset class="storekeep-statuses"><legend><?php esc_html_e( 'Order statuses that create a task', 'storekeep' ); ?></legend>
						<?php foreach ( wc_get_order_statuses() as $status => $status_label ) : $status = preg_replace( '/^wc-/', '', $status ); ?>
							<label class="storekeep-chip"><input type="checkbox" name="storekeep[order][statuses][]" value="<?php echo esc_attr( $status ); ?>" <?php checked( in_array( $status, (array) $row['statuses'], true ) ); ?>> <span><?php echo esc_html( $status_label ); ?></span></label>
						<?php endforeach; ?>
						</fieldset>
					<?php elseif ( 'review' === $key ) : ?>
						<p class="storekeep-auto-extra"><label for="storekeep-review-rating"><?php esc_html_e( 'Only for reviews rated', 'storekeep' ); ?></label>
						<select id="storekeep-review-rating" name="storekeep[review][max_rating]">
							<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
								<option value="<?php echo esc_attr( $i ); ?>" <?php selected( (int) $row['max_rating'], $i ); ?>><?php echo esc_html( 5 === $i ? __( 'any stars', 'storekeep' ) : sprintf( /* translators: %d: star rating */ __( '%d stars or fewer', 'storekeep' ), $i ) ); ?></option>
							<?php endfor; ?>
						</select></p>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
			</div>

			<div class="storekeep-panels">
				<section class="storekeep-panel">
					<h2><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Finishing tasks', 'storekeep' ); ?></h2>
					<label class="storekeep-check"><input type="checkbox" name="storekeep[auto_close_order]" value="1" <?php checked( ! empty( $s['auto_close_order'] ) ); ?>> <?php esc_html_e( 'Mark an order task as done when the order is completed', 'storekeep' ); ?></label>
					<label class="storekeep-check"><input type="checkbox" name="storekeep[auto_close_stock]" value="1" <?php checked( ! empty( $s['auto_close_stock'] ) ); ?>> <?php esc_html_e( 'Mark a stock task as done when the product is restocked', 'storekeep' ); ?></label>
				</section>
				<section class="storekeep-panel">
					<h2><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e( 'Notifications', 'storekeep' ); ?></h2>
					<label class="storekeep-check"><input type="checkbox" name="storekeep[email_assignee]" value="1" <?php checked( ! empty( $s['email_assignee'] ) ); ?>> <?php esc_html_e( 'Email people when a task is assigned to them', 'storekeep' ); ?></label>
				</section>
			</div>
			<p class="storekeep-save"><button type="submit" class="storekeep-btn storekeep-btn-primary"><?php esc_html_e( 'Save settings', 'storekeep' ); ?></button></p>
		</form>
		<?php
	}

	public static function save_settings() {
		if ( ! storekeep_user_can() ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'storekeep' ) );
		}
		check_admin_referer( 'storekeep_settings' );
		// Every value is then checked against the allowed values in Storekeep_Settings::sanitize().
		$input = isset( $_POST['storekeep'] ) && is_array( $_POST['storekeep'] ) ? map_deep( wp_unslash( $_POST['storekeep'] ), 'sanitize_text_field' ) : array();
		Storekeep_Settings::save( $input );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&tab=settings&saved=1' ) );
		exit;
	}

	/* ---------- Order screen ---------- */

	public static function order_meta_box() {
		if ( ! storekeep_user_can() || ! self::is_order_screen() ) {
			return;
		}
		add_meta_box( 'storekeep-order', 'Storekeep', array( __CLASS__, 'render_order_box' ), get_current_screen()->id, 'side', 'default' );
	}

	public static function render_order_box( $post_or_order ) {
		$order_id = $post_or_order instanceof WC_Order ? $post_or_order->get_id() : ( isset( $post_or_order->ID ) ? (int) $post_or_order->ID : 0 );
		echo '<div class="storekeep-order-box" data-object-type="order" data-object-id="' . esc_attr( $order_id ) . '">';
		echo '<ul class="storekeep-order-list"></ul>';
		echo '<button type="button" class="button storekeep-order-add">' . esc_html__( 'Add task', 'storekeep' ) . '</button> ';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Task board', 'storekeep' ) . '</a>';
		echo '</div>';
		add_action( 'admin_footer', array( __CLASS__, 'render_modal' ) );
	}

	/* ---------- Dashboard ---------- */

	public static function dashboard_widget() {
		if ( ! storekeep_user_can() ) {
			return;
		}
		wp_add_dashboard_widget( 'storekeep_dashboard', 'Storekeep', array( __CLASS__, 'render_dashboard_widget' ) );
	}

	public static function render_dashboard_widget() {
		$c    = Storekeep_Tasks::counts_for_user( get_current_user_id() );
		$base = admin_url( 'admin.php?page=' . self::PAGE );
		$mine = Storekeep_Tasks::query( array( 'assignee' => 'me', 'done_days' => 0 ) );
		$mine = array_slice(
			array_values(
				array_filter(
					$mine,
					function ( $t ) {
						return 'done' !== $t['status'];
					}
				)
			),
			0,
			5
		);
		?>
		<ul class="storekeep-dash-counts" style="display:flex;gap:24px;margin:0 0 12px">
			<li><strong style="font-size:22px;display:block"><?php echo esc_html( number_format_i18n( $c['mine'] ) ); ?></strong><?php esc_html_e( 'Assigned to me', 'storekeep' ); ?></li>
			<li><strong style="font-size:22px;display:block;color:<?php echo esc_attr( $c['overdue'] ? '#b32d2e' : 'inherit' ); ?>"><?php echo esc_html( number_format_i18n( $c['overdue'] ) ); ?></strong><?php esc_html_e( 'Overdue', 'storekeep' ); ?></li>
			<li><strong style="font-size:22px;display:block"><?php echo esc_html( number_format_i18n( $c['unassigned'] ) ); ?></strong><?php esc_html_e( 'Unassigned', 'storekeep' ); ?></li>
		</ul>
		<?php if ( $mine ) : ?>
			<ul>
				<?php foreach ( $mine as $t ) : ?>
					<li><a href="<?php echo esc_url( $base . '&task=' . $t['id'] ); ?>"><?php echo esc_html( $t['title'] ); ?></a>
					<?php if ( $t['due_label'] ) : ?><span style="color:<?php echo esc_attr( $t['overdue'] ? '#b32d2e' : '#646970' ); ?>"> · <?php echo esc_html( $t['due_label'] ); ?></span><?php endif; ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'Nothing assigned to you right now.', 'storekeep' ); ?></p>
		<?php endif; ?>
		<p><a class="button" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Open task board', 'storekeep' ); ?></a></p>
		<?php
	}
}
