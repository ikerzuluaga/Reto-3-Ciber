<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Base de los formatos que en realidad son un fichero comprimido (zip): DOCX, XLSX, ODT y ODS.
 *
 * Hace las comprobaciones comunes a todos (que se abre, número de entradas, tamaño descomprimido
 * y ficheros ejecutables dentro) y deja a cada formato dos cosas:
 *   - prohibido():          qué rutas internas son peligrosas en ese formato (macros, objetos…)
 *   - revisar_estructura(): que el contenido es de verdad un documento de ese tipo
 */
abstract class ValidadorComprimido implements Validador {

	const MAX_ENTRADAS      = 1000;
	const MAX_DESCOMPRIMIDO = 50 * 1024 * 1024;

	/** Ejecutables y scripts: no se aceptan dentro de ningún documento. */
	const PROHIBIDO_COMUN = '#(\.bin$|\.exe$|\.dll$|\.js$|\.vbs$|\.ps1$|\.bat$|\.cmd$|\.sh$|\.jar$|\.class$)#';

	/** Expresión con las rutas internas prohibidas en este formato (en minúsculas). */
	abstract protected function prohibido(): string;

	/**
	 * Comprueba que el contenido corresponde al formato.
	 *
	 * @param \ZipArchive $zip      Fichero abierto.
	 * @param string[]    $entradas Rutas internas en minúsculas.
	 * @return string '' si es correcto, 'contenido' o 'activo'.
	 */
	abstract protected function revisar_estructura( \ZipArchive $zip, array $entradas ): string;

	public function comprobar( string $ruta ): string {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return 'contenido';
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $ruta ) ) {
			return 'contenido';
		}
		if ( $zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRADAS ) {
			$zip->close();
			return 'contenido';
		}

		$total    = 0;
		$entradas = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$entrada    = $zip->statIndex( $i );
			$nombre     = strtolower( $entrada['name'] );
			$total     += (int) $entrada['size'];
			$entradas[] = $nombre;
			if ( preg_match( self::PROHIBIDO_COMUN, $nombre ) || preg_match( $this->prohibido(), $nombre ) ) {
				$zip->close();
				return 'activo';
			}
		}
		if ( $total > self::MAX_DESCOMPRIMIDO ) {
			$zip->close();
			return 'contenido'; // Descomprimido sería enorme: posible bomba zip.
		}

		$resultado = $this->revisar_estructura( $zip, $entradas );
		$zip->close();
		return $resultado;
	}
}
