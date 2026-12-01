<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Comprobación del contenido de un fichero según su formato.
 * Cada formato permitido tiene su clase (ValidadorPdf, ValidadorDocx) y Fichero elige cuál usar.
 */
interface Validador {

	/**
	 * Revisa el fichero.
	 *
	 * @return string Cadena vacía si es correcto, o el código de error ('contenido' o 'activo').
	 */
	public function comprobar( string $ruta ): string;
}
