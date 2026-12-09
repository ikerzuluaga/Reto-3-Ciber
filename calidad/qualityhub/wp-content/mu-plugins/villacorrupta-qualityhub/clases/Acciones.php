<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Acciones de la aplicación (admin-post.php?action=qhd_...): subir, revisar, eliminar,
 * descargar y cambiar permisos. Todas siguen el mismo orden:
 *   1. comprobar el nonce (protección CSRF),
 *   2. comprobar el permiso,
 *   3. validar los datos,
 *   4. hacer el cambio, apuntarlo en el registro y volver a la pantalla con un mensaje.
 */
class Acciones {

	private Usuario $usuario;

	public function __construct( Usuario $usuario ) {
		$this->usuario = $usuario;
	}

	/** Subir un documento nuevo. */
	public function subir(): void {
		check_admin_referer( 'qhd_subir' );
		$this->exigir( 'subir' );

		$titulo      = $this->post_texto( 'titulo' );
		$tipo        = $this->post_clave( 'tipo' );
		$responsable = $this->post_texto( 'responsable' );
		$ambito      = $this->post_clave( 'ambito' );
		if ( ! Documento::datos_validos( $titulo, $tipo, $responsable, $ambito ) ) {
			Pagina::volver( 'subir', 'datos' );
		}
		if ( ! $this->usuario->puede_en( 'subir', $ambito ) ) {
			Acceso::denegar( 'fuera_de_ambito' );
		}

		$fichero = Fichero::desde_subida( $_FILES['fichero'] ?? null ); // phpcs:ignore -- se valida en Fichero.
		if ( ! $fichero->valido() ) {
			Registro::apuntar( 'subida_rechazada', null, $fichero->error . ': ' . $fichero->nombre );
			Pagina::volver( 'subir', $fichero->error );
		}

		$documento = Documento::crear( $titulo, $tipo, $responsable, $ambito, $this->usuario->id, $fichero );
		if ( ! $documento ) {
			Pagina::volver( 'subir', 'almacen' );
		}
		Registro::apuntar( 'subida', $documento->id, $titulo . ' (rev. 1, ' . $fichero->extension . ')' );
		Pagina::volver( 'documento', 'subido', array( 'id' => $documento->id ) );
	}

	/** Subir una nueva revisión de un documento existente. */
	public function revisar(): void {
		$id = $this->post_numero( 'id' );
		check_admin_referer( 'qhd_revisar_' . $id );
		$documento = $this->documento_o_volver( $id );
		$this->exigir_en( 'revisar', $documento );

		$fichero = Fichero::desde_subida( $_FILES['fichero'] ?? null ); // phpcs:ignore -- se valida en Fichero.
		if ( ! $fichero->valido() ) {
			Registro::apuntar( 'subida_rechazada', $id, $fichero->error );
			Pagina::volver( 'documento', $fichero->error, array( 'id' => $id ) );
		}
		$revision = $documento->anadir_revision( $fichero );
		if ( ! $revision ) {
			Pagina::volver( 'documento', 'almacen', array( 'id' => $id ) );
		}
		Registro::apuntar( 'revision', $id, $documento->titulo . ' (rev. ' . $revision->numero . ', ' . $fichero->extension . ')' );
		Pagina::volver( 'documento', 'revisado', array( 'id' => $id ) );
	}

	/** Eliminar un documento con todas sus revisiones (solo Responsable de Calidad). */
	public function eliminar(): void {
		$id = $this->post_numero( 'id' );
		check_admin_referer( 'qhd_eliminar_' . $id );
		$documento = $this->documento_o_volver( $id );
		$this->exigir_en( 'eliminar', $documento );
		if ( empty( $_POST['confirmar'] ) ) {
			Pagina::volver( 'documento', 'confirmar', array( 'id' => $id ) );
		}
		$documento->eliminar();
		Registro::apuntar( 'eliminacion', $id, $documento->titulo . ' (' . $documento->nombre_ambito() . ')' );
		Pagina::volver( 'documentos', 'eliminado' );
	}

