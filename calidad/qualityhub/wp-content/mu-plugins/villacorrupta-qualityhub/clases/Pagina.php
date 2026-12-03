<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Marco común de todas las pantallas: cabeceras de seguridad, cabecera con el menú,
 * la plantilla de la pantalla y el pie. También reúne pequeñas utilidades de las vistas.
 *
 * La aplicación no usa JavaScript ni el tema de WordPress. La hoja de estilos va incrustada y
 * la política CSP solo la autoriza por su huella SHA-256 (ningún otro estilo o script se ejecuta).
 */
class Pagina {

	/** Pinta una pantalla completa. $datos son las variables que usa la plantilla. */
	public static function mostrar( string $plantilla, string $titulo, string $activa = '', array $datos = array() ): void {
		$css = (string) file_get_contents( QHD_DIR . 'assets/qualityhub.css' );
		self::cabeceras( $css );

		$usuario = Usuario::actual();
		self::incluir( 'cabecera', array(
			'titulo'  => $titulo,
			'css'     => $css,
			'activa'  => $activa,
			'usuario' => $usuario,
			'wp_user' => wp_get_current_user(),
			'menu'    => self::menu( $usuario ),
		) );
		self::incluir( $plantilla, array_merge( array( 'titulo' => $titulo ), $datos ) );
		echo "</main>\n</body>\n</html>\n";
	}

	/** Incluye una plantilla. Cada clave de $datos pasa a ser una variable dentro de ella. */
	private static function incluir( string $plantilla, array $datos ): void {
		extract( $datos );
		include QHD_DIR . 'plantillas/' . $plantilla . '.php';
	}

	/** Página de error con el estilo de la aplicación. Termina la ejecución. */
	public static function error( int $codigo, string $titulo, string $texto ): void {
		status_header( $codigo );
		$usuario = Usuario::actual();
		$volver  = $usuario->tiene_acceso() ? self::url( $usuario->es_documental() ? 'documentos' : 'acceso' ) : '';
		self::mostrar( 'error', $titulo, '', array( 'texto' => $texto, 'volver' => $volver ) );
		exit;
	}

	/** Opciones del menú según lo que puede hacer el usuario. */
	private static function menu( Usuario $usuario ): array {
		$menu = array();
		if ( $usuario->puede( 'listar' ) ) {
			$menu['documentos'] = 'Documentos';
		}
		if ( $usuario->puede( 'subir' ) ) {
			$menu['subir'] = 'Subir documento';
		}
		if ( $usuario->puede( 'gestionar_usuarios' ) ) {
			$menu['usuarios'] = 'Usuarios';
			$menu['registro'] = 'Registro';
		}
		if ( ! $menu ) {
			$menu['acceso'] = 'Mi acceso'; // Sin acceso documental, es la única pantalla.
		}
		return $menu;
	}

	/** Cabeceras de seguridad de la aplicación. */
	private static function cabeceras( string $css ): void {
		$huella = base64_encode( hash( 'sha256', $css, true ) );
		// El cierre de sesión es un formulario que termina en Keycloak: se autoriza su origen.
		$destinos = trim( "'self' " . self::origen_keycloak() );
		nocache_headers();
		header( 'Cache-Control: no-store, private' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'sha256-$huella'; img-src 'self' data:; form-action $destinos; frame-ancestors 'none'; base-uri 'none'" );
		header( 'X-Frame-Options: DENY' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		header( 'Content-Type: text/html; charset=utf-8' );
	}

	/** Origen (https://host:puerto) de Keycloak, sacado de la configuración del plugin OpenID Connect. */
	private static function origen_keycloak(): string {
		$ajustes = get_option( 'openid_connect_generic_settings', array() );
		$url     = is_array( $ajustes ) ? (string) ( $ajustes['endpoint_end_session'] ?? '' ) : '';
		$partes  = wp_parse_url( $url );
		if ( empty( $partes['scheme'] ) || empty( $partes['host'] ) || 'https' !== $partes['scheme'] ) {
			return '';
		}
		return 'https://' . $partes['host'] . ( isset( $partes['port'] ) ? ':' . (int) $partes['port'] : '' );
	}

	/* ---------- Utilidades para pantallas y acciones ---------- */

	/** URL de una pantalla de la aplicación. */
	public static function url( string $vista = 'documentos', array $args = array() ): string {
		return add_query_arg( array_merge( array( 'vista' => $vista ), $args ), home_url( '/' ) );
	}

	public static function url_documento( int $id ): string {
		return self::url( 'documento', array( 'id' => $id ) );
	}

	/** Vuelve a una pantalla con un mensaje (código de Mensajes::LISTA). Termina la ejecución. */
	public static function volver( string $vista, string $mensaje, array $extra = array() ): void {
		wp_safe_redirect( self::url( $vista, array_merge( array( 'qhd_msg' => $mensaje ), $extra ) ) );
		exit;
	}

	/** Valor de $_GET saneado: 'key' (clave simple), 'texto' o 'numero'. */
	public static function get( string $clave, string $tipo = 'key' ) {
		if ( ! isset( $_GET[ $clave ] ) ) {
			return 'numero' === $tipo ? 0 : '';
		}
		$valor = wp_unslash( $_GET[ $clave ] );
		if ( 'numero' === $tipo ) {
			return absint( $valor );
		}
		return 'texto' === $tipo ? sanitize_text_field( $valor ) : sanitize_key( $valor );
	}

	/** Fecha UTC de la base de datos en hora local del sitio. */
	public static function fecha( ?string $utc ): string {
		return $utc ? get_date_from_gmt( $utc, 'd/m/Y H:i' ) : 'Nunca';
	}

	/** Etiqueta de ámbito con su color. */
	public static function etiqueta_ambito( string $ambito ): string {
		return '<span class="ambito ambito-' . esc_attr( $ambito ) . '">' . esc_html( QHD_AMBITOS[ $ambito ] ?? $ambito ) . '</span>';
	}

	/** URL de destino de los formularios. */
	public static function url_formulario(): string {
		return admin_url( 'admin-post.php' );
	}
}
