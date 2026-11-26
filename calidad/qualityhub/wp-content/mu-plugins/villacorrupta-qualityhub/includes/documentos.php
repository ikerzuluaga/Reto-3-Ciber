<?php
/**
 * Documentos (lógica). Listado filtrado por ámbito, subida validada, descarga protegida,
 * revisiones (se conservan las anteriores), eliminación y trazabilidad.
 *
 * Todas las acciones pasan por admin-post.php con nonce y por qhd_puede(). Las pantallas están en web.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Documento por id (o null). */
function qhd_documento( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . qhd_tabla( 'documentos' ) . ' WHERE id = %d', (int) $id ), ARRAY_A );
}

/** Revisiones de un documento, de la más reciente a la más antigua. */
function qhd_revisiones( $doc_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . qhd_tabla( 'revisiones' ) . ' WHERE documento_id = %d ORDER BY numero DESC', (int) $doc_id ), ARRAY_A );
}

/** Documentos que el usuario actual puede ver, con filtros opcionales. */
function qhd_documentos_visibles( $filtros = array() ) {
	global $wpdb;
	if ( ! qhd_puede( 'listar' ) ) {
		return array();
	}
	$where = array( '1=1' );
	$args  = array();
	if ( ! empty( $filtros['ambito'] ) && isset( QHD_AMBITOS[ $filtros['ambito'] ] ) ) {
		$where[] = 'd.ambito = %s';
		$args[]  = $filtros['ambito'];
	}
	if ( ! empty( $filtros['tipo'] ) && isset( QHD_TIPOS[ $filtros['tipo'] ] ) ) {
		$where[] = 'd.tipo = %s';
		$args[]  = $filtros['tipo'];
	}
	if ( ! empty( $filtros['buscar'] ) ) {
		$where[] = '(d.titulo LIKE %s OR d.responsable LIKE %s)';
		$like    = '%' . $wpdb->esc_like( $filtros['buscar'] ) . '%';
		$args[]  = $like;
		$args[]  = $like;
	}
	$sql = 'SELECT d.*, r.numero, r.extension, r.tamano FROM ' . qhd_tabla( 'documentos' ) . ' d LEFT JOIN ' . qhd_tabla( 'revisiones' ) . ' r ON r.id = d.revision_actual WHERE ' . implode( ' AND ', $where ) . ' ORDER BY d.modificado DESC';
	return $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
}

/** Nombre visible de un usuario de WordPress. */
function qhd_nombre_usuario( $user_id ) {
	$u = get_userdata( (int) $user_id );
	return $u ? $u->display_name : '(usuario eliminado)';
}

/** Tamaño legible. */
function qhd_tamano( $bytes ) {
	return size_format( (int) $bytes, 1 );
}

/**
 * Guarda en el almacén el fichero ya validado. Devuelve array( id, numero ) o false.
 * $es_subida = false solo para la carga inicial desde consola (copia en vez de mover la subida).
 */
function qhd_guardar_revision( $doc_id, $f, $v, $es_subida = true ) {
	global $wpdb;
	if ( qhd_almacen_problemas() ) {
		return false;
	}
	$fichero = bin2hex( random_bytes( 16 ) ) . '.' . $v['ext']; // Nombre aleatorio: el original nunca toca el disco.
	$destino = qhd_almacen_ruta( $fichero );
	$movido  = $destino && ( $es_subida ? move_uploaded_file( $f['tmp_name'], $destino ) : copy( $f['tmp_name'], $destino ) );
	if ( ! $movido ) {
		return false;
	}
	chmod( $destino, 0640 );
	$numero = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(numero) FROM ' . qhd_tabla( 'revisiones' ) . ' WHERE documento_id = %d', $doc_id ) );
	$ok     = $wpdb->insert( qhd_tabla( 'revisiones' ), array(
		'documento_id'    => $doc_id,
		'numero'          => $numero,
		'fichero'         => $fichero,
		'nombre_original' => mb_substr( $v['nombre'], 0, 200 ),
		'extension'       => $v['ext'],
		'mime'            => $v['mime'],
		'tamano'          => $v['tamano'],
		'sha256'          => hash_file( 'sha256', $destino ),
		'autor'           => get_current_user_id(),
		'creado'          => current_time( 'mysql', true ),
	) );
	if ( ! $ok ) {
		wp_delete_file( $destino );
		return false;
	}
	$rev_id = (int) $wpdb->insert_id;
	$wpdb->update( qhd_tabla( 'documentos' ), array( 'revision_actual' => $rev_id, 'modificado' => current_time( 'mysql', true ) ), array( 'id' => $doc_id ) );
	return array( 'id' => $rev_id, 'numero' => $numero );
}

