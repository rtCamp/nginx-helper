<?php
/**
 * Loader for the bundled Predis 3.9.0 library and its psr/http-message dependency.
 *
 * @package nginx-helper
 */

if ( ! interface_exists( 'Psr\Http\Message\StreamInterface' ) ) {
	spl_autoload_register(
		function ( $class ) {
			$prefix = 'Psr\\Http\\Message\\';
			if ( 0 === strpos( $class, $prefix ) ) {
				$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
				$file     = __DIR__ . '/psr-http-message/src/' . $relative . '.php';
				if ( file_exists( $file ) ) {
					require $file;
				}
			}
		}
	);
}

require_once __DIR__ . '/autoload.php';
