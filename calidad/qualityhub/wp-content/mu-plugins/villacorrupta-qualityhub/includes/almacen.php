<?php
/**
 * Almacén privado de ficheros (fuera de la carpeta pública de WordPress).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Comprueba el almacén. Devuelve la lista de problemas (vacía si está bien). */
function qhd_almacen_problemas() {
	$problemas = array();
	$dir       = QHD_ALMACEN;
	if ( ! is_dir( $dir ) ) {
		return array( 'El almacén ' . $dir . ' no existe.' );
	}
	if ( ! is_writable( $dir ) ) {
		$problemas[] = 'El servidor web no puede escribir en ' . $dir . '.';
	}
	$real_almacen = realpath( $dir );
	$real_wp      = realpath( ABSPATH );
	if ( $real_almacen && $real_wp && 0 === strpos( $real_almacen . '/', rtrim( $real_wp, '/' ) . '/' ) ) {
		$problemas[] = 'El almacén está dentro de la carpeta pública de WordPress.';
	}
	return $problemas;
}

/** Ruta segura de un fichero del almacén. Solo admite nombres generados por el plugin. */
function qhd_almacen_ruta( $fichero ) {
	if ( ! preg_match( '/^[a-f0-9]{32}\.(pdf|docx)$/', (string) $fichero ) ) {
		return false;
	}
	return rtrim( QHD_ALMACEN, '/' ) . '/' . $fichero;
}

/** Defensa adicional: aunque el almacén esté fuera de la web, deja una regla que deniega todo. */
add_action( 'init', function () {
	$regla = rtrim( QHD_ALMACEN, '/' ) . '/.htaccess';
	if ( is_dir( QHD_ALMACEN ) && is_writable( QHD_ALMACEN ) && ! file_exists( $regla ) ) {
		file_put_contents( $regla, "Require all denied\n" );
	}
} );
