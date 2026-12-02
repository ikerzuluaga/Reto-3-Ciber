<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/** Texto OpenDocument (.odt). Todas las reglas están en ValidadorOpenDocument. */
class ValidadorOdt extends ValidadorOpenDocument {
	const TIPO = 'application/vnd.oasis.opendocument.text';
}
