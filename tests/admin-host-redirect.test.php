<?php
/**
 * Standalone test: php tests/admin-host-redirect.test.php
 */

if ( 'cli' !== PHP_SAPI ) exit;

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../includes/Network/AdminHostRedirect.php';

use BlackBOX\Network\AdminHostRedirect;

$page  = '/wp-admin/network/admin.php?page=wpmudev';
$www   = 'https://www.hallofthegods.com';
$cases = array(
	// label, host, method, uri, expected target.
	array( 'network admin page keeps its query', 'hallofthegods.com', 'GET', $page, $www . $page ),
	array( 'site admin root', 'hallofthegods.com', 'GET', '/wp-admin/', $www . '/wp-admin/' ),
	array( 'host case and port are ignored', 'HallOfTheGods.com:443', 'GET', $page, $www . $page ),
	array( 'www is left alone (no loop)', 'www.hallofthegods.com', 'GET', $page, '' ),
	array( 'form submissions are left alone', 'hallofthegods.com', 'POST', $page, '' ),
	array( 'admin-ajax is left alone', 'hallofthegods.com', 'GET', '/wp-admin/admin-ajax.php?action=x', '' ),
	array( 'admin-post is left alone', 'hallofthegods.com', 'GET', '/wp-admin/admin-post.php?action=x', '' ),
	array( 'other network site', 'maryswww.com', 'GET', $page, '' ),
	array( 'subdomain site', 'cards.hallofthegods.com', 'GET', $page, '' ),
	array( 'lookalike host', 'hallofthegods.com.example.org', 'GET', $page, '' ),
	array( 'localhost', 'localhost', 'GET', $page, '' ),
	array( 'login page is outside wp-admin', 'hallofthegods.com', 'GET', '/wp-login.php', '' ),
	array( 'REST is outside wp-admin', 'hallofthegods.com', 'GET', '/wp-json/', '' ),
	array( 'missing host', '', 'GET', $page, '' ),
);

$failed = 0;
foreach ( $cases as list( $label, $host, $method, $uri, $expected ) ) {
	$actual = AdminHostRedirect::target( $host, $method, $uri );
	if ( $actual !== $expected ) {
		$failed++;
		echo "FAIL {$label}: expected '{$expected}', got '{$actual}'\n";
	}
}

echo ( count( $cases ) - $failed ) . '/' . count( $cases ) . " passed\n";
exit( $failed ? 1 : 0 );
