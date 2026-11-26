<?php
/**
 * Fase 3: gestión de usuarios y ámbitos (solo Responsable de Calidad) y registro global.
 *
 * - El perfil se puede bajar o subir, pero nunca por encima del techo que da Keycloak.
 * - Nadie puede modificar sus propios permisos.
 * - Las cuentas de Administrador técnico se gestionan en Keycloak, no aquí.
 * - Cada cambio queda en el registro con el antes y el después.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fichas de todos los usuarios que han entrado alguna vez. */
function qhd_lista_usuarios() {
	global $wpdb;
	return $wpdb->get_results( 'SELECT q.*, u.user_login, u.display_name FROM ' . qhd_tabla( 'usuarios' ) . " q LEFT JOIN {$wpdb->users} u ON u.ID = q.user_id ORDER BY u.display_name", ARRAY_A );
}

/** Perfiles documentales que se pueden asignar con un techo dado (de menor a mayor). */
function qhd_perfiles_asignables( $techo ) {
	if ( ! isset( QHD_NIVEL[ $techo ] ) ) {
		return array();
	}
	return array_keys( array_filter( QHD_NIVEL, function ( $n ) use ( $techo ) {
		return $n <= QHD_NIVEL[ $techo ];
	} ) );
}

/** ¿Se puede editar la ficha de este usuario? */
function qhd_editable( $fila ) {
	return $fila && (int) $fila['user_id'] !== get_current_user_id() && isset( QHD_NIVEL[ $fila['techo'] ] );
}

/** Texto corto de una ficha, para el registro. */
function qhd_resumen_permisos( $perfil, $ambitos, $activo ) {
	return sprintf( '%s; ámbitos: %s; %s', $perfil, $ambitos ? $ambitos : 'ninguno', $activo ? 'activo' : 'revocado' );
}

/** Guardar los permisos de un usuario. */
add_action( 'admin_post_qhd_permisos', function () {
	global $wpdb;
	$uid = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
	check_admin_referer( 'qhd_permisos_' . $uid );
	if ( ! qhd_puede( 'gestionar_usuarios' ) ) {
		qhd_denegar( 'gestionar_usuarios' );
	}
	$fila = qhd_usuario( $uid );
	if ( ! qhd_editable( $fila ) ) {
		qhd_denegar( $uid === get_current_user_id() ? 'autoedicion' : 'usuario_no_editable' );
	}

	// Perfil: solo valores de la lista y nunca por encima del techo.
	$perfil = isset( $_POST['perfil'] ) ? sanitize_key( wp_unslash( $_POST['perfil'] ) ) : '';
	if ( ! in_array( $perfil, qhd_perfiles_asignables( $fila['techo'] ), true ) ) {
		qhd_volver( 'qualityhub-usuarios', 'datos', array( 'editar' => $uid ) );
	}
	// Ámbitos: solo los de la configuración.
	$ambitos = isset( $_POST['ambitos'] ) && is_array( $_POST['ambitos'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['ambitos'] ) ) : array();
	$ambitos = array_values( array_intersect( array_keys( QHD_AMBITOS ), $ambitos ) );
	$activo  = empty( $_POST['activo'] ) ? 0 : 1;

	$antes   = qhd_resumen_permisos( $fila['perfil'], $fila['ambitos'], $fila['activo'] );
	$csv     = implode( ',', $ambitos );
	$wpdb->update( qhd_tabla( 'usuarios' ), array(
		'perfil'     => $perfil,
		'ambitos'    => $csv,
		'activo'     => $activo,
		'modificado' => current_time( 'mysql', true ),
	), array( 'user_id' => $uid ) );

	// Rol de WordPress coherente con el acceso: sin acceso, sin rol; con acceso, suscriptor.
	$wp_user = get_userdata( $uid );
	if ( $wp_user ) {
		$wp_user->set_role( $activo ? 'subscriber' : '' );
		if ( ! $activo ) {
			WP_Session_Tokens::get_instance( $uid )->destroy_all(); // La revocación es inmediata.
		}
	}
	$despues = qhd_resumen_permisos( $perfil, $csv, $activo );
	qhd_registrar( 'permisos', null, ( $wp_user ? $wp_user->user_login : $uid ) . ': ' . $antes . ' -> ' . $despues );
	qhd_volver( 'qualityhub-usuarios', 'permisos' );
} );

