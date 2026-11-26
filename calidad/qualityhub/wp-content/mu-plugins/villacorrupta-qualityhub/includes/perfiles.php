<?php
/**
 * Perfiles y permisos.
 *
 * - El "techo" es el perfil máximo que autoriza la organización: llega de Keycloak (rol del
 *   cliente qualityhub, mapeado desde los grupos qh-* de LDAP) en el claim "roles".
 * - El "perfil" es el efectivo dentro de QualityHub. El Responsable de Calidad puede ajustarlo,
 *   pero nunca por encima del techo. En el primer acceso, perfil = techo.
 * - Sin techo no hay acceso (denegación por defecto).
 * - qhd_puede() es la ÚNICA función que decide los permisos sobre documentos.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Perfil máximo a partir de los roles del token. Si hay varios, gana el de más privilegio documental. */
function qhd_techo_desde_roles( $roles ) {
	$roles = is_array( $roles ) ? $roles : array();
	foreach ( array( 'responsable_calidad', 'responsable', 'usuario' ) as $perfil ) {
		if ( in_array( $perfil, $roles, true ) ) {
			return $perfil;
		}
	}
	return in_array( 'admin_tecnico', $roles, true ) ? 'admin_tecnico' : '';
}

/** Ajusta un perfil para que no supere el techo. */
function qhd_limitar( $perfil, $techo ) {
	if ( '' === $techo ) {
		return '';
	}
	if ( 'admin_tecnico' === $techo || 'admin_tecnico' === $perfil || ! isset( QHD_NIVEL[ $perfil ] ) ) {
		return $techo;
	}
	return QHD_NIVEL[ $perfil ] > QHD_NIVEL[ $techo ] ? $techo : $perfil;
}

/** Fila de qhd_usuarios del usuario (o null). */
function qhd_usuario( $user_id = null ) {
	global $wpdb;
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . qhd_tabla( 'usuarios' ) . ' WHERE user_id = %d', $user_id ), ARRAY_A );
}

/** Perfil efectivo. Cadena vacía si no tiene acceso. */
function qhd_perfil( $user_id = null ) {
	$u = qhd_usuario( $user_id );
	if ( ! $u || ! $u['activo'] || '' === $u['techo'] ) {
		return '';
	}
	return qhd_limitar( $u['perfil'], $u['techo'] );
}

/** ¿El perfil da acceso a documentos? (El Administrador técnico no.) */
function qhd_es_perfil_documental( $perfil ) {
	return isset( QHD_NIVEL[ $perfil ] );
}

/**
 * Decide si el usuario puede hacer una acción. Única fuente de verdad de los permisos.
 * Los permisos dependen solo del perfil: todos los perfiles documentales ven todos los
 * documentos (el ámbito es una categoría para clasificar y filtrar, no una restricción).
 *
 * @param string     $accion  listar | ver | descargar | subir | revisar | eliminar | gestionar_usuarios
 * @param array|null $doc     Documento (no influye en la decisión; se mantiene por claridad en las llamadas).
 */
function qhd_puede( $accion, $doc = null, $user_id = null ) {
	$perfil = qhd_perfil( $user_id );
	if ( ! qhd_es_perfil_documental( $perfil ) ) {
		return false; // Sin perfil o Administrador técnico: nada documental.
	}
	$permisos = array(
		'usuario'             => array( 'listar', 'ver', 'descargar' ),
		'responsable'         => array( 'listar', 'ver', 'descargar', 'subir', 'revisar' ),
		'responsable_calidad' => array( 'listar', 'ver', 'descargar', 'subir', 'revisar', 'eliminar', 'gestionar_usuarios' ),
	);
	return in_array( $accion, $permisos[ $perfil ], true );
}

/**
 * Al iniciar sesión por SSO: lee el techo del token, crea o actualiza la ficha y fija el rol de WordPress.
 * El plugin OpenID Connect avisa en dos momentos: usuario existente y usuario recién creado.
 */
function qhd_al_iniciar_sesion( $user, $claim ) {
	global $wpdb;
	if ( ! $user instanceof WP_User ) {
		return;
	}
	$techo = qhd_techo_desde_roles( isset( $claim['roles'] ) ? $claim['roles'] : array() );
	$ahora = current_time( 'mysql', true );
	$fila  = qhd_usuario( $user->ID );

	if ( ! $fila ) {
		$wpdb->insert( qhd_tabla( 'usuarios' ), array(
			'user_id'         => $user->ID,
			'techo'           => $techo,
			'perfil'          => $techo, // Primer acceso: el perfil autorizado por la organización.
			'activo'          => 1,
			'ultima_conexion' => '' !== $techo ? $ahora : null,
			'modificado'      => $ahora,
		) );
		$perfil = $techo;
	} else {
		$perfil = qhd_limitar( $fila['perfil'] ? $fila['perfil'] : $techo, $techo );
		$datos  = array( 'techo' => $techo, 'perfil' => $perfil, 'modificado' => $ahora );
		if ( '' !== $techo && $fila['activo'] ) {
			$datos['ultima_conexion'] = $ahora;
		}
		$wpdb->update( qhd_tabla( 'usuarios' ), $datos, array( 'user_id' => $user->ID ) );
		if ( ! $fila['activo'] ) {
			$perfil = '';
		}
	}

	// Rol de WordPress: solo el Administrador técnico administra la plataforma.
	if ( '' === $techo || '' === $perfil ) {
		$user->set_role( '' );
		qhd_registrar_usuario( 'acceso_sin_perfil', $user );
	} elseif ( 'admin_tecnico' === $perfil ) {
		$user->set_role( 'administrator' );
	} else {
		$user->set_role( 'subscriber' );
	}
}
add_action( 'openid-connect-generic-update-user-using-current-claim', 'qhd_al_iniciar_sesion', 20, 2 );
add_action( 'openid-connect-generic-user-create', 'qhd_al_iniciar_sesion', 20, 2 );

/** Registro de un evento de usuario (sin sesión activa todavía). */
function qhd_registrar_usuario( $operacion, WP_User $user ) {
	global $wpdb;
	$wpdb->insert( qhd_tabla( 'registro' ), array(
		'fecha'     => current_time( 'mysql', true ),
		'user_id'   => (int) $user->ID,
		'usuario'   => $user->user_login,
		'operacion' => $operacion,
		'ip'        => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
	) );
}
