<?php
/**
 * AJAX actions used by the board and the order screen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Ajax {

	public static function init() {
		foreach ( array( 'get_tasks', 'save_task', 'move_task', 'delete_task' ) as $action ) {
			add_action( 'wp_ajax_storekeep_' . $action, array( __CLASS__, $action ) );
		}
	}

	private static function guard() {
		check_ajax_referer( 'storekeep', 'nonce' );
		if ( ! storekeep_user_can() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage tasks.', 'storekeep' ) ), 403 );
		}
	}

	/** A single-line posted value, sanitized. The nonce is checked in guard(). */
	private static function post( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/** A multi-line posted value, sanitized. The nonce is checked in guard(). */
	private static function post_textarea( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	public static function get_tasks() {
		self::guard();
		$args = array(
			'assignee' => self::post( 'assignee' ),
			'source'   => sanitize_key( self::post( 'source' ) ),
			'priority' => sanitize_key( self::post( 'priority' ) ),
			'search'   => self::post( 'search' ),
		);
		$object_type = sanitize_key( self::post( 'object_type' ) );
		if ( $object_type ) {
			$args['object_type'] = $object_type;
			$args['object_id']   = absint( self::post( 'object_id' ) );
		}
		wp_send_json_success( array( 'tasks' => Storekeep_Tasks::query( $args ) ) );
	}

	public static function save_task() {
		self::guard();
		$id   = absint( self::post( 'id' ) );
		$data = array(
			'title'       => self::post( 'title' ),
			'description' => self::post_textarea( 'description' ),
			'status'      => self::post( 'status', 'todo' ),
			'priority'    => self::post( 'priority', 'normal' ),
			'assignee'    => self::post( 'assignee', 0 ),
			'due_date'    => self::post( 'due_date' ),
		);
		if ( '' === trim( (string) $data['title'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please give the task a title.', 'storekeep' ) ), 400 );
		}

		if ( $id ) {
			if ( ! Storekeep_Tasks::get( $id ) || ! Storekeep_Tasks::update( $id, $data ) ) {
				wp_send_json_error( array( 'message' => __( 'The task could not be saved.', 'storekeep' ) ), 400 );
			}
		} else {
			$object_type = sanitize_key( self::post( 'object_type' ) );
			if ( in_array( $object_type, array( 'order', 'product' ), true ) ) {
				$data['object_type'] = $object_type;
				$data['object_id']   = absint( self::post( 'object_id' ) );
			}
			$id = Storekeep_Tasks::create( $data );
			if ( ! $id ) {
				wp_send_json_error( array( 'message' => __( 'The task could not be saved.', 'storekeep' ) ), 400 );
			}
		}
		wp_send_json_success( array( 'task' => Storekeep_Tasks::to_array( Storekeep_Tasks::get( $id ) ) ) );
	}

	public static function move_task() {
		self::guard();
		$id     = absint( self::post( 'id' ) );
		$status = sanitize_key( self::post( 'status' ) );
		if ( ! Storekeep_Tasks::get( $id ) || ! isset( Storekeep_Tasks::statuses()[ $status ] ) ) {
			wp_send_json_error( array( 'message' => __( 'The task could not be moved.', 'storekeep' ) ), 400 );
		}
		Storekeep_Tasks::update( $id, array( 'status' => $status ) );
		wp_send_json_success( array( 'task' => Storekeep_Tasks::to_array( Storekeep_Tasks::get( $id ) ) ) );
	}

	public static function delete_task() {
		self::guard();
		$id = absint( self::post( 'id' ) );
		if ( ! Storekeep_Tasks::delete( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'The task could not be deleted.', 'storekeep' ) ), 400 );
		}
		wp_send_json_success();
	}
}
