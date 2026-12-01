<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Control de acceso general: quién entra a la aplicación, al panel de WordPress y a la API.
 *
 * - La aplicación QualityHub es la web pública del sitio, tras el inicio de sesión único.
 * - El panel (/wp-admin) queda solo para el Administrador técnico. Los perfiles documentales
 *   que intenten entrar se mandan a la aplicación.
 */
class Acceso {

	/** Respuesta ante un acceso no autorizado: se apunta y se devuelve un 403 sin detalles internos. */
	public static function denegar( string $motivo = 'acceso_denegado', ?int $documento_id = null ): void {
		global $pagenow;
		if ( is_user_logged_in() ) {
			Registro::apuntar( 'denegado', $documento_id, $motivo );
		}
		$en_la_app = ! is_admin() || 'admin-post.php' === $pagenow;
		if ( $en_la_app && ! headers_sent() ) {
			Pagina::error( 403, 'Acceso denegado', 'No tienes permiso para acceder a este recurso.' );
		}
		wp_die(
			esc_html__( 'No tienes permiso para acceder a este recurso.' ),
			esc_html__( 'Acceso denegado' ),
			array( 'response' => 403, 'back_link' => true )
		);
	}

	/** API REST: sin sesión no hay respuesta (evita leer contenido o usuarios sin autenticarse). */
	public static function proteger_api( $resultado ) {
		if ( ! empty( $resultado ) ) {
			return $resultado;
		}
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'rest_no_autenticado', 'Autenticación requerida.', array( 'status' => 401 ) );
		}
		return $resultado;
	}

	/**
	 * Panel (wp-admin): sin perfil, 403; perfil documental, a la aplicación.
	 * admin-post.php (formularios y descargas de la app) y AJAX quedan fuera de esta regla.
	 */
	public static function proteger_panel(): void {
		global $pagenow;
		if ( wp_doing_ajax() || 'admin-post.php' === $pagenow || ! is_user_logged_in() ) {
			return;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return; // Administrador técnico (o cuenta local de administración).
		}
		if ( Usuario::actual()->es_documental() ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		self::denegar( 'sin_perfil' );
	}

	/** Barra superior de WordPress: solo para quien administra la plataforma. */
	public static function mostrar_barra( $mostrar ) {
		return $mostrar && current_user_can( 'manage_options' );
	}

	/** Tras iniciar sesión, todo el que tiene acceso va a la aplicación. */
	public static function destino_tras_login( $destino, $solicitado, $user ) {
		if ( $user instanceof \WP_User ) {
			$usuario = Usuario::buscar( $user->ID );
			if ( $usuario && $usuario->tiene_acceso() ) {
				return home_url( '/' );
			}
		}
		return $destino;
	}

	/** Última conexión también para cuentas que entran sin SSO (si tienen ficha). */
	public static function al_entrar( $login, $user ): void {
		$usuario = Usuario::buscar( $user->ID );
		if ( $usuario ) {
			$usuario->marcar_conexion();
		}
	}

	/** Aviso en el panel si el almacén privado no está bien preparado. */
	public static function avisos_almacen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( Almacen::problemas() as $problema ) {
			echo '<div class="notice notice-error"><p><strong>QualityHub:</strong> ' . esc_html( $problema ) . '</p></div>';
		}
	}
}