/* ---------- Acciones (admin-post.php) ---------- */

/** Subir un documento nuevo. */
add_action( 'admin_post_qhd_subir', function () {
	check_admin_referer( 'qhd_subir' );
	if ( ! qhd_puede( 'subir' ) ) {
		qhd_denegar( 'subir' );
	}
	$titulo      = isset( $_POST['titulo'] ) ? sanitize_text_field( wp_unslash( $_POST['titulo'] ) ) : '';
	$tipo        = isset( $_POST['tipo'] ) ? sanitize_key( wp_unslash( $_POST['tipo'] ) ) : '';
	$responsable = isset( $_POST['responsable'] ) ? sanitize_text_field( wp_unslash( $_POST['responsable'] ) ) : '';
	$ambito      = isset( $_POST['ambito'] ) ? sanitize_key( wp_unslash( $_POST['ambito'] ) ) : '';

	if ( '' === $titulo || mb_strlen( $titulo ) > 200 || '' === $responsable || mb_strlen( $responsable ) > 120
		|| ! isset( QHD_TIPOS[ $tipo ] ) || ! isset( QHD_AMBITOS[ $ambito ] ) ) {
		qhd_volver( 'subir', 'datos' );
	}
	if ( ! qhd_puede( 'subir', array( 'ambito' => $ambito ) ) ) {
		qhd_denegar( 'subir_fuera_de_ambito' );
	}
	$f = isset( $_FILES['fichero'] ) ? $_FILES['fichero'] : null; // phpcs:ignore -- se valida en qhd_validar_fichero().
	$v = qhd_validar_fichero( $f );
	if ( ! $v['ok'] ) {
		qhd_registrar( 'subida_rechazada', null, $v['error'] . ': ' . ( is_array( $f ) && isset( $f['name'] ) ? sanitize_file_name( $f['name'] ) : '' ) );
		qhd_volver( 'subir', $v['error'] );
	}

	global $wpdb;
	$ahora = current_time( 'mysql', true );
	$wpdb->insert( qhd_tabla( 'documentos' ), array(
		'titulo'      => $titulo,
		'tipo'        => $tipo,
		'responsable' => $responsable,
		'ambito'      => $ambito,
		'propietario' => get_current_user_id(),
		'creado'      => $ahora,
		'modificado'  => $ahora,
	) );
	$doc_id = (int) $wpdb->insert_id;
	$rev    = $doc_id ? qhd_guardar_revision( $doc_id, $f, $v ) : false;
	if ( ! $rev ) {
		if ( $doc_id ) {
			$wpdb->delete( qhd_tabla( 'documentos' ), array( 'id' => $doc_id ) );
		}
		qhd_volver( 'subir', 'almacen' );
	}
	qhd_registrar( 'subida', $doc_id, $titulo . ' (rev. 1, ' . $v['ext'] . ')' );
	qhd_volver( 'documento', 'subido', array( 'id' => $doc_id ) );
} );

