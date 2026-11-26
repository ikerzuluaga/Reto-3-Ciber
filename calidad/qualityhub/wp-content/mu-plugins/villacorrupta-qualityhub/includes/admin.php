<?php
/**
 * Acceso a la aplicación y pantallas del panel.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Respuesta segura ante un acceso no autorizado: 403 sin detalles internos. */
function qhd_denegar( $motivo = 'acceso_denegado', $documento_id = null ) {
	if ( is_user_logged_in() ) {
		qhd_registrar( 'denegado', $documento_id, $motivo );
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

/**
 * Parte pública (front): sin sesión no se entra; con sesión pero sin perfil, 403.
 * Si el plugin OpenID Connect está activo, se redirige directamente a Keycloak.
 */
add_action( 'template_redirect', function () {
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
} );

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

/** Panel (wp-admin): sin perfil no se entra, salvo cuentas técnicas locales de administración. */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! qhd_tiene_acceso() && ! current_user_can( 'manage_options' ) ) {
		qhd_denegar( 'sin_perfil' );
	}
} );

/** Tras iniciar sesión, los perfiles documentales van directos a QualityHub. */
add_filter( 'login_redirect', function ( $destino, $solicitado, $user ) {
	if ( $user instanceof WP_User && qhd_es_perfil_documental( qhd_perfil( $user->ID ) ) ) {
		return admin_url( 'admin.php?page=qualityhub-documentos' );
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

/** Menú de QualityHub. */
add_action( 'admin_menu', function () {
	if ( ! qhd_tiene_acceso() ) {
		return;
	}
	add_menu_page( 'QualityHub', 'QualityHub', 'read', 'qualityhub', 'qhd_pantalla_inicio', 'dashicons-media-document', 3 );
	add_submenu_page( 'qualityhub', 'Mi acceso', 'Mi acceso', 'read', 'qualityhub', 'qhd_pantalla_inicio' );
	if ( qhd_puede( 'listar' ) ) {
		add_submenu_page( 'qualityhub', 'Documentos', 'Documentos', 'read', 'qualityhub-documentos', 'qhd_pantalla_documentos' );
		// Ficha de documento: página sin entrada en el menú (se llega desde el listado).
		add_submenu_page( '', 'Documento', 'Documento', 'read', 'qualityhub-documento', 'qhd_pantalla_documento' );
	}
	if ( qhd_puede( 'subir' ) ) {
		add_submenu_page( 'qualityhub', 'Subir documento', 'Subir documento', 'read', 'qualityhub-subir', 'qhd_pantalla_subir' );
	}
	if ( qhd_puede( 'gestionar_usuarios' ) ) {
		add_submenu_page( 'qualityhub', 'Usuarios y ámbitos', 'Usuarios y ámbitos', 'read', 'qualityhub-usuarios', 'qhd_pantalla_usuarios' );
		add_submenu_page( 'qualityhub', 'Registro', 'Registro', 'read', 'qualityhub-registro', 'qhd_pantalla_registro' );
	}
} );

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

/** Pantalla "Mi acceso": perfil, techo, ámbitos y última conexión del usuario actual. */
function qhd_pantalla_inicio() {
	if ( ! qhd_tiene_acceso() ) {
		qhd_denegar( 'sin_perfil' );
	}
	$u       = qhd_usuario();
	$perfil  = qhd_perfil();
	$ambitos = array_map( function ( $a ) {
		return QHD_AMBITOS[ $a ];
	}, qhd_ambitos() );
	?>
	<div class="wrap">
		<h1>QualityHub</h1>
		<table class="widefat striped" style="max-width:640px">
			<tbody>
				<tr><th>Perfil</th><td><?php echo esc_html( QHD_PERFILES[ $perfil ] ); ?></td></tr>
				<tr><th>Perfil máximo autorizado</th><td><?php echo esc_html( QHD_PERFILES[ $u['techo'] ] ); ?></td></tr>
				<tr><th>Ámbitos</th><td><?php echo esc_html( 'responsable_calidad' === $perfil ? 'Todos' : ( $ambitos ? implode( ', ', $ambitos ) : 'Ninguno asignado' ) ); ?></td></tr>
				<tr><th>Última conexión</th><td><?php echo esc_html( qhd_fecha( $u['ultima_conexion'] ) ); ?></td></tr>
			</tbody>
		</table>
		<?php if ( 'admin_tecnico' === $perfil ) : ?>
			<p>Como Administrador técnico gestionas la plataforma, pero no tienes acceso a los documentos.</p>
		<?php elseif ( 'responsable_calidad' !== $perfil && ! $ambitos ) : ?>
			<p>Todavía no tienes ámbitos asignados. Pídeselos al Responsable de Calidad.</p>
		<?php endif; ?>
	</div>
	<?php
}
