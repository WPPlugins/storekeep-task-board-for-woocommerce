<?php
/**
 * Database table and version upgrades.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Install {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'storekeep_db_version';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'storekeep_tasks';
	}

	public static function activate() {
		self::create_table();
	}

	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_table();
		}
	}

	private static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			description longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'todo',
			priority varchar(20) NOT NULL DEFAULT 'normal',
			assignee bigint(20) unsigned NOT NULL DEFAULT 0,
			due_date date NULL,
			source varchar(30) NOT NULL DEFAULT 'manual',
			object_type varchar(20) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			completed_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY assignee (assignee),
			KEY object (object_type,object_id)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}
}