	/** Descarga protegida: comprueba permisos y envía el fichero desde el almacén privado. */
	public function descargar(): void {
		$rev_id = isset( $_GET['rev'] ) ? absint( $_GET['rev'] ) : 0;
		check_admin_referer( 'qhd_descargar_' . $rev_id );
		$revision  = Revision::buscar( $rev_id );
		$documento = $revision ? Documento::buscar( $revision->documento_id ) : null;
		if ( ! $documento ) {
			Acceso::denegar( 'descargar_inexistente' );
		}
		$this->exigir_en( 'descargar', $documento );
		$ruta = $revision->ruta();
		if ( ! $ruta || ! is_readable( $ruta ) ) {
			Pagina::volver( 'documento', 'almacen', array( 'id' => $documento->id ) );
		}
		Registro::apuntar( 'descarga', $documento->id, $documento->titulo . ' (rev. ' . $revision->numero . ')' );

		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . QHD_FORMATOS[ $revision->extension ][0] );
		header( 'Content-Disposition: attachment; filename="' . $revision->nombre_descarga( $documento ) . '"' );
		header( 'Content-Length: ' . filesize( $ruta ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: no-store, private' );
		readfile( $ruta );
		exit;
	}

	/**
	 * Cambiar perfil, ámbitos y acceso de un usuario. Nunca por encima de su techo, nunca los
	 * propios y nunca los de un Administrador técnico. Se apunta el antes y el después.
	 */
	public function permisos(): void {
		$uid = $this->post_numero( 'user_id' );
		check_admin_referer( 'qhd_permisos_' . $uid );
		$this->exigir( 'gestionar_usuarios' );

		$editado = Usuario::buscar( $uid );
		if ( ! $editado || ! $editado->editable_por( $this->usuario ) ) {
			Acceso::denegar( $uid === $this->usuario->id ? 'autoedicion' : 'usuario_no_editable' );
		}
		$perfil = $this->post_clave( 'perfil' );
		if ( ! in_array( $perfil, Perfiles::asignables( $editado->techo ), true ) ) {
			Pagina::volver( 'usuarios', 'datos', array( 'editar' => $uid ) );
		}

		$antes = $editado->resumen_permisos();
		$ambitos = isset( $_POST['ambitos'] ) && is_array( $_POST['ambitos'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['ambitos'] ) ) : array();
		$editado->guardar_permisos( $perfil, ! empty( $_POST['activo'] ), $ambitos );
		Registro::apuntar( 'permisos', null, ( $editado->login ? $editado->login : $uid ) . ': ' . $antes . ' -> ' . $editado->resumen_permisos() );
		Pagina::volver( 'usuarios', 'permisos' );
	}

	/**
	 * Cerrar sesión. Formulario POST con nonce desde la cabecera.
	 *
	 * No se usa wp_logout_url(): esa dirección pasa por wp-login.php y el plugin WPS Hide Login
	 * la reescribe con la URL oculta del login, que quedaría a la vista de todos los usuarios.
	 * Aquí se cierra la sesión de WordPress y se pide al plugin OpenID Connect (filtro
	 * logout_redirect) la dirección de cierre de sesión de Keycloak, para terminar también el SSO.
	 */
	public function salir(): void {
		check_admin_referer( 'qhd_salir' );
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			Registro::apuntar( 'cierre_sesion' );
		}
		wp_logout();
		$destino = apply_filters( 'logout_redirect', home_url( '/' ), home_url( '/' ), $user );
		wp_safe_redirect( $destino ? $destino : home_url( '/' ) );
		exit;
	}

	/* ---------- Ayudas ---------- */

	private function exigir( string $accion, ?int $documento_id = null ): void {
		if ( ! $this->usuario->puede( $accion ) ) {
			Acceso::denegar( $accion, $documento_id );
		}
	}

	/** Igual que exigir(), pero además el documento tiene que ser de un ámbito del usuario. */
	private function exigir_en( string $accion, Documento $documento ): void {
		$this->exigir( $accion, $documento->id );
		if ( ! $this->usuario->puede_en( $accion, $documento->ambito ) ) {
			Acceso::denegar( 'fuera_de_ambito', $documento->id );
		}
	}

	private function documento_o_volver( int $id ): Documento {
		$documento = Documento::buscar( $id );
		if ( ! $documento ) {
			Pagina::volver( 'documentos', 'no_encontrado' );
		}
		return $documento;
	}

	private function post_texto( string $campo ): string {
		return isset( $_POST[ $campo ] ) ? sanitize_text_field( wp_unslash( $_POST[ $campo ] ) ) : '';
	}

	private function post_clave( string $campo ): string {
		return isset( $_POST[ $campo ] ) ? sanitize_key( wp_unslash( $_POST[ $campo ] ) ) : '';
	}

	private function post_numero( string $campo ): int {
		return isset( $_POST[ $campo ] ) ? absint( $_POST[ $campo ] ) : 0;
	}
}
