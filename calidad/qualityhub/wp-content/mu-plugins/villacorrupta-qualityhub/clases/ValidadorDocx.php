<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/** DOCX: estructura de Word válida, sin macros ni objetos incrustados, y sin «bomba zip». */
class ValidadorDocx implements Validador {

	const MAX_ENTRADAS      = 1000;
	const MAX_DESCOMPRIMIDO = 50 * 1024 * 1024;

	/** Macros (vbaProject.bin), objetos OLE incrustados y ejecutables. */
	const PROHIBIDO = '#(vbaproject|\.bin$|\.exe$|\.dll$|\.js$|\.vbs$|\.ps1$|\.bat$|\.cmd$|\.sh$|activex|embeddings/)#';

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
		$total         = 0;
		$hay_tipos     = false;
		$hay_documento = false;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$entrada = $zip->statIndex( $i );
			$nombre  = strtolower( $entrada['name'] );
			$total  += (int) $entrada['size'];
			$hay_tipos     = $hay_tipos || '[content_types].xml' === $nombre;
			$hay_documento = $hay_documento || 'word/document.xml' === $nombre;
			if ( preg_match( self::PROHIBIDO, $nombre ) ) {
				$zip->close();
				return 'activo';
			}
		}
		$tipos = $hay_tipos ? (string) $zip->getFromName( '[Content_Types].xml' ) : '';
		$zip->close();

		if ( $total > self::MAX_DESCOMPRIMIDO ) {
			return 'contenido'; // Descomprimido sería enorme: posible bomba zip.
		}
		if ( ! $hay_tipos || ! $hay_documento || false === strpos( $tipos, 'wordprocessingml.document.main+xml' ) ) {
			return 'contenido'; // No es un documento de Word, o lleva macros (docm usa otro tipo).
		}
		return '';
	}
}
