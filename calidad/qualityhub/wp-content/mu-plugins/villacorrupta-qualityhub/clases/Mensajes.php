<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Mensajes tras una acción. En la URL solo viaja el código (?qhd_msg=subido) y el texto sale
 * de esta lista: nunca se muestra texto que venga de la petición.
 */
class Mensajes {

	const LISTA = array(
		'subido'        => array( 'ok', 'Documento subido correctamente.' ),
		'revisado'      => array( 'ok', 'Nueva revisión guardada.' ),
		'eliminado'     => array( 'ok', 'Documento eliminado.' ),
		'permisos'      => array( 'ok', 'Permisos del usuario actualizados.' ),
		'sin_fichero'   => array( 'error', 'No se ha recibido ningún fichero.' ),
		'tamano'        => array( 'error', 'El fichero supera el tamaño máximo de 10 MB o está vacío.' ),
		'formato'       => array( 'error', 'Formato no permitido. Solo se aceptan ' . QHD_FORMATOS_TEXTO . '.' ),
		'contenido'     => array( 'error', 'El fichero está dañado o su contenido no corresponde a su formato.' ),
		'activo'        => array( 'error', 'El fichero contiene contenido activo (macros, scripts u objetos incrustados) y se ha rechazado.' ),
		'datos'         => array( 'error', 'Revisa los datos del formulario: hay campos vacíos o no válidos.' ),
		'almacen'       => array( 'error', 'No se ha podido guardar el fichero en el almacén. Avisa al Administrador técnico.' ),
		'confirmar'     => array( 'error', 'Marca la casilla de confirmación para eliminar el documento.' ),
		'no_encontrado' => array( 'error', 'El documento no existe.' ),
	);

	/** Muestra el mensaje cuyo código viene en la URL, si está en la lista. */
	public static function mostrar(): void {
		$codigo = Pagina::get( 'qhd_msg' );
		if ( ! isset( self::LISTA[ $codigo ] ) ) {
			return;
		}
		list( $tipo, $texto ) = self::LISTA[ $codigo ];
		printf( '<p class="msg msg-%s" role="%s">%s</p>', esc_attr( $tipo ), 'ok' === $tipo ? 'status' : 'alert', esc_html( $texto ) );
	}
}
