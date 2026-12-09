<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Pantallas de la aplicación (?vista=...). Cada método comprueba permisos, prepara los datos
 * y los pasa a su plantilla. Los formularios se envían a la clase Acciones.
 */
class Pantallas {

	private Usuario $usuario;

	public function __construct( Usuario $usuario ) {
		$this->usuario = $usuario;
	}

	/** Entrada: toda la parte pública del sitio es la aplicación. */
	public function atender(): void {
		// Sin sesión: directos a Keycloak (si el plugin OpenID Connect está activo).
		if ( ! is_user_logged_in() ) {
			$url = shortcode_exists( 'openid_connect_generic_auth_url' ) ? do_shortcode( '[openid_connect_generic_auth_url]' ) : '';
			if ( $url && 0 === strpos( $url, 'http' ) ) {
				wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- URL del proveedor de identidad configurado.
				exit;
			}
			// Sin el plugin OpenID Connect no se manda a nadie al login local (su URL es secreta).
			Pagina::error( 503, 'Inicio de sesión no disponible', 'El inicio de sesión corporativo no está disponible en este momento. Inténtalo más tarde.' );
		}
		if ( ! $this->usuario->tiene_acceso() && ! current_user_can( 'manage_options' ) ) {
			Acceso::denegar( 'sin_perfil' );
		}

		$vista = Pagina::get( 'vista' );
		if ( '' === $vista ) {
			$vista = $this->usuario->es_documental() ? 'documentos' : 'acceso';
		}
		$vistas = array( 'documentos', 'documento', 'subir', 'usuarios', 'registro', 'acceso' );
		if ( ! in_array( $vista, $vistas, true ) ) {
			Pagina::error( 404, 'Página no encontrada', 'La página que buscas no existe.' );
		}
		$this->$vista();
		exit;
	}

	/** Listado de documentos con filtros. */
	public function documentos(): void {
		$this->exigir( 'listar' );
		$filtros = array(
			'ambito' => Pagina::get( 'ambito' ),
			'tipo'   => Pagina::get( 'tipo' ),
			'buscar' => Pagina::get( 'buscar', 'texto' ),
		);
		Pagina::mostrar( 'documentos', 'Documentos', 'documentos', array(
			'filtros'    => $filtros,
			'documentos' => Documento::listar( $filtros, $this->usuario->ambitos_efectivos() ),
			'ambitos'    => $this->usuario->ambitos_efectivos(),
			'usuario'    => $this->usuario,
		) );
	}

	/** Ficha de un documento: revisiones, historial y acciones según el perfil. */
	public function documento(): void {
		$documento = Documento::buscar( Pagina::get( 'id', 'numero' ) );
		if ( ! $documento ) {
			Pagina::error( 404, 'Documento no encontrado', 'El documento no existe o ha sido eliminado.' );
		}
		$this->exigir( 'ver', $documento->id );
		if ( ! $this->usuario->puede_en( 'ver', $documento->ambito ) ) {
			Acceso::denegar( 'fuera_de_ambito', $documento->id );
		}
		Pagina::mostrar( 'documento', $documento->titulo, 'documentos', array(
			'documento'  => $documento,
			'revisiones' => $documento->revisiones(),
			'vigente'    => $documento->revision_vigente(),
			'historial'  => Registro::de_documento( $documento->id ),
			'usuario'    => $this->usuario,
		) );
	}

	/** Formulario de subida. */
	public function subir(): void {
		$this->exigir( 'subir' );
		Pagina::mostrar( 'subir', 'Subir documento', 'subir', array(
			'usuario' => $this->usuario,
			'ambitos' => $this->usuario->ambitos_efectivos(),
		) );
	}

	/** Usuarios y sus permisos (Responsable de Calidad). */
	public function usuarios(): void {
		$this->exigir( 'gestionar_usuarios' );
		$editar_id = Pagina::get( 'editar', 'numero' );
		Pagina::mostrar( 'usuarios', 'Usuarios', 'usuarios', array(
			'editar_id' => $editar_id,
			'editado'   => $editar_id ? Usuario::buscar( $editar_id ) : null,
			'usuarios'  => Usuario::todos(),
			'usuario'   => $this->usuario,
		) );
	}

	/** Registro global de actividad (Responsable de Calidad). */
	public function registro(): void {
		if ( ! $this->usuario->puede( 'gestionar_usuarios' ) ) {
			Acceso::denegar( 'registro' );
		}
		$operacion = Pagina::get( 'operacion' );
		Pagina::mostrar( 'registro', 'Registro', 'registro', array(
			'operacion'   => $operacion,
			'operaciones' => Registro::operaciones(),
			'eventos'     => Registro::ultimos( $operacion ),
		) );
	}

	/** Mi acceso: perfil, perfil máximo y última conexión. */
	public function acceso(): void {
		Pagina::mostrar( 'acceso', 'Mi acceso', 'acceso', array( 'usuario' => $this->usuario ) );
	}

	/** Corta la petición con un 403 si el usuario no puede hacer la acción. */
	private function exigir( string $accion, ?int $documento_id = null ): void {
		if ( ! $this->usuario->puede( $accion ) ) {
			Acceso::denegar( $accion, $documento_id );
		}
	}
}
