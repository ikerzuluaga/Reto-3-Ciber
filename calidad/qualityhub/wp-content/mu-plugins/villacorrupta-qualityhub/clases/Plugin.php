<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Punto de entrada: engancha cada clase a WordPress. Aquí se ve de un vistazo
 * qué hace el plugin y en qué momento.
 */
class Plugin {

	/** Acciones de formularios y descargas (admin-post.php?action=qhd_...). */
	const ACCIONES = array( 'subir', 'revisar', 'eliminar', 'descargar', 'permisos', 'salir' );

	public static function iniciar(): void {
		// Tablas propias y protección del almacén.
		add_action( 'init', array( BaseDatos::class, 'actualizar_si_hace_falta' ), 1 );
		add_action( 'init', array( Almacen::class, 'proteger' ) );

		// Inicio de sesión único: el plugin OpenID Connect avisa con el usuario y los datos del token.
		add_action( 'openid-connect-generic-update-user-using-current-claim', array( Usuario::class, 'al_iniciar_sesion' ), 20, 2 );
		add_action( 'openid-connect-generic-user-create', array( Usuario::class, 'al_iniciar_sesion' ), 20, 2 );

		// Control de acceso al panel, a la API y tras el login.
		add_filter( 'rest_authentication_errors', array( Acceso::class, 'proteger_api' ) );
		add_action( 'admin_init', array( Acceso::class, 'proteger_panel' ) );
		add_filter( 'show_admin_bar', array( Acceso::class, 'mostrar_barra' ) );
		add_filter( 'login_redirect', array( Acceso::class, 'destino_tras_login' ), 10, 3 );
		add_action( 'wp_login', array( Acceso::class, 'al_entrar' ), 10, 2 );
		add_action( 'admin_notices', array( Acceso::class, 'avisos_almacen' ) );

		// La parte pública del sitio es la aplicación QualityHub.
		add_action( 'template_redirect', function () {
			( new Pantallas( Usuario::actual() ) )->atender();
		}, 1 );

		// Formularios y descargas: cada acción es un método de la clase Acciones.
		foreach ( self::ACCIONES as $accion ) {
			add_action( 'admin_post_qhd_' . $accion, function () use ( $accion ) {
				( new Acciones( Usuario::actual() ) )->$accion();
			} );
		}
	}
}
