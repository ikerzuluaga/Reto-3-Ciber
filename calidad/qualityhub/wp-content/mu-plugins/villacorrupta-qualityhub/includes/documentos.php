<?php
/**
 * Fase 2: documentos. Listado filtrado por ámbito, subida validada, descarga protegida,
 * revisiones (se conservan las anteriores), eliminación y trazabilidad.
 *
 * Todas las acciones pasan por admin-post.php con nonce y por qhd_puede().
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
	if ( 'responsable_calidad' !== qhd_perfil() ) {
		$ambitos = qhd_ambitos();
		if ( ! $ambitos ) {
			return array();
		}
		$where[] = 'd.ambito IN (' . implode( ',', array_fill( 0, count( $ambitos ), '%s' ) ) . ')';
		$args    = array_merge( $args, $ambitos );
	}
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
		qhd_volver( 'qualityhub-subir', 'datos' );
	}
	if ( ! qhd_puede( 'subir', array( 'ambito' => $ambito ) ) ) {
		qhd_denegar( 'subir_fuera_de_ambito' );
	}
	$f = isset( $_FILES['fichero'] ) ? $_FILES['fichero'] : null; // phpcs:ignore -- se valida en qhd_validar_fichero().
	$v = qhd_validar_fichero( $f );
	if ( ! $v['ok'] ) {
		qhd_registrar( 'subida_rechazada', null, $v['error'] . ': ' . ( is_array( $f ) && isset( $f['name'] ) ? sanitize_file_name( $f['name'] ) : '' ) );
		qhd_volver( 'qualityhub-subir', $v['error'] );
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
		qhd_volver( 'qualityhub-subir', 'almacen' );
	}
	qhd_registrar( 'subida', $doc_id, $titulo . ' (rev. 1, ' . $v['ext'] . ')' );
	qhd_volver( 'qualityhub-documento', 'subido', array( 'id' => $doc_id ) );
} );

/** Subir una nueva revisión de un documento existente. */
add_action( 'admin_post_qhd_revisar', function () {
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'qhd_revisar_' . $id );
	$doc = qhd_documento( $id );
	if ( ! $doc ) {
		qhd_volver( 'qualityhub-documentos', 'no_encontrado' );
	}
	if ( ! qhd_puede( 'revisar', $doc ) ) {
		qhd_denegar( 'revisar', $id );
	}
	$f = isset( $_FILES['fichero'] ) ? $_FILES['fichero'] : null; // phpcs:ignore -- se valida en qhd_validar_fichero().
	$v = qhd_validar_fichero( $f );
	if ( ! $v['ok'] ) {
		qhd_registrar( 'subida_rechazada', $id, $v['error'] );
		qhd_volver( 'qualityhub-documento', $v['error'], array( 'id' => $id ) );
	}
	$rev = qhd_guardar_revision( $id, $f, $v );
	if ( ! $rev ) {
		qhd_volver( 'qualityhub-documento', 'almacen', array( 'id' => $id ) );
	}
	qhd_registrar( 'revision', $id, $doc['titulo'] . ' (rev. ' . $rev['numero'] . ', ' . $v['ext'] . ')' );
	qhd_volver( 'qualityhub-documento', 'revisado', array( 'id' => $id ) );
} );

