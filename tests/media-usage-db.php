<?php
/**
 * Real database for tests/media-usage.php: WordPress's own wpdb (prepare, esc_like, the server's LIKE and collation)
 * on a MySQL or MariaDB server. Drops and recreates wp_posts, wp_postmeta and wp_options in the given database and
 * fills them with the test's rows. Only the columns the plugin reads, with WordPress's types, keys and collation.
 *
 * SPOKO_TEST_DB=user[:password]@host:port/database php tests/media-usage.php /path/to/wordpress
 */

if ( ! preg_match( '#^([^:@]+)(?::([^@]*))?@([^:/]+):(\d+)/(\w+)$#', (string) getenv( 'SPOKO_TEST_DB' ), $db ) || empty( $argv[1] ) ) {
	fwrite( STDERR, "Use: SPOKO_TEST_DB=user[:password]@host:port/database php tests/media-usage.php /path/to/wordpress\n" );
	exit( 2 );
}
list( , $db_user, $db_pass, $db_host, $db_port, $db_name ) = $db;

// What wpdb calls outside a full WordPress load.
function is_multisite() { return false; }
function __( $text ) { return $text; }
function wp_load_translations_early() {}
function wp_die( $message ) { fwrite( STDERR, "wpdb: $message\n" ); exit( 2 ); }
function dead_db() { wp_die( 'cannot connect' ); }
function _doing_it_wrong( $function, $message ) { fwrite( STDERR, "$function: $message\n" ); }
function wp_debug_backtrace_summary() { return ''; }
function mbstring_binary_safe_encoding( $reset = false ) {}
function reset_mbstring_encoding() {}
function has_filter() { return false; }
function absint( $n ) { return abs( (int) $n ); }
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', true );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$server = new mysqli( $db_host, $db_user, $db_pass, '', (int) $db_port );
$server->query( "CREATE DATABASE IF NOT EXISTS `$db_name` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci" );
$server->close();

require rtrim( $argv[1], '/\\' ) . '/wp-includes/class-wpdb.php';

/**
 * wpdb that counts get_results() calls for the test's query count.
 */
class Spoko_Test_Wpdb extends wpdb {
	// WordPress restores the % that prepare() hid in LIKE arguments through its "query" filter; there are no filters here.
	public function query( $query ) {
		return parent::query( $this->remove_placeholder_escape( $query ) );
	}

	public function get_results( $query = null, $output = OBJECT ) {
		++$GLOBALS['queries'];
		$rows = parent::get_results( $query, $output );
		if ( $this->last_error ) {
			fwrite( STDERR, "SQL error: {$this->last_error}\n$query\n" );
			exit( 1 );
		}
		return $rows;
	}
}

$GLOBALS['wpdb'] = new Spoko_Test_Wpdb( $db_user, $db_pass, $db_name, "$db_host:$db_port" );
$GLOBALS['wpdb']->set_prefix( 'wp_' );
$wpdb = $GLOBALS['wpdb'];
echo 'Database: ', $wpdb->db_server_info(), "\n";

$collate = 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci';
foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options ) as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS $table" );
}
$wpdb->query( "CREATE TABLE $wpdb->posts ( ID bigint(20) unsigned NOT NULL auto_increment, post_content longtext NOT NULL, post_title text NOT NULL, post_status varchar(20) NOT NULL default 'publish', post_parent bigint(20) unsigned NOT NULL default '0', post_type varchar(20) NOT NULL default 'post', PRIMARY KEY (ID), KEY type_status_date (post_type, post_status, ID), KEY post_parent (post_parent) ) $collate" );
$wpdb->query( "CREATE TABLE $wpdb->postmeta ( meta_id bigint(20) unsigned NOT NULL auto_increment, post_id bigint(20) unsigned NOT NULL default '0', meta_key varchar(255) default NULL, meta_value longtext, PRIMARY KEY (meta_id), KEY post_id (post_id), KEY meta_key (meta_key(191)) ) $collate" );
$wpdb->query( "CREATE TABLE $wpdb->options ( option_id bigint(20) unsigned NOT NULL auto_increment, option_name varchar(191) NOT NULL default '', option_value longtext NOT NULL, autoload varchar(20) NOT NULL default 'yes', PRIMARY KEY (option_id), UNIQUE KEY option_name (option_name) ) $collate" );

foreach ( $GLOBALS['posts'] as $post ) {
	$wpdb->insert( $wpdb->posts, array_intersect_key( (array) $post, array_flip( array( 'ID', 'post_content', 'post_title', 'post_status', 'post_parent', 'post_type' ) ) ) );
}
foreach ( $GLOBALS['postmeta'] as $m ) {
	$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $m[0], 'meta_key' => $m[1], 'meta_value' => $m[2] ) );
}
foreach ( $GLOBALS['options'] as $name => $value ) {
	$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => $value ) );
}
// Rows the in-memory stub never sees, to prove the SQL filters them: an option that is neither a widget nor a theme
// mod, and an underscore in LIKE that must stay literal ("widgetX..." is not "widget_...").
$wpdb->insert( $wpdb->options, array( 'option_name' => 'other_option', 'option_value' => '2026/10/in-post.jpg wp-image-101' ) );
$wpdb->insert( $wpdb->options, array( 'option_name' => 'widgetXblock', 'option_value' => '2026/10/in-post.jpg' ) );
$GLOBALS['queries'] = 0;
