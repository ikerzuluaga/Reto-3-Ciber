<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/** Hoja de cálculo OpenDocument (.ods). Todas las reglas están en ValidadorOpenDocument. */
class ValidadorOds extends ValidadorOpenDocument {
	const TIPO = 'application/vnd.oasis.opendocument.spreadsheet';
}
