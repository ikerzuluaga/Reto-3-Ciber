<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Excel (.xlsx): estructura de Excel válida, sin macros ni objetos incrustados y sin
 * vínculos o conexiones a datos externos (que hacen que Excel descargue o ejecute cosas al abrirlo).
 */
class ValidadorXlsx extends ValidadorComprimido {

	protected function prohibido(): string {
		return '#(vbaproject|activex|embeddings/|externallinks/|connections\.xml$|querytables/)#';
	}

	protected function revisar_estructura( \ZipArchive $zip, array $entradas ): string {
		$tipos = in_array( '[content_types].xml', $entradas, true ) ? (string) $zip->getFromName( '[Content_Types].xml' ) : '';
		// Un .xlsm (con macros) declara "sheet.macroEnabled", así que tampoco pasa.
		if ( ! in_array( 'xl/workbook.xml', $entradas, true ) || false === strpos( $tipos, 'spreadsheetml.sheet.main+xml' ) ) {
			return 'contenido';
		}
		return '';
	}
}
