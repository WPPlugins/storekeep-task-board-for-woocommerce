<?php
/**
 * Tasks: storage, queries and the shape sent to the board.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Tasks {

	public static function statuses() {
		return array(
			'todo'        => __( 'To do', 'storekeep' ),
			'in_progress' => __( 'In progress', 'storekeep' ),
			'done'        => __( 'Done', 'storekeep' ),
		);
	}

	public static function priorities() {
		return array(
			'low'    => __( 'Low', 'storekeep' ),
			'normal' => __( 'Normal', 'storekeep' ),
			'high'   => __( 'High', 'storekeep' ),
			'urgent' => __( 'Urgent', 'storekeep' ),
		);
	}

	public static function sources() {
		return array_merge( array( 'manual' => __( 'Manual', 'storekeep' ) ), Storekeep_Settings::triggers() );
	}

	/** People a task can be assigned to: anyone who can manage the store. */
	public static function assignable_users() {
		$users = get_users(
			array(
				'capability' => apply_filters( 'storekeep_capability', 'manage_woocommerce' ),
				'orderby'    => 'display_name',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
			)
		);
		return apply_filters( 'storekeep_assignable_users', $users );
	}

	/** A user id a task may be assigned to: 0 (nobody) or someone who can manage the store. */
	public static function valid_assignee( $user_id ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return 0;
		}
		return user_can( $user_id, apply_filters( 'storekeep_capability', 'manage_woocommerce' ) ) ? $user_id : 0;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Storekeep_Install::table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; results change on every save.
	}

	/** Clean task fields; only keys present in $data are returned. */
	private static function clean( $data ) {
		$out = array();
		if ( isset( $data['title'] ) ) {
			$out['title'] = wp_html_excerpt(
				sanitize_text_field( $data['title'] ),
				255,
				''
			);
		}
		if ( isset( $data['description'] ) ) {
			$out['description'] = sanitize_textarea_field( $data['description'] );
		}
		if ( isset( $data['status'] ) && isset( self::statuses()[ $data['status'] ] ) ) {
			$out['status'] = $data['status'];
		}
		if ( isset( $data['priority'] ) && isset( self::priorities()[ $data['priority'] ] ) ) {
			$out['priority'] = $data['priority'];
		}
		if ( isset( $data['assignee'] ) ) {
			$out['assignee'] = self::valid_assignee( $data['assignee'] );
		}
		if ( array_key_exists( 'due_date', $data ) ) {
			$d = (string) $data['due_date'];

			$date = DateTime::createFromFormat( '!Y-m-d', $d );

			$out['due_date'] = (
				$date && $date->format( 'Y-m-d' ) === $d
			) ? $d : null;
		}
		foreach ( array( 'object_id', 'created_by' ) as $int ) {
			if ( isset( $data[ $int ] ) ) {
				$out[ $int ] = absint( $data[ $int ] );
			}
		}
		if ( isset( $data['source'] ) && isset( self::sources()[ $data['source'] ] ) ) {
			$out['source'] = $data['source'];
		}
		if ( isset( $data['object_type'] ) && in_array( $data['object_type'], array( '', 'order', 'product', 'review' ), true ) ) {
			$out['object_type'] = $data['object_type'];
		}
		return $out;
	}

	public static function create( $data ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$row  = array_merge(
			array(
				'title'       => '',
				'description' => '',
				'status'      => 'todo',
				'priority'    => 'normal',
				'assignee'    => 0,
				'due_date'    => null,
				'source'      => 'manual',
				'object_type' => '',
				'object_id'   => 0,
				'created_by'  => get_current_user_id(),
			),
			self::clean( $data )
		);
		if ( '' === $row['title'] ) {
			return false;
		}
		$row['created_at']   = $now;
		$row['updated_at']   = $now;
		$row['completed_at'] = 'done' === $row['status'] ? $now : null;

		if ( ! $wpdb->insert( Storekeep_Install::table(), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			return false;
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'storekeep_task_created', $id, $row );
		if ( $row['assignee'] ) {
			do_action( 'storekeep_task_assigned', $id, $row['assignee'], 0 );
		}
		return $id;
	}

	public static function update( $id, $data ) {
		global $wpdb;
		$old = self::get( $id );
		if ( ! $old ) {
			return false;
		}
		$row = self::clean( $data );
		unset( $row['source'], $row['object_type'], $row['object_id'], $row['created_by'] );
		if ( isset( $row['title'] ) && '' === $row['title'] ) {
			unset( $row['title'] );
		}
		if ( ! $row ) {
			return true;
		}
		$row['updated_at'] = current_time( 'mysql', true );
		if ( isset( $row['status'] ) && $row['status'] !== $old->status ) {
			$row['completed_at'] = 'done' === $row['status'] ? $row['updated_at'] : null;
		}
		$ok = false !== $wpdb->update( Storekeep_Install::table(), $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; results change on every save.
		if ( $ok && isset( $row['assignee'] ) && $row['assignee'] && (int) $row['assignee'] !== (int) $old->assignee ) {
			do_action( 'storekeep_task_assigned', $id, $row['assignee'], (int) $old->assignee );
		}
		return $ok;
	}

	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( Storekeep_Install::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; results change on every save.
	}

	/** An open task already made by this trigger for this order, product or review. */
	public static function find_open( $source, $object_type, $object_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; results change on every save.
			$wpdb->prepare(
				"SELECT id FROM %i WHERE source = %s AND object_type = %s AND object_id = %d AND status <> 'done' LIMIT 1",
				Storekeep_Install::table(),
				$source,
				$object_type,
				$object_id
			)
		);
	}

	/** Mark open tasks of these sources for one object as done. */
	public static function close_for( $object_type, $object_id, $sources ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$done = 0;
		foreach ( (array) $sources as $source ) {
			$done += (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; results change on every save.
				$wpdb->prepare(
					"UPDATE %i SET status = 'done', completed_at = %s, updated_at = %s WHERE object_type = %s AND object_id = %d AND status <> 'done' AND source = %s",
					Storekeep_Install::table(),
					$now,
					$now,
					$object_type,
					$object_id,
					$source
				)
			);
		}
		return $done;
	}

	/**
	 * Tasks for the board. $args: assignee ('', 'me', 'none' or a user id),
	 * source, priority, search, object_type + object_id, done_days.
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$where = array( '1=1' );
		$vals  = array( Storekeep_Install::table() );

		$assignee = isset( $args['assignee'] ) ? (string) $args['assignee'] : '';
		if ( 'me' === $assignee ) {
			$where[] = 'assignee = %d';
			$vals[]  = get_current_user_id();
		} elseif ( 'none' === $assignee ) {
			$where[] = 'assignee = 0';
		} elseif ( ctype_digit( $assignee ) && $assignee > 0 ) {
			$where[] = 'assignee = %d';
			$vals[]  = (int) $assignee;
		}
		if ( ! empty( $args['source'] ) && isset( self::sources()[ $args['source'] ] ) ) {
			$where[] = 'source = %s';
			$vals[]  = $args['source'];
		}
		if ( ! empty( $args['priority'] ) && isset( self::priorities()[ $args['priority'] ] ) ) {
			$where[] = 'priority = %s';
			$vals[]  = $args['priority'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(title LIKE %s OR description LIKE %s)';
			$vals[]  = $like;
			$vals[]  = $like;
		}
		if ( ! empty( $args['object_type'] ) ) {
			$where[] = 'object_type = %s AND object_id = %d';
			$vals[]  = $args['object_type'];
			$vals[]  = (int) $args['object_id'];
		} else {
			// Done tasks only from the last few days, so the board stays short.
			$days    = isset( $args['done_days'] ) ? absint( $args['done_days'] ) : 14;
			$where[] = "(status <> 'done' OR completed_at >= %s)";
			$vals[]  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		}

		// Every part of $where is a fixed string from this method; values go through prepare().
		$sql = 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where )
			. " ORDER BY FIELD(priority,'urgent','high','normal','low'), due_date IS NULL, due_date, id DESC LIMIT 500";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- built from fixed strings above.
		return array_map( array( __CLASS__, 'to_array' ), $rows ? $rows : array() );
	}

	/** Counts for the menu bubble and the dashboard widget. */
	public static function counts_for_user( $user_id ) {
		global $wpdb;
		$today = current_time( 'Y-m-d' );
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; results change on every save.
			$wpdb->prepare(
				"SELECT SUM(assignee = %d) AS mine, SUM(assignee = %d AND due_date < %s) AS overdue, SUM(assignee = 0) AS unassigned FROM %i WHERE status <> 'done'",
				$user_id,
				$user_id,
				$today,
				Storekeep_Install::table()
			)
		);
		return array(
			'mine'       => (int) ( $row ? $row->mine : 0 ),
			'overdue'    => (int) ( $row ? $row->overdue : 0 ),
			'unassigned' => (int) ( $row ? $row->unassigned : 0 ),
		);
	}

	/** Where a task's order, product or review can be opened. */
	public static function link( $task ) {
		$id = (int) $task->object_id;
		if ( ! $id ) {
			return array( '', '' );
		}
		switch ( $task->object_type ) {
			case 'order':
				$order = wc_get_order( $id );
				if ( ! $order ) {
					return array( '', '' );
				}
				/* translators: %s: order number */
				return array( $order->get_edit_order_url(), sprintf( __( 'Order #%s', 'storekeep' ), $order->get_order_number() ) );
			case 'product':
				$product = wc_get_product( $id );
				return $product ? array( get_edit_post_link( $id, 'raw' ), $product->get_name() ) : array( '', '' );
			case 'review':
				$comment = get_comment( $id );
				return $comment ? array( admin_url( 'edit.php?post_type=product&page=product-reviews&s=' . rawurlencode( $comment->comment_author_email ) ), __( 'Review', 'storekeep' ) ) : array( '', '' );
		}
		return array( '', '' );
	}

	/**
	 * A person's own profile picture, or '' so the card shows their initials.
	 * Gravatar's transparent "blank" image is used when they have none, so the
	 * initials underneath show through. Plugins that serve a stock picture for
	 * everyone (BuddyPress, for example) are skipped unless the person uploaded one.
	 */
	private static function avatar( $user_id ) {
		static $cache = array();
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}
		$data = get_avatar_data( $user_id, array( 'size' => 56, 'default' => 'blank' ) );
		$url  = ! empty( $data['url'] ) ? $data['url'] : '';
		if ( $url && empty( $data['found_avatar'] ) && false === strpos( $url, 'gravatar.com' ) ) {
			$url = '';
		}
		if ( function_exists( 'bp_get_user_has_avatar' ) && ! bp_get_user_has_avatar( $user_id ) && false === strpos( $url, 'gravatar.com' ) ) {
			$url = '';
		}
		if ( $url && false !== strpos( $url, 'gravatar.com' ) ) {
			// Some plugins swap in a "mystery person" default; ask for a transparent one.
			$url = add_query_arg( 'd', 'blank', str_replace( '&#038;', '&', $url ) );
		}
		$cache[ $user_id ] = apply_filters( 'storekeep_avatar_url', $url, $user_id );
		return $cache[ $user_id ];
	}

	public static function to_array( $task ) {
		$user  = $task->assignee ? get_userdata( $task->assignee ) : null;
		$today = current_time( 'Y-m-d' );
		list( $url, $label ) = self::link( $task );
		return array(
			'id'            => (int) $task->id,
			'title'         => $task->title,
			'description'   => (string) $task->description,
			'status'        => $task->status,
			'priority'      => $task->priority,
			'priority_name' => self::priorities()[ $task->priority ] ?? $task->priority,
			'assignee'      => (int) $task->assignee,
			'assignee_name' => $user ? $user->display_name : '',
			'avatar'        => $user ? self::avatar( $user->ID ) : '',
			'due_date'      => $task->due_date ? $task->due_date : '',
			'due_label'     => $task->due_date ? date_i18n( get_option( 'date_format' ), strtotime( $task->due_date ) ) : '',
			'overdue'       => $task->due_date && 'done' !== $task->status && $task->due_date < $today,
			'source'        => $task->source,
			'source_name'   => self::sources()[ $task->source ] ?? $task->source,
			'link_url'      => $url ? $url : '',
			'link_label'    => $label,
		);
	}
}