/** Subir una nueva revisión de un documento existente. */
add_action( 'admin_post_qhd_revisar', function () {
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'qhd_revisar_' . $id );
	$doc = qhd_documento( $id );
	if ( ! $doc ) {
		qhd_volver( 'documentos', 'no_encontrado' );
	}
	if ( ! qhd_puede( 'revisar', $doc ) ) {
		qhd_denegar( 'revisar', $id );
	}
	$f = isset( $_FILES['fichero'] ) ? $_FILES['fichero'] : null; // phpcs:ignore -- se valida en qhd_validar_fichero().
	$v = qhd_validar_fichero( $f );
	if ( ! $v['ok'] ) {
		qhd_registrar( 'subida_rechazada', $id, $v['error'] );
		qhd_volver( 'documento', $v['error'], array( 'id' => $id ) );
	}
	$rev = qhd_guardar_revision( $id, $f, $v );
	if ( ! $rev ) {
		qhd_volver( 'documento', 'almacen', array( 'id' => $id ) );
	}
	qhd_registrar( 'revision', $id, $doc['titulo'] . ' (rev. ' . $rev['numero'] . ', ' . $v['ext'] . ')' );
	qhd_volver( 'documento', 'revisado', array( 'id' => $id ) );
} );

/** Eliminar un documento con todas sus revisiones (solo Responsable de Calidad). */
add_action( 'admin_post_qhd_eliminar', function () {
	global $wpdb;
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'qhd_eliminar_' . $id );
	$doc = qhd_documento( $id );
	if ( ! $doc ) {
		qhd_volver( 'documentos', 'no_encontrado' );
	}
	if ( ! qhd_puede( 'eliminar', $doc ) ) {
		qhd_denegar( 'eliminar', $id );
	}
	if ( empty( $_POST['confirmar'] ) ) {
		qhd_volver( 'documento', 'confirmar', array( 'id' => $id ) );
	}
	foreach ( qhd_revisiones( $id ) as $r ) {
		$ruta = qhd_almacen_ruta( $r['fichero'] );
		if ( $ruta && file_exists( $ruta ) ) {
			wp_delete_file( $ruta );
		}
	}
	$wpdb->delete( qhd_tabla( 'revisiones' ), array( 'documento_id' => $id ) );
	$wpdb->delete( qhd_tabla( 'documentos' ), array( 'id' => $id ) );
	// El registro se conserva: la trazabilidad no se borra con el documento.
	qhd_registrar( 'eliminacion', $id, $doc['titulo'] . ' (' . QHD_AMBITOS[ $doc['ambito'] ] . ')' );
	qhd_volver( 'documentos', 'eliminado' );
} );

/** Descarga protegida: comprueba permisos y envía el fichero desde el almacén privado. */
add_action( 'admin_post_qhd_descargar', function () {
	$rev_id = isset( $_GET['rev'] ) ? absint( $_GET['rev'] ) : 0;
	check_admin_referer( 'qhd_descargar_' . $rev_id );
	global $wpdb;
	$r   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . qhd_tabla( 'revisiones' ) . ' WHERE id = %d', $rev_id ), ARRAY_A );
	$doc = $r ? qhd_documento( $r['documento_id'] ) : null;
	if ( ! $doc ) {
		qhd_denegar( 'descargar_inexistente' );
	}
	if ( ! qhd_puede( 'descargar', $doc ) ) {
		qhd_denegar( 'descargar', $doc['id'] );
	}
	$ruta = qhd_almacen_ruta( $r['fichero'] );
	if ( ! $ruta || ! is_readable( $ruta ) ) {
		qhd_volver( 'documento', 'almacen', array( 'id' => $doc['id'] ) );
	}
	qhd_registrar( 'descarga', $doc['id'], $doc['titulo'] . ' (rev. ' . $r['numero'] . ')' );

	// Nombre de descarga construido por el servidor: título + revisión + extensión permitida.
	$nombre = sanitize_file_name( remove_accents( $doc['titulo'] ) ) . '_rev' . (int) $r['numero'] . '.' . $r['extension'];
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	nocache_headers();
	header( 'Content-Type: ' . QHD_FORMATOS[ $r['extension'] ][0] );
	header( 'Content-Disposition: attachment; filename="' . $nombre . '"' );
	header( 'Content-Length: ' . filesize( $ruta ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: no-store, private' );
	readfile( $ruta );
	exit;
} );
