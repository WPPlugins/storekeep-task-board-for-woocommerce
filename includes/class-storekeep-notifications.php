<?php
/**
 * Email the person a task is assigned to.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Notifications {

	public static function init() {
		add_action( 'storekeep_task_assigned', array( __CLASS__, 'task_assigned' ), 10, 2 );
	}

	public static function task_assigned( $task_id, $user_id ) {
		$settings = Storekeep_Settings::get();
		if ( empty( $settings['email_assignee'] ) || (int) $user_id === get_current_user_id() ) {
			return;
		}
		$user = get_userdata( $user_id );
		$task = Storekeep_Tasks::get( $task_id );
		if ( ! $user || ! $task || ! $user->user_email ) {
			return;
		}

		$lines = array(
			/* translators: %s: person's name */
			sprintf( __( 'Hi %s,', 'storekeep' ), $user->display_name ),
			'',
			__( 'A store task was assigned to you:', 'storekeep' ),
			'',
			$task->title,
		);
		if ( $task->due_date ) {
			/* translators: %s: due date */
			$lines[] = sprintf( __( 'Due: %s', 'storekeep' ), date_i18n( get_option( 'date_format' ), strtotime( $task->due_date ) ) );
		}
		/* translators: %s: priority name */
		$lines[] = sprintf( __( 'Priority: %s', 'storekeep' ), Storekeep_Tasks::priorities()[ $task->priority ] ?? $task->priority );
		if ( $task->description ) {
			$lines[] = '';
			$lines[] = $task->description;
		}
		$lines[] = '';
		$lines[] = __( 'Open your task board:', 'storekeep' );
		$lines[] = admin_url( 'admin.php?page=storekeep&task=' . (int) $task_id );

		$subject = sprintf(
			/* translators: 1: site name, 2: task title */
			__( '[%1$s] New task: %2$s', 'storekeep' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$task->title
		);
		wp_mail( $user->user_email, $subject, implode( "\n", $lines ) );
	}
}
