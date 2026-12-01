<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Fichero recibido (subida web o carga por consola) y su validación:
 * tamaño, extensión, tipo MIME real y contenido según el formato.
 *
 * Uso:
 *   $f = Fichero::desde_subida( $_FILES['fichero'] );
 *   if ( ! $f->valido() ) { ... $f->error ... }
 */
class Fichero {

	public string $ruta;            // Dónde está ahora (temporal de PHP o carpeta de ejemplos).
	public string $nombre;          // Nombre original saneado (solo se guarda como dato).
	public bool $es_subida;         // true: subida web (se mueve); false: consola (se copia).
	public string $extension = '';
	public string $mime      = '';
	public int $tamano       = 0;
	public string $error     = '';  // Código de Mensajes::LISTA, o '' si es válido.

	private function __construct( string $ruta, string $nombre_original, bool $es_subida ) {
		$this->ruta      = $ruta;
		$this->nombre    = sanitize_file_name( wp_basename( $nombre_original ) );
		$this->es_subida = $es_subida;
	}

	/** Fichero de $_FILES. Comprueba que la subida ha llegado bien y después el contenido. */
	public static function desde_subida( $f ): Fichero {
		if ( ! is_array( $f ) || ! isset( $f['error'], $f['tmp_name'], $f['name'], $f['size'] ) ) {
			$fichero        = new self( '', '', true );
			$fichero->error = 'sin_fichero';
			return $fichero;
		}
		$fichero = new self( (string) $f['tmp_name'], (string) $f['name'], true );
		if ( UPLOAD_ERR_INI_SIZE === $f['error'] || UPLOAD_ERR_FORM_SIZE === $f['error'] ) {
			$fichero->error = 'tamano';
		} elseif ( UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
			$fichero->error = 'sin_fichero';
		} else {
			$fichero->error = $fichero->comprobar();
		}
		return $fichero;
	}

	/** Fichero que ya está en disco (carga inicial desde consola). */
	public static function desde_disco( string $ruta, string $nombre_original ): Fichero {
		$fichero        = new self( $ruta, $nombre_original, false );
		$fichero->error = is_file( $ruta ) ? $fichero->comprobar() : 'sin_fichero';
		return $fichero;
	}

	public function valido(): bool {
		return '' === $this->error;
	}

	/** Comprobaciones en orden. Devuelve '' si todo está bien o el primer código de error. */
	private function comprobar(): string {
		// 1. Tamaño.
		$this->tamano = (int) filesize( $this->ruta );
		if ( $this->tamano <= 0 || $this->tamano > QHD_TAMANO_MAX ) {
			return 'tamano';
		}

		// 2. Extensión del nombre original (solo la última; al guardarlo se renombra).
		$this->extension = strtolower( pathinfo( $this->nombre, PATHINFO_EXTENSION ) );
		if ( ! isset( QHD_FORMATOS[ $this->extension ] ) ) {
			return 'formato';
		}

		// 3. Tipo MIME real según el contenido (no el que dice el navegador).
		//    Algunas versiones de libmagic ven un DOCX solo como ZIP: entonces decide ValidadorDocx.
		$mime_real = (string) ( new \finfo( FILEINFO_MIME_TYPE ) )->file( $this->ruta );
		$aceptados = QHD_FORMATOS[ $this->extension ];
		if ( 'docx' === $this->extension ) {
			$aceptados[] = 'application/zip';
		}
		if ( ! in_array( $mime_real, $aceptados, true ) ) {
			return 'formato';
		}
		$this->mime = QHD_FORMATOS[ $this->extension ][0];

		// 4. Contenido, con el validador de su formato.
		return $this->validador()->comprobar( $this->ruta );
	}

	/** Validador adecuado para la extensión (polimorfismo: los dos cumplen la interfaz Validador). */
	private function validador(): Validador {
		return 'pdf' === $this->extension ? new ValidadorPdf() : new ValidadorDocx();
	}
}
