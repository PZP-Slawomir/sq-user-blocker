<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package SQ_User_Blocker
 * @author  Sławomir Zieliński
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

$table = $wpdb->prefix . 'squb_blocks';
$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
delete_option( 'squb_db_version' );
