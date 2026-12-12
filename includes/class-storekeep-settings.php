<?php
/**
 * Automation settings: which store events create tasks, for whom, and how urgent.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Settings {

	const OPTION = 'storekeep_settings';

	/** The store events that can create a task. */
	public static function triggers() {
		return array(
			'order'        => __( 'New order', 'storekeep' ),
			'low_stock'    => __( 'Low stock', 'storekeep' ),
			'out_of_stock' => __( 'Out of stock', 'storekeep' ),
			'refund'       => __( 'Refund', 'storekeep' ),
			'review'       => __( 'New review', 'storekeep' ),
		);
	}

	public static function defaults() {
		return array(
			'order'            => array( 'enabled' => 1, 'assignee' => 0, 'priority' => 'normal', 'due_days' => 1, 'statuses' => array( 'processing' ) ),
			'low_stock'        => array( 'enabled' => 1, 'assignee' => 0, 'priority' => 'high', 'due_days' => 3 ),
			'out_of_stock'     => array( 'enabled' => 1, 'assignee' => 0, 'priority' => 'urgent', 'due_days' => 1 ),
			'refund'           => array( 'enabled' => 1, 'assignee' => 0, 'priority' => 'normal', 'due_days' => 2 ),
			'review'           => array( 'enabled' => 1, 'assignee' => 0, 'priority' => 'normal', 'due_days' => 3, 'max_rating' => 5 ),
			'auto_close_order' => 1,
			'auto_close_stock' => 1,
			'email_assignee'   => 1,
		);
	}

	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$defaults = self::defaults();
		$settings = is_array( $saved ) ? array_merge( $defaults, $saved ) : $defaults;
		foreach ( array_keys( self::triggers() ) as $key ) {
			$settings[ $key ] = array_merge( $defaults[ $key ], is_array( $settings[ $key ] ) ? $settings[ $key ] : array() );
		}
		return $settings;
	}

	public static function trigger( $key ) {
		$settings = self::get();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : array( 'enabled' => 0 );
	}

	/** Clean values posted from the settings form. */
	public static function sanitize( $input ) {
		$clean      = self::defaults();
		$priorities = array_keys( Storekeep_Tasks::priorities() );
		$statuses   = array_map(
			function ( $s ) {
				return preg_replace( '/^wc-/', '', $s );
			},
			array_keys( wc_get_order_statuses() )
		);

		foreach ( array_keys( self::triggers() ) as $key ) {
			$row                       = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
			$clean[ $key ]['enabled']  = empty( $row['enabled'] ) ? 0 : 1;
			$clean[ $key ]['assignee'] = isset( $row['assignee'] ) ? Storekeep_Tasks::valid_assignee( $row['assignee'] ) : 0;
			$clean[ $key ]['priority'] = isset( $row['priority'] ) && in_array( $row['priority'], $priorities, true ) ? $row['priority'] : $clean[ $key ]['priority'];
			$clean[ $key ]['due_days'] = isset( $row['due_days'] ) ? min( 365, absint( $row['due_days'] ) ) : $clean[ $key ]['due_days'];
		}

		$picked                       = isset( $input['order']['statuses'] ) ? (array) $input['order']['statuses'] : array();
		$clean['order']['statuses']   = array_values( array_intersect( array_map( 'sanitize_key', $picked ), $statuses ) );
		$clean['review']['max_rating'] = isset( $input['review']['max_rating'] ) ? max( 1, min( 5, absint( $input['review']['max_rating'] ) ) ) : 5;

		foreach ( array( 'auto_close_order', 'auto_close_stock', 'email_assignee' ) as $flag ) {
			$clean[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}
		return $clean;
	}

	public static function save( $input ) {
		update_option( self::OPTION, self::sanitize( $input ), false );
	}
}
