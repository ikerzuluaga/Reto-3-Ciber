<?php
/**
 * Gestión de usuarios (solo Responsable de Calidad): perfil efectivo y acceso.
 *
 * - El perfil se puede bajar o subir, pero nunca por encima del techo que da Keycloak.
 * - Nadie puede modificar sus propios permisos.
 * - Las cuentas de Administrador técnico se gestionan en Keycloak, no aquí.
 * - Cada cambio queda en el registro con el antes y el después.
 * - Los ámbitos no se asignan a usuarios: son la categoría de cada documento.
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
function qhd_resumen_permisos( $perfil, $activo ) {
	return sprintf( '%s; %s', $perfil, $activo ? 'activo' : 'revocado' );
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
		qhd_volver( 'usuarios', 'datos', array( 'editar' => $uid ) );
	}
	$activo  = empty( $_POST['activo'] ) ? 0 : 1;

	$antes   = qhd_resumen_permisos( $fila['perfil'], $fila['activo'] );
	$wpdb->update( qhd_tabla( 'usuarios' ), array(
		'perfil'     => $perfil,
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
	$despues = qhd_resumen_permisos( $perfil, $activo );
	qhd_registrar( 'permisos', null, ( $wp_user ? $wp_user->user_login : $uid ) . ': ' . $antes . ' -> ' . $despues );
	qhd_volver( 'usuarios', 'permisos' );
} );
