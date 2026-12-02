<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/** Word (.docx): estructura de Word válida y sin macros, objetos incrustados ni controles ActiveX. */
class ValidadorDocx extends ValidadorComprimido {

	protected function prohibido(): string {
		return '#(vbaproject|activex|embeddings/)#';
	}

	protected function revisar_estructura( \ZipArchive $zip, array $entradas ): string {
		$tipos = in_array( '[content_types].xml', $entradas, true ) ? (string) $zip->getFromName( '[Content_Types].xml' ) : '';
		// Un .docm (con macros) declara otro tipo de contenido, así que tampoco pasa.
		if ( ! in_array( 'word/document.xml', $entradas, true ) || false === strpos( $tipos, 'wordprocessingml.document.main+xml' ) ) {
			return 'contenido';
		}
		return '';
	}
}
