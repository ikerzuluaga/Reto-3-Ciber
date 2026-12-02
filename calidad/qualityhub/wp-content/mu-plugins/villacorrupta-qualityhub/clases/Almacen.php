<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Almacén privado de ficheros, fuera de la carpeta pública de WordPress.
 * Los ficheros se guardan con un nombre aleatorio: el nombre original nunca toca el disco.
 */
class Almacen {

	/** Comprueba el almacén. Devuelve la lista de problemas (vacía si está bien). */
	public static function problemas(): array {
		$dir = QHD_ALMACEN;
		if ( ! is_dir( $dir ) ) {
			return array( 'El almacén ' . $dir . ' no existe.' );
		}
		$problemas = array();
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

	/** Ruta de un fichero del almacén. Solo admite nombres generados por el plugin. */
	public static function ruta( string $fichero ): ?string {
		$formatos = implode( '|', array_keys( QHD_FORMATOS ) );
		if ( ! preg_match( '/^[a-f0-9]{32}\.(' . $formatos . ')\z/', $fichero ) ) {
			return null;
		}
		return rtrim( QHD_ALMACEN, '/' ) . '/' . $fichero;
	}

	/** Guarda un fichero ya validado. Devuelve el nombre con el que se ha guardado, o null. */
	public static function guardar( Fichero $f ): ?string {
		if ( self::problemas() ) {
			return null;
		}
		$nombre  = bin2hex( random_bytes( 16 ) ) . '.' . $f->extension;
		$destino = self::ruta( $nombre );
		// Una subida web se mueve; la carga inicial por consola se copia.
		$ok = $f->es_subida ? move_uploaded_file( $f->ruta, $destino ) : copy( $f->ruta, $destino );
		if ( ! $ok ) {
			return null;
		}
		chmod( $destino, 0640 );
		return $nombre;
	}

	public static function borrar( string $fichero ): void {
		$ruta = self::ruta( $fichero );
		if ( $ruta && file_exists( $ruta ) ) {
			wp_delete_file( $ruta );
		}
	}

	/** Defensa adicional: aunque el almacén esté fuera de la web, deja una regla que deniega todo. */
	public static function proteger(): void {
		$regla = rtrim( QHD_ALMACEN, '/' ) . '/.htaccess';
		if ( is_dir( QHD_ALMACEN ) && is_writable( QHD_ALMACEN ) && ! file_exists( $regla ) ) {
			file_put_contents( $regla, "Require all denied\n" );
		}
	}
}
