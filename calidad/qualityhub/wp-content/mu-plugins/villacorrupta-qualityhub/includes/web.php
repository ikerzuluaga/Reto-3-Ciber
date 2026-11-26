<?php
/**
 * Interfaz web de QualityHub: la aplicación que ve el usuario tras el inicio de sesión único.
 *
 * Sustituye a la portada de WordPress. No usa el tema ni el panel: genera su propio HTML,
 * sin JavaScript, con su hoja de estilos incrustada y cabeceras de seguridad propias.
 * Los formularios y descargas van a admin-post.php, donde se comprueban nonce y permisos.
 *
 * Vistas (?vista=): documentos, documento, subir, usuarios, registro, acceso.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Utilidades ---------- */

/** URL de una vista de la aplicación. */
function qhd_url( $vista = 'documentos', $args = array() ) {
	return add_query_arg( array_merge( array( 'vista' => $vista ), $args ), home_url( '/' ) );
}

/** URL de la ficha de un documento. */
function qhd_url_documento( $id ) {
	return qhd_url( 'documento', array( 'id' => (int) $id ) );
}

/** URL de descarga firmada (nonce) de una revisión. */
function qhd_url_descarga( $rev_id ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=qhd_descargar&rev=' . (int) $rev_id ), 'qhd_descargar_' . (int) $rev_id );
}

/** Vuelve a una vista con un mensaje (solo códigos de la lista QHD_MENSAJES). */
function qhd_volver( $vista, $mensaje, $extra = array() ) {
	wp_safe_redirect( qhd_url( $vista, array_merge( array( 'qhd_msg' => $mensaje ), $extra ) ) );
	exit;
}

/** Muestra el mensaje indicado en la URL (?qhd_msg=código) si está en la lista. */
function qhd_mostrar_mensaje() {
	$c = isset( $_GET['qhd_msg'] ) ? sanitize_key( wp_unslash( $_GET['qhd_msg'] ) ) : '';
	if ( isset( QHD_MENSAJES[ $c ] ) ) {
		$tipo = 'success' === QHD_MENSAJES[ $c ][0] ? 'ok' : 'error';
		printf( '<p class="msg msg-%s" role="%s">%s</p>', esc_attr( $tipo ), 'ok' === $tipo ? 'status' : 'alert', esc_html( QHD_MENSAJES[ $c ][1] ) );
	}
}

/** Separa "PR-CAL-01 Control de..." en código y nombre. Si no hay código, el código va vacío. */
function qhd_partir_titulo( $titulo ) {
	if ( preg_match( '/^([A-Z]{2,3}-[A-Z]{2,4}-\d{2,3})\s+(.+)$/u', $titulo, $m ) ) {
		return array( $m[1], $m[2] );
	}
	return array( '', $titulo );
}

/** Etiqueta de ámbito con su color. */
function qhd_etiqueta_ambito( $a ) {
	return '<span class="ambito ambito-' . esc_attr( $a ) . '">' . esc_html( QHD_AMBITOS[ $a ] ?? $a ) . '</span>';
}

/** Valor de $_GET saneado. */
function qhd_get( $clave, $tipo = 'key' ) {
	if ( ! isset( $_GET[ $clave ] ) ) {
		return '';
	}
	$v = wp_unslash( $_GET[ $clave ] );
	return 'texto' === $tipo ? sanitize_text_field( $v ) : sanitize_key( $v );
}

/* ---------- Marco de la página ---------- */