/** Eliminar un documento con todas sus revisiones (solo Responsable de Calidad). */
add_action( 'admin_post_qhd_eliminar', function () {
	global $wpdb;
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'qhd_eliminar_' . $id );
	$doc = qhd_documento( $id );
	if ( ! $doc ) {
		qhd_volver( 'qualityhub-documentos', 'no_encontrado' );
	}
	if ( ! qhd_puede( 'eliminar', $doc ) ) {
		qhd_denegar( 'eliminar', $id );
	}
	if ( empty( $_POST['confirmar'] ) ) {
		qhd_volver( 'qualityhub-documento', 'confirmar', array( 'id' => $id ) );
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
	qhd_volver( 'qualityhub-documentos', 'eliminado' );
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
		qhd_volver( 'qualityhub-documento', 'almacen', array( 'id' => $doc['id'] ) );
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

/** URL de descarga firmada (nonce) de una revisión. */
function qhd_url_descarga( $rev_id ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=qhd_descargar&rev=' . (int) $rev_id ), 'qhd_descargar_' . (int) $rev_id );
}

/** URL de la ficha de un documento. */
function qhd_url_documento( $id ) {
	return admin_url( 'admin.php?page=qualityhub-documento&id=' . (int) $id );
}

/**
 * La ficha de documento se comprueba antes de pintar el panel: así un acceso indebido
 * responde con un 403 real (y no con un mensaje dentro de una página 200).
 */
add_action( 'admin_init', function () {
	if ( ! isset( $_GET['page'] ) || 'qualityhub-documento' !== $_GET['page'] ) {
		return;
	}
	$GLOBALS['title'] = 'Documento'; // Las páginas sin entrada de menú no tienen título propio.
	$doc = qhd_documento( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
	if ( $doc && ! qhd_puede( 'ver', $doc ) ) {
		qhd_denegar( 'ver', $doc['id'] );
	}
} );

/* ---------- Pantallas ---------- */

/** Listado de documentos con filtros. */
function qhd_pantalla_documentos() {
	if ( ! qhd_puede( 'listar' ) ) {
		qhd_denegar( 'listar' );
	}
	$filtros = array(
		'ambito' => isset( $_GET['ambito'] ) ? sanitize_key( wp_unslash( $_GET['ambito'] ) ) : '',
		'tipo'   => isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : '',
		'buscar' => isset( $_GET['buscar'] ) ? sanitize_text_field( wp_unslash( $_GET['buscar'] ) ) : '',
	);
	$docs     = qhd_documentos_visibles( $filtros );
	$es_rc    = 'responsable_calidad' === qhd_perfil();
	$ambitos  = $es_rc ? array_keys( QHD_AMBITOS ) : qhd_ambitos();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline">Documentos</h1>
		<?php if ( qhd_puede( 'subir' ) ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=qualityhub-subir' ) ); ?>" class="page-title-action">Subir documento</a>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php qhd_mostrar_mensaje(); ?>

		<?php if ( ! $es_rc && ! $ambitos ) : ?>
			<p>Todavía no tienes ámbitos asignados, así que no ves ningún documento. Pídeselos al Responsable de Calidad.</p>
		<?php else : ?>
			<form method="get" style="margin:12px 0">
				<input type="hidden" name="page" value="qualityhub-documentos">
				<select name="ambito">
					<option value="">Todos mis ámbitos</option>
					<?php foreach ( $ambitos as $a ) : ?>
						<option value="<?php echo esc_attr( $a ); ?>" <?php selected( $filtros['ambito'], $a ); ?>><?php echo esc_html( QHD_AMBITOS[ $a ] ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="tipo">
					<option value="">Todos los tipos</option>
					<?php foreach ( QHD_TIPOS as $k => $t ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $filtros['tipo'], $k ); ?>><?php echo esc_html( $t ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="buscar" value="<?php echo esc_attr( $filtros['buscar'] ); ?>" placeholder="Título o responsable">
				<button class="button">Filtrar</button>
			</form>

			<table class="widefat striped">
				<thead><tr><th>Título</th><th>Tipo</th><th>Ámbito</th><th>Responsable</th><th>Revisión</th><th>Formato</th><th>Modificado</th></tr></thead>
				<tbody>
				<?php if ( ! $docs ) : ?>
					<tr><td colspan="7">No hay documentos con estos filtros.</td></tr>
				<?php endif; ?>
				<?php foreach ( $docs as $d ) : ?>
					<tr>
						<td><strong><a href="<?php echo esc_url( qhd_url_documento( $d['id'] ) ); ?>"><?php echo esc_html( $d['titulo'] ); ?></a></strong></td>
						<td><?php echo esc_html( QHD_TIPOS[ $d['tipo'] ] ?? $d['tipo'] ); ?></td>
						<td><?php echo esc_html( QHD_AMBITOS[ $d['ambito'] ] ?? $d['ambito'] ); ?></td>
						<td><?php echo esc_html( $d['responsable'] ); ?></td>
						<td><?php echo (int) $d['numero']; ?></td>
						<td><?php echo esc_html( strtoupper( (string) $d['extension'] ) ); ?></td>
						<td><?php echo esc_html( qhd_fecha( $d['modificado'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/** Formulario de subida. */
function qhd_pantalla_subir() {
	if ( ! qhd_puede( 'subir' ) ) {
		qhd_denegar( 'subir' );
	}
	$ambitos = 'responsable_calidad' === qhd_perfil() ? array_keys( QHD_AMBITOS ) : qhd_ambitos();
	?>
	<div class="wrap">
		<h1>Subir documento</h1>
		<?php qhd_mostrar_mensaje(); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="qhd_subir">
			<?php wp_nonce_field( 'qhd_subir' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="qhd-titulo">Título</label></th><td><input id="qhd-titulo" name="titulo" class="regular-text" maxlength="200" required></td></tr>
				<tr><th><label for="qhd-tipo">Tipo</label></th><td><select id="qhd-tipo" name="tipo" required>
					<?php foreach ( QHD_TIPOS as $k => $t ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $t ); ?></option><?php endforeach; ?>
				</select></td></tr>
				<tr><th><label for="qhd-ambito">Ámbito</label></th><td><select id="qhd-ambito" name="ambito" required>
					<?php foreach ( $ambitos as $a ) : ?><option value="<?php echo esc_attr( $a ); ?>"><?php echo esc_html( QHD_AMBITOS[ $a ] ); ?></option><?php endforeach; ?>
				</select></td></tr>
				<tr><th><label for="qhd-responsable">Responsable del documento</label></th><td><input id="qhd-responsable" name="responsable" class="regular-text" maxlength="120" value="<?php echo esc_attr( wp_get_current_user()->display_name ); ?>" required></td></tr>
				<tr><th><label for="qhd-fichero">Fichero</label></th><td><input id="qhd-fichero" type="file" name="fichero" accept=".pdf,.docx" required>
					<p class="description">PDF o Word (.docx), máximo 10 MB. Se rechazan ficheros con macros, scripts u objetos incrustados.</p></td></tr>
			</table>
			<?php submit_button( 'Subir documento' ); ?>
		</form>
	</div>
	<?php
}

/** Ficha de un documento: datos, revisiones, historial y acciones. */
function qhd_pantalla_documento() {
	global $wpdb;
	$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$doc = qhd_documento( $id );
	if ( ! $doc ) {
		echo '<div class="wrap"><h1>Documento</h1>';
		qhd_mostrar_mensaje();
		echo '<p>El documento no existe.</p></div>';
		return;
	}
	if ( ! qhd_puede( 'ver', $doc ) ) {
		qhd_denegar( 'ver', $id );
	}
	$revs     = qhd_revisiones( $id );
	$historial = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . qhd_tabla( 'registro' ) . ' WHERE documento_id = %d ORDER BY id DESC LIMIT 50', $id ), ARRAY_A );
	?>
	<div class="wrap">
		<h1><?php echo esc_html( $doc['titulo'] ); ?></h1>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=qualityhub-documentos' ) ); ?>">&larr; Volver a documentos</a></p>
		<?php qhd_mostrar_mensaje(); ?>

		<table class="widefat striped" style="max-width:720px">
			<tbody>
				<tr><th>Tipo</th><td><?php echo esc_html( QHD_TIPOS[ $doc['tipo'] ] ?? $doc['tipo'] ); ?></td></tr>
				<tr><th>Ámbito</th><td><?php echo esc_html( QHD_AMBITOS[ $doc['ambito'] ] ?? $doc['ambito'] ); ?></td></tr>
				<tr><th>Responsable</th><td><?php echo esc_html( $doc['responsable'] ); ?></td></tr>
				<tr><th>Subido por</th><td><?php echo esc_html( qhd_nombre_usuario( $doc['propietario'] ) ); ?></td></tr>
				<tr><th>Creado</th><td><?php echo esc_html( qhd_fecha( $doc['creado'] ) ); ?></td></tr>
				<tr><th>Última modificación</th><td><?php echo esc_html( qhd_fecha( $doc['modificado'] ) ); ?></td></tr>
			</tbody>
		</table>

		<h2>Revisiones</h2>
		<table class="widefat striped">
			<thead><tr><th>Rev.</th><th>Fecha</th><th>Autor</th><th>Formato</th><th>Tamaño</th><th>SHA-256</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $revs as $r ) : ?>
				<tr>
					<td><?php echo (int) $r['numero']; ?><?php echo (int) $r['id'] === (int) $doc['revision_actual'] ? ' (vigente)' : ''; ?></td>
					<td><?php echo esc_html( qhd_fecha( $r['creado'] ) ); ?></td>
					<td><?php echo esc_html( qhd_nombre_usuario( $r['autor'] ) ); ?></td>
					<td><?php echo esc_html( strtoupper( $r['extension'] ) ); ?></td>
					<td><?php echo esc_html( qhd_tamano( $r['tamano'] ) ); ?></td>
					<td><code title="<?php echo esc_attr( $r['sha256'] ); ?>"><?php echo esc_html( substr( $r['sha256'], 0, 16 ) ); ?>…</code></td>
					<td><?php if ( qhd_puede( 'descargar', $doc ) ) : ?><a class="button button-small" href="<?php echo esc_url( qhd_url_descarga( $r['id'] ) ); ?>">Descargar</a><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( qhd_puede( 'revisar', $doc ) ) : ?>
			<h2>Subir nueva revisión</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="qhd_revisar">
				<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
				<?php wp_nonce_field( 'qhd_revisar_' . $id ); ?>
				<input type="file" name="fichero" accept=".pdf,.docx" required>
				<button class="button button-primary">Guardar revisión</button>
				<p class="description">La revisión anterior se conserva en el historial.</p>
			</form>
		<?php endif; ?>

		<h2>Historial</h2>
		<table class="widefat striped">
			<thead><tr><th>Fecha</th><th>Usuario</th><th>Operación</th><th>Detalle</th></tr></thead>
			<tbody>
			<?php foreach ( $historial as $h ) : ?>
				<tr>
					<td><?php echo esc_html( qhd_fecha( $h['fecha'] ) ); ?></td>
					<td><?php echo esc_html( $h['usuario'] ); ?></td>
					<td><?php echo esc_html( $h['operacion'] ); ?></td>
					<td><?php echo esc_html( $h['detalle'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( qhd_puede( 'eliminar', $doc ) ) : ?>
			<h2>Eliminar documento</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="qhd_eliminar">
				<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
				<?php wp_nonce_field( 'qhd_eliminar_' . $id ); ?>
				<label><input type="checkbox" name="confirmar" value="1"> Confirmo que quiero eliminar el documento y todas sus revisiones.</label>
				<p><button class="button button-link-delete">Eliminar documento</button></p>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
