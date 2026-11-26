<?php
/**
 * Validación de ficheros subidos: extensión, tipo MIME real, contenido básico y tamaño.
 * Solo se aceptan PDF y DOCX (ver QHD_FORMATOS en config.php).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Valida un fichero de $_FILES. Devuelve array( 'ok' => true, 'ext', 'mime', 'nombre' )
 * o array( 'ok' => false, 'error' => código ).
 */
function qhd_validar_fichero( $f ) {
	if ( ! is_array( $f ) || ! isset( $f['error'], $f['tmp_name'], $f['name'], $f['size'] ) ) {
		return array( 'ok' => false, 'error' => 'sin_fichero' );
	}
	if ( UPLOAD_ERR_INI_SIZE === $f['error'] || UPLOAD_ERR_FORM_SIZE === $f['error'] ) {
		return array( 'ok' => false, 'error' => 'tamano' );
	}
	if ( UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return array( 'ok' => false, 'error' => 'sin_fichero' );
	}
	return qhd_validar_contenido( $f['tmp_name'], $f['name'] );
}

/**
 * Comprobaciones sobre un fichero ya en disco (las usa la subida y la carga inicial por consola).
 */
function qhd_validar_contenido( $ruta, $nombre_original ) {
	$tamano = (int) filesize( $ruta );
	if ( $tamano <= 0 || $tamano > QHD_TAMANO_MAX ) {
		return array( 'ok' => false, 'error' => 'tamano' );
	}

	// 1. Extensión del nombre original (solo la última; el fichero se renombra al guardarlo).
	$nombre = sanitize_file_name( wp_basename( $nombre_original ) );
	$ext    = strtolower( pathinfo( $nombre, PATHINFO_EXTENSION ) );
	if ( ! isset( QHD_FORMATOS[ $ext ] ) ) {
		return array( 'ok' => false, 'error' => 'formato' );
	}

	// 2. Tipo MIME real según el contenido (no el que dice el navegador).
	//    Algunas versiones de libmagic identifican un DOCX solo como ZIP; en ese caso decide la
	//    comprobación de estructura de qhd_validar_docx().
	$finfo     = new finfo( FILEINFO_MIME_TYPE );
	$mime      = (string) $finfo->file( $ruta );
	$aceptados = QHD_FORMATOS[ $ext ];
	if ( 'docx' === $ext ) {
		$aceptados[] = 'application/zip';
	}
	if ( ! in_array( $mime, $aceptados, true ) ) {
		return array( 'ok' => false, 'error' => 'formato' );
	}

	// 3. Contenido básico según el formato.
	$ok = 'pdf' === $ext ? qhd_validar_pdf( $ruta ) : qhd_validar_docx( $ruta );
	if ( true !== $ok ) {
		return array( 'ok' => false, 'error' => $ok );
	}
	return array( 'ok' => true, 'ext' => $ext, 'mime' => QHD_FORMATOS[ $ext ][0], 'nombre' => $nombre, 'tamano' => $tamano );
}

/** PDF: cabecera y final correctos, y sin contenido activo (JavaScript, lanzar programas, adjuntos). */
function qhd_validar_pdf( $ruta ) {
	$datos = file_get_contents( $ruta );
	if ( false === $datos || 0 !== strpos( $datos, '%PDF-' ) || false === strpos( substr( $datos, -2048 ), '%%EOF' ) ) {
		return 'contenido';
	}
	if ( preg_match( '#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|OpenAction|AA)\b#', $datos ) ) {
		return 'activo';
	}
	return true;
}

/** DOCX: estructura de Word válida, sin macros ni objetos incrustados, y sin «bomba zip». */
function qhd_validar_docx( $ruta ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return 'contenido';
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $ruta ) ) {
		return 'contenido';
	}
	$total = 0;
	$hay_tipos = $hay_documento = false;
	if ( $zip->numFiles < 1 || $zip->numFiles > 1000 ) {
		$zip->close();
		return 'contenido';
	}
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$e = $zip->statIndex( $i );
		$n = strtolower( $e['name'] );
		$total += (int) $e['size'];
		if ( '[content_types].xml' === $n ) {
			$hay_tipos = true;
		}
		if ( 'word/document.xml' === $n ) {
			$hay_documento = true;
		}
		// Macros (vbaProject.bin), objetos OLE incrustados y ejecutables.
		if ( preg_match( '#(vbaproject|\.bin$|\.exe$|\.dll$|\.js$|\.vbs$|\.ps1$|\.bat$|\.cmd$|\.sh$|activex|embeddings/)#', $n ) ) {
			$zip->close();
			return 'activo';
		}
	}
	$tipos = $hay_tipos ? (string) $zip->getFromName( '[Content_Types].xml' ) : '';
	$zip->close();
	if ( $total > 50 * 1024 * 1024 ) {
		return 'contenido'; // Descomprimido sería enorme: posible bomba zip.
	}
	if ( ! $hay_tipos || ! $hay_documento || false === strpos( $tipos, 'wordprocessingml.document.main+xml' ) ) {
		return 'contenido'; // No es un documento de Word, o lleva macros (docm usa otro tipo).
	}
	return true;
}

/** Mensajes para el usuario (nunca se muestra texto que venga de la petición). */
const QHD_MENSAJES = array(
	'subido'      => array( 'success', 'Documento subido correctamente.' ),
	'revisado'    => array( 'success', 'Nueva revisión guardada.' ),
	'eliminado'   => array( 'success', 'Documento eliminado.' ),
	'permisos'    => array( 'success', 'Permisos del usuario actualizados.' ),
	'sin_fichero' => array( 'error', 'No se ha recibido ningún fichero.' ),
	'tamano'      => array( 'error', 'El fichero supera el tamaño máximo de 10 MB o está vacío.' ),
	'formato'     => array( 'error', 'Formato no permitido. Solo se aceptan PDF y Word (.docx).' ),
	'contenido'   => array( 'error', 'El fichero está dañado o su contenido no corresponde a su formato.' ),
	'activo'      => array( 'error', 'El fichero contiene contenido activo (macros, scripts u objetos incrustados) y se ha rechazado.' ),
	'datos'       => array( 'error', 'Revisa los datos del formulario: hay campos vacíos o no válidos.' ),
	'almacen'     => array( 'error', 'No se ha podido guardar el fichero en el almacén. Avisa al Administrador técnico.' ),
	'confirmar'   => array( 'error', 'Marca la casilla de confirmación para eliminar el documento.' ),
	'no_encontrado' => array( 'error', 'El documento no existe.' ),
);

/** Muestra el mensaje indicado en la URL (?qhd_msg=código) si está en la lista. */
function qhd_mostrar_mensaje() {
	$c = isset( $_GET['qhd_msg'] ) ? sanitize_key( wp_unslash( $_GET['qhd_msg'] ) ) : '';
	if ( isset( QHD_MENSAJES[ $c ] ) ) {
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( QHD_MENSAJES[ $c ][0] ), esc_html( QHD_MENSAJES[ $c ][1] ) );
	}
}

/** Vuelve a una pantalla del plugin con un mensaje. */
function qhd_volver( $pagina, $mensaje, $extra = array() ) {
	wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $pagina, 'qhd_msg' => $mensaje ), $extra ), admin_url( 'admin.php' ) ) );
	exit;
}