/** Cabeceras de seguridad de la aplicación. La hoja de estilos se autoriza por su huella. */
function qhd_web_cabeceras( $css ) {
	$hash = base64_encode( hash( 'sha256', $css, true ) );
	nocache_headers();
	header( 'Cache-Control: no-store, private' );
	header( "Content-Security-Policy: default-src 'none'; style-src 'sha256-$hash'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" );
	header( 'X-Frame-Options: DENY' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: same-origin' );
	header( 'Content-Type: text/html; charset=utf-8' );
}

/** Abre la página: cabecera con navegación según permisos. */
function qhd_web_inicio( $titulo, $activa = '' ) {
	$css = (string) file_get_contents( QHD_DIR . 'assets/qualityhub.css' );
	qhd_web_cabeceras( $css );
	$user   = wp_get_current_user();
	$perfil = qhd_perfil();
	$menu   = array();
	if ( qhd_puede( 'listar' ) ) {
		$menu['documentos'] = 'Documentos';
	}
	if ( qhd_puede( 'subir' ) ) {
		$menu['subir'] = 'Subir documento';
	}
	if ( qhd_puede( 'gestionar_usuarios' ) ) {
		$menu['usuarios'] = 'Usuarios';
		$menu['registro'] = 'Registro';
	}
	if ( ! $menu ) {
		$menu['acceso'] = 'Mi acceso'; // Sin acceso documental, es la única pantalla.
	}
	?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $titulo ); ?> · QualityHub</title>
<style><?php echo $css; // phpcs:ignore -- hoja de estilos propia, leída del disco. ?></style>
</head>
<body>
<a class="salto" href="#contenido">Saltar al contenido</a>
<header class="cab">
	<div class="cab-in">
		<a class="marca" href="<?php echo esc_url( qhd_url() ); ?>">QualityHub <small>Villacorrupta</small></a>
		<?php if ( $user->exists() ) : ?>
		<nav class="nav" aria-label="Principal">
			<?php foreach ( $menu as $vista => $texto ) : ?>
				<a href="<?php echo esc_url( qhd_url( $vista ) ); ?>"<?php echo $vista === $activa ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $texto ); ?></a>
			<?php endforeach; ?>
		</nav>
		<div class="quien">
			<a class="yo" href="<?php echo esc_url( qhd_url( 'acceso' ) ); ?>" title="Mi acceso"<?php echo 'acceso' === $activa ? ' aria-current="page"' : ''; ?>><strong><?php echo esc_html( $user->display_name ); ?></strong><?php echo $perfil ? ' · ' . esc_html( QHD_PERFILES[ $perfil ] ) : ''; ?></a>
			<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Cerrar sesión</a>
		</div>
		<?php endif; ?>
	</div>
</header>
<main id="contenido">
	<?php
}

/** Cierra la página. */
function qhd_web_fin() {
	echo "</main>\n</body>\n</html>\n";
}

/** Página de error con el estilo de la aplicación (termina la ejecución). */
function qhd_web_error( $codigo, $titulo, $texto ) {
	status_header( $codigo );
	qhd_web_inicio( $titulo );
	echo '<h1>' . esc_html( $titulo ) . '</h1><p class="sub">' . esc_html( $texto ) . '</p>';
	if ( qhd_tiene_acceso() ) {
		echo '<p><a class="btn btn-sec" href="' . esc_url( qhd_url( qhd_es_perfil_documental( qhd_perfil() ) ? 'documentos' : 'acceso' ) ) . '">Volver a QualityHub</a></p>';
	}
	qhd_web_fin();
	exit;
}

/* ---------- Entrada: toda la parte pública del sitio es la aplicación ---------- */

add_action( 'template_redirect', function () {
	// Sin sesión: directos a Keycloak (si el plugin OpenID Connect está activo).
	if ( ! is_user_logged_in() ) {
		$url = shortcode_exists( 'openid_connect_generic_auth_url' ) ? do_shortcode( '[openid_connect_generic_auth_url]' ) : '';
		if ( $url && 0 === strpos( $url, 'http' ) ) {
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- URL del proveedor de identidad configurado.
			exit;
		}
		auth_redirect();
	}
	if ( ! qhd_tiene_acceso() && ! current_user_can( 'manage_options' ) ) {
		qhd_denegar( 'sin_perfil' );
	}

	$documental = qhd_es_perfil_documental( qhd_perfil() );
	$vista      = qhd_get( 'vista' );
	if ( '' === $vista ) {
		$vista = $documental ? 'documentos' : 'acceso';
	}
	$vistas = array(
		'documentos' => 'qhd_vista_documentos',
		'documento'  => 'qhd_vista_documento',
		'subir'      => 'qhd_vista_subir',
		'usuarios'   => 'qhd_vista_usuarios',
		'registro'   => 'qhd_vista_registro',
		'acceso'     => 'qhd_vista_acceso',
	);
	if ( ! isset( $vistas[ $vista ] ) ) {
		qhd_web_error( 404, 'Página no encontrada', 'La página que buscas no existe.' );
	}
	call_user_func( $vistas[ $vista ] );
	exit;
}, 1 );

