<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Base de los documentos OpenDocument (LibreOffice): ODT y ODS.
 *
 * Un OpenDocument empieza por una entrada "mimetype" que dice qué es. Cada hija indica el suyo
 * en la constante TIPO. Se rechazan macros (carpetas Basic/ y Scripts/), objetos incrustados
 * y eventos que lanzan scripts al abrir el documento.
 */
abstract class ValidadorOpenDocument extends ValidadorComprimido {

	/** Contenido esperado de la entrada "mimetype". */
	const TIPO = '';

	protected function prohibido(): string {
		return '#(^basic/|^scripts/|^object ?\d|objectreplacements/)#';
	}

	protected function revisar_estructura( \ZipArchive $zip, array $entradas ): string {
		if ( 'mimetype' !== ( $entradas[0] ?? '' ) || trim( (string) $zip->getFromName( 'mimetype' ) ) !== static::TIPO ) {
			return 'contenido'; // No es OpenDocument, o es de otro tipo (p. ej. una hoja con extensión .odt).
		}
		if ( ! in_array( 'content.xml', $entradas, true ) || ! in_array( 'meta-inf/manifest.xml', $entradas, true ) ) {
			return 'contenido';
		}
		$contenido = (string) $zip->getFromName( 'content.xml' );
		if ( false !== stripos( $contenido, 'script:event-listener' ) || false !== stripos( $contenido, 'vnd.sun.star.script' ) ) {
			return 'activo'; // Un evento que ejecuta una macro o un script.
		}
		return '';
	}
}
