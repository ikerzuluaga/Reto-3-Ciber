<?php
/**
 * Arranque de las pruebas de QualityHub, sin WordPress ni base de datos.
 *
 * Carga config.php y las clases del plugin con el mismo autoload que en producción.
 * Las pocas funciones de WordPress que usan las clases probadas se sustituyen por
 * versiones mínimas ("dobles de prueba") que hacen lo mismo en lo que importa aquí.
 */
define( 'ABSPATH', sys_get_temp_dir() . '/qh-pruebas-wp/' );
define( 'QHD_DIR', dirname( __DIR__ ) . '/qualityhub/wp-content/mu-plugins/villacorrupta-qualityhub/' );
define( 'QHD_ALMACEN', sys_get_temp_dir() . '/qh-pruebas-almacen' );

/* ---------- Dobles de las funciones de WordPress ---------- */

function wp_basename( $ruta ) {
	return basename( str_replace( '\\', '/', (string) $ruta ) );
}

/** Versión reducida: quita caracteres peligrosos y espacios, como hace WordPress. */
function sanitize_file_name( $nombre ) {
	$nombre = preg_replace( '/[?\[\]\/\\\\=<>:;,\'"&$#*()|~`!{}%+\x00-\x1f]/', '', (string) $nombre );
	return preg_replace( '/[\s-]+/', '-', trim( $nombre, '.-_ ' ) );
}

function get_userdata( $id ) {
	return false; // Las pruebas no usan cuentas reales de WordPress.
}

/* ---------- Plugin ---------- */

require QHD_DIR . 'config.php';

spl_autoload_register( function ( $clase ) {
	$prefijo = 'Villacorrupta\\QualityHub\\';
	if ( 0 === strpos( $clase, $prefijo ) ) {
		$nombre = substr( $clase, strlen( $prefijo ) );
		if ( preg_match( '/^[A-Za-z]+$/', $nombre ) && is_file( QHD_DIR . 'clases/' . $nombre . '.php' ) ) {
			require_once QHD_DIR . 'clases/' . $nombre . '.php';
		}
	}
} );
