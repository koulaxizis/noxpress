<?php
/**
 * Saves or restores the e2e test database, so every plugin starts from the same
 * clean shop (mysqldump is not needed). Run with wp eval-file:
 *
 *   wp eval-file db-snapshot.php save|restore
 *
 * The snapshot lives in a second database, DB_NAME . '_snap', that the same user
 * may create. Both are throwaway test databases.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

global $wpdb;
$action = isset( $args[0] ) ? $args[0] : '';
$live   = DB_NAME;
$snap   = DB_NAME . '_snap';

$copy = function ( $from, $to ) use ( $wpdb ) {
	$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
	foreach ( (array) $wpdb->get_col( "SHOW TABLES FROM `$to`" ) as $t ) {
		$wpdb->query( "DROP TABLE `$to`.`$t`" );
	}
	foreach ( (array) $wpdb->get_col( "SHOW TABLES FROM `$from`" ) as $t ) {
		$wpdb->query( "CREATE TABLE `$to`.`$t` LIKE `$from`.`$t`" );
		$wpdb->query( "INSERT INTO `$to`.`$t` SELECT * FROM `$from`.`$t`" );
	}
	$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
};

if ( 'save' === $action ) {
	$wpdb->query( "CREATE DATABASE IF NOT EXISTS `$snap`" );
	$copy( $live, $snap );
	echo "Snapshot saved\n";
} elseif ( 'restore' === $action ) {
	$copy( $snap, $live );
	wp_cache_flush();
	echo "Snapshot restored\n";
} else {
	echo "Usage: save|restore\n";
	exit( 1 );
}
