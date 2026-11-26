<?php
/**
 * Control de acceso general: quién entra a la aplicación, al panel de WordPress y a la API.
 *
 * - La aplicación QualityHub es la web pública del sitio (web.php), tras el inicio de sesión único.
 * - El panel de WordPress (/wp-admin) queda solo para el Administrador técnico. Los perfiles
 *   documentales que intenten entrar se mandan a la aplicación.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Respuesta segura ante un acceso no autorizado: 403 sin detalles internos. */
function qhd_denegar( $motivo = 'acceso_denegado', $documento_id = null ) {
	if ( is_user_logged_in() ) {
		qhd_registrar( 'denegado', $documento_id, $motivo );
	}
	global $pagenow;
	$en_app = ! is_admin() || 'admin-post.php' === $pagenow;
	if ( $en_app && function_exists( 'qhd_web_error' ) && ! headers_sent() ) {
		qhd_web_error( 403, 'Acceso denegado', 'No tienes permiso para acceder a este recurso.' );
	}
	wp_die(
		esc_html__( 'No tienes permiso para acceder a este recurso.' ),
		esc_html__( 'Acceso denegado' ),
		array( 'response' => 403, 'back_link' => true )
	);
}

/** ¿Tiene el usuario algún acceso a QualityHub? (perfil documental o Administrador técnico). */
function qhd_tiene_acceso( $user_id = null ) {
	return '' !== qhd_perfil( $user_id );
}

/** API REST: sin sesión no hay respuesta (evita leer contenido o usuarios sin autenticarse). */
add_filter( 'rest_authentication_errors', function ( $resultado ) {
	if ( ! empty( $resultado ) ) {
		return $resultado;
	}
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'rest_no_autenticado', 'Autenticación requerida.', array( 'status' => 401 ) );
	}
	return $resultado;
} );

/**
 * Panel (wp-admin):
 * - sin perfil y sin ser administrador local: 403;
 * - perfil documental: se le manda a la aplicación (el panel no es para ellos).
 * admin-post.php (formularios y descargas de la app) y AJAX quedan fuera de esta regla.
 */
add_action( 'admin_init', function () {
	global $pagenow;
	if ( wp_doing_ajax() || 'admin-post.php' === $pagenow || ! is_user_logged_in() ) {
		return;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return; // Administrador técnico (o cuenta local de administración).
	}
	if ( qhd_es_perfil_documental( qhd_perfil() ) ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
	qhd_denegar( 'sin_perfil' );
} );

/** Barra superior de WordPress: solo para quien administra la plataforma. */
add_filter( 'show_admin_bar', function ( $mostrar ) {
	return $mostrar && current_user_can( 'manage_options' );
} );

/** Tras iniciar sesión, todo el mundo va a la aplicación. */
add_filter( 'login_redirect', function ( $destino, $solicitado, $user ) {
	if ( $user instanceof WP_User && qhd_tiene_acceso( $user->ID ) ) {
		return home_url( '/' );
	}
	return $destino;
}, 10, 3 );

/** Última conexión también para cuentas que entran sin SSO (si tienen ficha). */
add_action( 'wp_login', function ( $login, $user ) {
	global $wpdb;
	if ( qhd_usuario( $user->ID ) ) {
		$wpdb->update( qhd_tabla( 'usuarios' ), array( 'ultima_conexion' => current_time( 'mysql', true ) ), array( 'user_id' => $user->ID ) );
	}
}, 10, 2 );

/** Aviso al administrador si el almacén privado no está bien preparado. */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	foreach ( qhd_almacen_problemas() as $p ) {
		echo '<div class="notice notice-error"><p><strong>QualityHub:</strong> ' . esc_html( $p ) . '</p></div>';
	}
} );

/** Fecha UTC de la base de datos en hora local del sitio. */
function qhd_fecha( $utc ) {
	return $utc ? get_date_from_gmt( $utc, 'd/m/Y H:i' ) : 'Nunca';
}