/** Pantalla de usuarios: listado y, si se pide, formulario de edición. */
function qhd_pantalla_usuarios() {
	if ( ! qhd_puede( 'gestionar_usuarios' ) ) {
		qhd_denegar( 'gestionar_usuarios' );
	}
	$editar = isset( $_GET['editar'] ) ? absint( $_GET['editar'] ) : 0;
	$fila   = $editar ? qhd_usuario( $editar ) : null;
	?>
	<div class="wrap">
		<h1>Usuarios y ámbitos</h1>
		<?php qhd_mostrar_mensaje(); ?>
		<p>El <strong>perfil máximo</strong> lo da la organización desde Keycloak (grupos qh-* de LDAP). Aquí se ajusta el perfil efectivo sin superar ese máximo, se asignan ámbitos y se revoca o restaura el acceso. Los usuarios aparecen tras su primer inicio de sesión.</p>

		<?php if ( $fila && qhd_editable( $fila ) ) :
			$u       = get_userdata( $editar );
			$actuales = $fila['ambitos'] ? explode( ',', $fila['ambitos'] ) : array();
			?>
			<div class="card" style="max-width:720px">
				<h2>Editar: <?php echo esc_html( $u ? $u->display_name . ' (' . $u->user_login . ')' : $editar ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="qhd_permisos">
					<input type="hidden" name="user_id" value="<?php echo (int) $editar; ?>">
					<?php wp_nonce_field( 'qhd_permisos_' . $editar ); ?>
					<table class="form-table" role="presentation">
						<tr><th>Perfil máximo</th><td><?php echo esc_html( QHD_PERFILES[ $fila['techo'] ] ); ?></td></tr>
						<tr><th><label for="qhd-perfil">Perfil</label></th><td><select id="qhd-perfil" name="perfil">
							<?php foreach ( qhd_perfiles_asignables( $fila['techo'] ) as $p ) : ?>
								<option value="<?php echo esc_attr( $p ); ?>" <?php selected( qhd_limitar( $fila['perfil'], $fila['techo'] ), $p ); ?>><?php echo esc_html( QHD_PERFILES[ $p ] ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
						<tr><th>Ámbitos</th><td>
							<?php foreach ( QHD_AMBITOS as $k => $nombre ) : ?>
								<label style="margin-right:16px"><input type="checkbox" name="ambitos[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $actuales, true ) ); ?>> <?php echo esc_html( $nombre ); ?></label>
							<?php endforeach; ?>
							<p class="description">El Responsable de Calidad ve todos los ámbitos aunque no se marquen.</p>
						</td></tr>
						<tr><th>Acceso</th><td><label><input type="checkbox" name="activo" value="1" <?php checked( (int) $fila['activo'], 1 ); ?>> Activo (si se desmarca, se cierra su sesión y pierde el acceso)</label></td></tr>
					</table>
					<?php submit_button( 'Guardar permisos' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=qualityhub-usuarios' ) ); ?>">Cancelar</a>
				</form>
			</div>
		<?php elseif ( $editar ) : ?>
			<div class="notice notice-warning"><p>Ese usuario no se puede editar aquí (es tu propia cuenta o se gestiona en Keycloak).</p></div>
		<?php endif; ?>

		<table class="widefat striped" style="margin-top:16px">
			<thead><tr><th>Usuario</th><th>Perfil</th><th>Perfil máximo</th><th>Ámbitos</th><th>Acceso</th><th>Última conexión</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( qhd_lista_usuarios() as $f ) :
				$amb = $f['ambitos'] ? array_map( function ( $a ) {
					return QHD_AMBITOS[ $a ] ?? $a;
				}, explode( ',', $f['ambitos'] ) ) : array();
				$perfil = qhd_limitar( $f['perfil'], $f['techo'] );
				?>
				<tr>
					<td><strong><?php echo esc_html( $f['display_name'] ? $f['display_name'] : '(eliminado)' ); ?></strong><br><span class="description"><?php echo esc_html( (string) $f['user_login'] ); ?></span></td>
					<td><?php echo esc_html( $perfil ? QHD_PERFILES[ $perfil ] : 'Sin perfil' ); ?></td>
					<td><?php echo esc_html( $f['techo'] ? QHD_PERFILES[ $f['techo'] ] : 'Ninguno (sin acceso)' ); ?></td>
					<td><?php echo esc_html( 'responsable_calidad' === $perfil ? 'Todos' : ( $amb ? implode( ', ', $amb ) : '—' ) ); ?></td>
					<td><?php echo $f['activo'] ? 'Activo' : '<strong>Revocado</strong>'; ?></td>
					<td><?php echo esc_html( qhd_fecha( $f['ultima_conexion'] ) ); ?></td>
					<td><?php if ( qhd_editable( $f ) ) : ?><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=qualityhub-usuarios&editar=' . (int) $f['user_id'] ) ); ?>">Editar</a><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/** Registro global de actividad (solo Responsable de Calidad). */
function qhd_pantalla_registro() {
	global $wpdb;
	if ( ! qhd_puede( 'gestionar_usuarios' ) ) {
		qhd_denegar( 'registro' );
	}
	$operacion = isset( $_GET['operacion'] ) ? sanitize_key( wp_unslash( $_GET['operacion'] ) ) : '';
	$tabla     = qhd_tabla( 'registro' );
	$ops       = $wpdb->get_col( "SELECT DISTINCT operacion FROM $tabla ORDER BY operacion" );
	$filas     = $operacion
		? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tabla WHERE operacion = %s ORDER BY id DESC LIMIT 200", $operacion ), ARRAY_A )
		: $wpdb->get_results( "SELECT * FROM $tabla ORDER BY id DESC LIMIT 200", ARRAY_A );
	?>
	<div class="wrap">
		<h1>Registro de actividad</h1>
		<form method="get" style="margin:12px 0">
			<input type="hidden" name="page" value="qualityhub-registro">
			<select name="operacion">
				<option value="">Todas las operaciones</option>
				<?php foreach ( $ops as $o ) : ?><option value="<?php echo esc_attr( $o ); ?>" <?php selected( $operacion, $o ); ?>><?php echo esc_html( $o ); ?></option><?php endforeach; ?>
			</select>
			<button class="button">Filtrar</button>
			<span class="description">Últimos 200 eventos.</span>
		</form>
		<table class="widefat striped">
			<thead><tr><th>Fecha</th><th>Usuario</th><th>Operación</th><th>Documento</th><th>Detalle</th><th>IP</th></tr></thead>
			<tbody>
			<?php foreach ( $filas as $h ) : ?>
				<tr>
					<td><?php echo esc_html( qhd_fecha( $h['fecha'] ) ); ?></td>
					<td><?php echo esc_html( $h['usuario'] ); ?></td>
					<td><?php echo esc_html( $h['operacion'] ); ?></td>
					<td><?php echo $h['documento_id'] ? (int) $h['documento_id'] : ''; ?></td>
					<td><?php echo esc_html( $h['detalle'] ); ?></td>
					<td><?php echo esc_html( $h['ip'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
