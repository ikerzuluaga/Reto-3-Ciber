<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/** PDF: cabecera y final correctos, y sin contenido activo (JavaScript, lanzar programas, adjuntos). */
class ValidadorPdf implements Validador {

	public function comprobar( string $ruta ): string {
		$datos = file_get_contents( $ruta );
		if ( false === $datos || 0 !== strpos( $datos, '%PDF-' ) || false === strpos( substr( $datos, -2048 ), '%%EOF' ) ) {
			return 'contenido';
		}
		if ( preg_match( '#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|OpenAction|AA)\b#', $datos ) ) {
			return 'activo';
		}
		return '';
	}
}