/* ---------- Vistas ---------- */

/** Listado de documentos con filtros. */
function qhd_vista_documentos() {
	if ( ! qhd_puede( 'listar' ) ) {
		qhd_denegar( 'listar' );
	}
	$filtros = array( 'ambito' => qhd_get( 'ambito' ), 'tipo' => qhd_get( 'tipo' ), 'buscar' => qhd_get( 'buscar', 'texto' ) );
	$docs    = qhd_documentos_visibles( $filtros );

	qhd_web_inicio( 'Documentos', 'documentos' );
	?>
	<div class="fila-titulo">
		<div>
			<h1>Documentos</h1>
			<p class="sub">Documentación del sistema de gestión de la calidad. Siempre se descarga la revisión vigente salvo que elijas otra.</p>
		</div>
		<?php if ( qhd_puede( 'subir' ) ) : ?>
			<a class="btn" href="<?php echo esc_url( qhd_url( 'subir' ) ); ?>">Subir documento</a>
		<?php endif; ?>
	</div>
	<?php qhd_mostrar_mensaje(); ?>

		<form class="filtros" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search">
			<input type="hidden" name="vista" value="documentos">
			<select name="ambito" aria-label="Ámbito">
				<option value="">Todos los ámbitos</option>
				<?php foreach ( QHD_AMBITOS as $a => $nombre ) : ?>
					<option value="<?php echo esc_attr( $a ); ?>" <?php selected( $filtros['ambito'], $a ); ?>><?php echo esc_html( $nombre ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="tipo" aria-label="Tipo">
				<option value="">Todos los tipos</option>
				<?php foreach ( QHD_TIPOS as $k => $t ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $filtros['tipo'], $k ); ?>><?php echo esc_html( $t ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="search" name="buscar" value="<?php echo esc_attr( $filtros['buscar'] ); ?>" placeholder="Buscar por título o responsable" aria-label="Buscar">
			<button class="btn btn-sec">Filtrar</button>
		</form>

		<table class="tabla respons">
			<thead><tr><th>Código</th><th>Documento</th><th>Ámbito</th><th>Responsable</th><th>Revisión</th><th>Actualizado</th></tr></thead>
			<tbody>
			<?php if ( ! $docs ) : ?>
				<tr><td class="vacia" colspan="6">No hay documentos con estos filtros.</td></tr>
			<?php endif; ?>
			<?php foreach ( $docs as $d ) :
				list( $cod, $nombre ) = qhd_partir_titulo( $d['titulo'] );
				?>
				<tr>
					<td class="codigo"><?php echo esc_html( $cod ); ?></td>
					<td class="doc"><a href="<?php echo esc_url( qhd_url_documento( $d['id'] ) ); ?>"><?php echo esc_html( $nombre ); ?></a><br><span class="tenue"><?php echo esc_html( ( QHD_TIPOS[ $d['tipo'] ] ?? $d['tipo'] ) . ' · ' . strtoupper( (string) $d['extension'] ) ); ?></span></td>
					<td><?php echo qhd_etiqueta_ambito( $d['ambito'] ); // phpcs:ignore -- escapado en la función. ?></td>
					<td><?php echo esc_html( $d['responsable'] ); ?></td>
					<td>Rev. <?php echo (int) $d['numero']; ?></td>
					<td class="tenue"><?php echo esc_html( qhd_fecha( $d['modificado'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php
	qhd_web_fin();
}

/** Ficha de un documento. */
function qhd_vista_documento() {
	global $wpdb;
	$id  = absint( qhd_get( 'id' ) );
	$doc = qhd_documento( $id );
	if ( ! $doc ) {
		qhd_web_error( 404, 'Documento no encontrado', 'El documento no existe o ha sido eliminado.' );
	}
	if ( ! qhd_puede( 'ver', $doc ) ) {
		qhd_denegar( 'ver', $id );
	}
	$revs      = qhd_revisiones( $id );
	$historial = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . qhd_tabla( 'registro' ) . ' WHERE documento_id = %d ORDER BY id DESC LIMIT 50', $id ), ARRAY_A );
	list( $cod, $nombre ) = qhd_partir_titulo( $doc['titulo'] );
	$vigente = null;
	foreach ( $revs as $r ) {
		if ( (int) $r['id'] === (int) $doc['revision_actual'] ) {
			$vigente = $r;
		}
	}

	qhd_web_inicio( $doc['titulo'], 'documentos' );
	?>
	<a class="volver" href="<?php echo esc_url( qhd_url( 'documentos' ) ); ?>">← Volver a documentos</a>
	<?php qhd_mostrar_mensaje(); ?>
	<div class="ficha">
		<div>
			<?php if ( $cod ) : ?><p class="ficha-cod"><?php echo esc_html( $cod ); ?></p><?php endif; ?>
			<h1><?php echo esc_html( $nombre ); ?></h1>
			<p class="sub"><?php echo esc_html( QHD_TIPOS[ $doc['tipo'] ] ?? $doc['tipo'] ); ?> · <?php echo qhd_etiqueta_ambito( $doc['ambito'] ); // phpcs:ignore ?></p>

			<h2>Revisiones</h2>
			<table class="tabla respons">
				<thead><tr><th>Revisión</th><th>Fecha</th><th>Autor</th><th>Formato</th><th>Huella SHA-256</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $revs as $r ) : ?>
					<tr>
						<td><strong>Rev. <?php echo (int) $r['numero']; ?></strong><?php echo (int) $r['id'] === (int) $doc['revision_actual'] ? '<span class="sello">VIGENTE</span>' : ''; ?></td>
						<td class="tenue"><?php echo esc_html( qhd_fecha( $r['creado'] ) ); ?></td>
						<td><?php echo esc_html( qhd_nombre_usuario( $r['autor'] ) ); ?></td>
						<td><?php echo esc_html( strtoupper( $r['extension'] ) . ' · ' . qhd_tamano( $r['tamano'] ) ); ?></td>
						<td class="hash" title="<?php echo esc_attr( $r['sha256'] ); ?>"><?php echo esc_html( substr( $r['sha256'], 0, 16 ) ); ?>…</td>
						<td><?php if ( qhd_puede( 'descargar', $doc ) ) : ?><a class="btn btn-sec btn-peq" href="<?php echo esc_url( qhd_url_descarga( $r['id'] ) ); ?>">Descargar</a><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Historial</h2>
			<table class="tabla respons">
				<thead><tr><th>Fecha</th><th>Usuario</th><th>Operación</th><th>Detalle</th></tr></thead>
				<tbody>
				<?php foreach ( $historial as $h ) : ?>
					<tr>
						<td class="tenue"><?php echo esc_html( qhd_fecha( $h['fecha'] ) ); ?></td>
						<td><?php echo esc_html( $h['usuario'] ); ?></td>
						<td><?php echo esc_html( $h['operacion'] ); ?></td>
						<td><?php echo esc_html( $h['detalle'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<aside class="lateral">
			<div class="hoja">
				<h2>Datos</h2>
				<dl class="datos">
					<dt>Responsable</dt><dd><?php echo esc_html( $doc['responsable'] ); ?></dd>
					<dt>Subido por</dt><dd><?php echo esc_html( qhd_nombre_usuario( $doc['propietario'] ) ); ?></dd>
					<dt>Creado</dt><dd><?php echo esc_html( qhd_fecha( $doc['creado'] ) ); ?></dd>
					<dt>Actualizado</dt><dd><?php echo esc_html( qhd_fecha( $doc['modificado'] ) ); ?></dd>
				</dl>
				<?php if ( $vigente && qhd_puede( 'descargar', $doc ) ) : ?>
					<p><a class="btn" href="<?php echo esc_url( qhd_url_descarga( $vigente['id'] ) ); ?>">Descargar revisión vigente</a></p>
				<?php endif; ?>
			</div>

			<?php if ( qhd_puede( 'revisar', $doc ) ) : ?>
				<div class="hoja">
					<h2>Nueva revisión</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
						<input type="hidden" name="action" value="qhd_revisar">
						<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
						<?php wp_nonce_field( 'qhd_revisar_' . $id ); ?>
						<div class="campo">
							<label for="qhd-rev">Fichero (PDF o .docx, máx. 10 MB)</label>
							<input id="qhd-rev" type="file" name="fichero" accept=".pdf,.docx" required>
							<p class="ayuda">La revisión anterior se conserva.</p>
						</div>
						<button class="btn">Guardar revisión</button>
					</form>
				</div>
			<?php endif; ?>

			<?php if ( qhd_puede( 'eliminar', $doc ) ) : ?>
				<div class="hoja">
					<h2>Eliminar</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="qhd_eliminar">
						<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
						<?php wp_nonce_field( 'qhd_eliminar_' . $id ); ?>
						<div class="campo opciones"><label><input type="checkbox" name="confirmar" value="1"> Confirmo que quiero eliminar el documento y todas sus revisiones</label></div>
						<button class="btn btn-peligro">Eliminar documento</button>
					</form>
				</div>
			<?php endif; ?>
		</aside>
	</div>
	<?php
	qhd_web_fin();
}

/** Formulario de subida. */
function qhd_vista_subir() {
	if ( ! qhd_puede( 'subir' ) ) {
		qhd_denegar( 'subir' );
	}
	qhd_web_inicio( 'Subir documento', 'subir' );
	?>
	<h1>Subir documento</h1>
	<p class="sub">El ámbito indica a qué área pertenece el documento.</p>
	<?php qhd_mostrar_mensaje(); ?>
	<form class="hoja estrecha" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="qhd_subir">
		<?php wp_nonce_field( 'qhd_subir' ); ?>
		<div class="campo">
			<label for="qhd-titulo">Título</label>
			<input id="qhd-titulo" type="text" name="titulo" maxlength="200" class="ancho" required>
			<p class="ayuda">Empieza por el código, por ejemplo: IT-CAL-02 Calibración de equipos.</p>
		</div>
		<div class="campo opciones">
			<div><label for="qhd-tipo">Tipo</label>
				<select id="qhd-tipo" name="tipo" required>
					<?php foreach ( QHD_TIPOS as $k => $t ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $t ); ?></option><?php endforeach; ?>
				</select></div>
			<div><label for="qhd-ambito">Ámbito</label>
				<select id="qhd-ambito" name="ambito" required>
					<?php foreach ( QHD_AMBITOS as $a => $nombre ) : ?><option value="<?php echo esc_attr( $a ); ?>"><?php echo esc_html( $nombre ); ?></option><?php endforeach; ?>
				</select></div>
		</div>
		<div class="campo">
			<label for="qhd-responsable">Responsable del documento</label>
			<input id="qhd-responsable" type="text" name="responsable" maxlength="120" value="<?php echo esc_attr( wp_get_current_user()->display_name ); ?>" class="ancho" required>
		</div>
		<div class="campo">
			<label for="qhd-fichero">Fichero</label>
			<input id="qhd-fichero" type="file" name="fichero" accept=".pdf,.docx" required>
			<p class="ayuda">PDF o Word (.docx), máximo 10 MB. Se rechazan ficheros con macros, scripts u objetos incrustados.</p>
		</div>
		<button class="btn">Subir documento</button>
	</form>
	<?php
	qhd_web_fin();
}

/** Usuarios y ámbitos (Responsable de Calidad). */
function qhd_vista_usuarios() {
	if ( ! qhd_puede( 'gestionar_usuarios' ) ) {
		qhd_denegar( 'gestionar_usuarios' );
	}
	$editar = absint( qhd_get( 'editar' ) );
	$fila   = $editar ? qhd_usuario( $editar ) : null;
	qhd_web_inicio( 'Usuarios', 'usuarios' );
	?>
	<h1>Usuarios</h1>
	<p class="sub">El perfil máximo lo decide la organización en Keycloak. Aquí se puede bajar el perfil sin superar ese máximo y retirar o devolver el acceso. Cada usuario aparece tras su primer inicio de sesión.</p>
	<?php qhd_mostrar_mensaje(); ?>

	<?php if ( $fila && qhd_editable( $fila ) ) :
		$u = get_userdata( $editar );
		?>
		<form class="hoja estrecha separada" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2 class="sin-margen">Editar a <?php echo esc_html( $u ? $u->display_name : (string) $editar ); ?></h2>
			<input type="hidden" name="action" value="qhd_permisos">
			<input type="hidden" name="user_id" value="<?php echo (int) $editar; ?>">
			<?php wp_nonce_field( 'qhd_permisos_' . $editar ); ?>
			<div class="campo"><label>Perfil máximo</label><?php echo esc_html( QHD_PERFILES[ $fila['techo'] ] ); ?></div>
			<div class="campo">
				<label for="qhd-perfil">Perfil</label>
				<select id="qhd-perfil" name="perfil">
					<?php foreach ( qhd_perfiles_asignables( $fila['techo'] ) as $p ) : ?>
						<option value="<?php echo esc_attr( $p ); ?>" <?php selected( qhd_limitar( $fila['perfil'], $fila['techo'] ), $p ); ?>><?php echo esc_html( QHD_PERFILES[ $p ] ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="campo opciones"><label><input type="checkbox" name="activo" value="1" <?php checked( (int) $fila['activo'], 1 ); ?>> Acceso activo (si se desmarca, se cierra su sesión al momento)</label></div>
			<button class="btn">Guardar permisos</button>
			<a class="btn btn-sec" href="<?php echo esc_url( qhd_url( 'usuarios' ) ); ?>">Cancelar</a>
		</form>
	<?php elseif ( $editar ) : ?>
		<p class="msg msg-error" role="alert">Ese usuario no se puede editar aquí: es tu propia cuenta o se gestiona en Keycloak.</p>
	<?php endif; ?>

	<table class="tabla respons">
		<thead><tr><th>Usuario</th><th>Perfil</th><th>Perfil máximo</th><th>Acceso</th><th>Última conexión</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( qhd_lista_usuarios() as $f ) :
			$perfil = qhd_limitar( $f['perfil'], $f['techo'] );
			?>
			<tr>
				<td><strong><?php echo esc_html( $f['display_name'] ? $f['display_name'] : '(eliminado)' ); ?></strong><br><span class="tenue"><?php echo esc_html( (string) $f['user_login'] ); ?></span></td>
				<td><?php echo esc_html( $perfil ? QHD_PERFILES[ $perfil ] : 'Sin perfil' ); ?></td>
				<td class="tenue"><?php echo esc_html( $f['techo'] ? QHD_PERFILES[ $f['techo'] ] : 'Ninguno' ); ?></td>
				<td><?php echo $f['activo'] ? 'Activo' : '<strong class="retirado">Retirado</strong>'; ?></td>
				<td class="tenue"><?php echo esc_html( qhd_fecha( $f['ultima_conexion'] ) ); ?></td>
				<td><?php if ( qhd_editable( $f ) ) : ?><a class="btn btn-sec btn-peq" href="<?php echo esc_url( qhd_url( 'usuarios', array( 'editar' => (int) $f['user_id'] ) ) ); ?>">Editar</a><?php endif; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	qhd_web_fin();
}

/** Registro global de actividad (Responsable de Calidad). */
function qhd_vista_registro() {
	global $wpdb;
	if ( ! qhd_puede( 'gestionar_usuarios' ) ) {
		qhd_denegar( 'registro' );
	}
	$operacion = qhd_get( 'operacion' );
	$tabla     = qhd_tabla( 'registro' );
	$ops       = $wpdb->get_col( "SELECT DISTINCT operacion FROM $tabla ORDER BY operacion" );
	$filas     = $operacion
		? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tabla WHERE operacion = %s ORDER BY id DESC LIMIT 200", $operacion ), ARRAY_A )
		: $wpdb->get_results( "SELECT * FROM $tabla ORDER BY id DESC LIMIT 200", ARRAY_A );
	qhd_web_inicio( 'Registro', 'registro' );
	?>
	<h1>Registro de actividad</h1>
	<p class="sub">Últimos 200 eventos: subidas, descargas, revisiones, eliminaciones, cambios de permisos y accesos denegados.</p>
	<form class="filtros" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<input type="hidden" name="vista" value="registro">
		<select name="operacion" aria-label="Operación">
			<option value="">Todas las operaciones</option>
			<?php foreach ( $ops as $o ) : ?><option value="<?php echo esc_attr( $o ); ?>" <?php selected( $operacion, $o ); ?>><?php echo esc_html( $o ); ?></option><?php endforeach; ?>
		</select>
		<button class="btn btn-sec">Filtrar</button>
	</form>
	<table class="tabla respons">
		<thead><tr><th>Fecha</th><th>Usuario</th><th>Operación</th><th>Detalle</th><th>IP</th></tr></thead>
		<tbody>
		<?php if ( ! $filas ) : ?><tr><td class="vacia" colspan="5">No hay eventos.</td></tr><?php endif; ?>
		<?php foreach ( $filas as $h ) : ?>
			<tr>
				<td class="tenue"><?php echo esc_html( qhd_fecha( $h['fecha'] ) ); ?></td>
				<td><?php echo esc_html( $h['usuario'] ); ?></td>
				<td><?php echo esc_html( $h['operacion'] ); ?></td>
				<td><?php echo esc_html( $h['detalle'] ); ?></td>
				<td class="tenue"><?php echo esc_html( $h['ip'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	qhd_web_fin();
}

/** Mi acceso: perfil, perfil máximo, ámbitos y última conexión. */
function qhd_vista_acceso() {
	$u       = qhd_usuario();
	$perfil  = qhd_perfil();
	qhd_web_inicio( 'Mi acceso', 'acceso' );
	?>
	<h1>Mi acceso</h1>
	<p class="sub">Qué puedes hacer en QualityHub y de dónde viene.</p>
	<div class="hoja estrecha">
		<dl class="datos">
			<dt>Perfil</dt><dd class="perfil-dato"><?php echo esc_html( $perfil ? QHD_PERFILES[ $perfil ] : 'Sin perfil' ); ?></dd>
			<dt>Perfil máximo</dt><dd><?php echo esc_html( $u && $u['techo'] ? QHD_PERFILES[ $u['techo'] ] : 'Ninguno' ); ?> <span class="tenue">(lo asigna la organización en Keycloak)</span></dd>
			<dt>Puedes</dt><dd><?php echo esc_html( array( 'usuario' => 'Consultar y descargar documentos', 'responsable' => 'Consultar, descargar, subir documentos y nuevas revisiones', 'responsable_calidad' => 'Todo lo anterior, eliminar documentos, gestionar usuarios y ver el registro' )[ $perfil ] ?? 'Ninguna acción sobre documentos' ); ?></dd>
			<dt>Última conexión</dt><dd><?php echo esc_html( qhd_fecha( $u ? $u['ultima_conexion'] : null ) ); ?></dd>
		</dl>
	</div>
	<?php if ( 'admin_tecnico' === $perfil || current_user_can( 'manage_options' ) ) : ?>
		<p class="nota">Como Administrador técnico gestionas la plataforma, pero no tienes acceso a los documentos.</p>
		<p><a class="btn btn-sec" href="<?php echo esc_url( admin_url() ); ?>">Ir al panel de administración</a></p>
	<?php endif; ?>
	<?php
	qhd_web_fin();
}
