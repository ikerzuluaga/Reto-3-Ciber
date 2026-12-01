<?php
use Villacorrupta\QualityHub\Usuario;

/** Perfil efectivo de un usuario y quién puede editar a quién. */
class UsuarioTest extends Prueba {

	private function usuario( int $id, string $techo, string $perfil, bool $activo = true, bool $ficha = true ): Usuario {
		$u              = new Usuario( $id );
		$u->techo       = $techo;
		$u->perfil      = $perfil;
		$u->activo      = $activo;
		$u->tiene_ficha = $ficha;
		return $u;
	}

	public function test_perfil_efectivo_y_permisos(): void {
		$u = $this->usuario( 2, 'responsable', 'responsable' );
		$this->igual( 'responsable', $u->perfil_efectivo(), 'perfil' );
		$this->cierto( $u->puede( 'subir' ) && ! $u->puede( 'eliminar' ), 'el responsable sube pero no elimina' );
		$this->cierto( $u->tiene_acceso() && $u->es_documental(), 'tiene acceso documental' );
	}

	public function test_acceso_retirado_en_la_app(): void {
		$u = $this->usuario( 2, 'responsable_calidad', 'responsable_calidad', false );
		$this->igual( '', $u->perfil_efectivo(), 'sin perfil' );
		$this->cierto( ! $u->puede( 'listar' ) && ! $u->tiene_acceso(), 'no puede nada aunque Keycloak le dé rol' );
	}

	public function test_sin_ficha_o_sin_techo_no_hay_acceso(): void {
		$this->cierto( ! ( new Usuario( 0 ) )->puede( 'ver' ), 'usuario sin ficha' );
		$this->cierto( ! $this->usuario( 3, '', 'responsable_calidad' )->puede( 'ver' ), 'ficha sin techo (rol quitado en Keycloak)' );
	}

	public function test_perfil_manipulado_en_la_base_de_datos_se_recorta(): void {
		$u = $this->usuario( 4, 'usuario', 'responsable_calidad' );
		$this->igual( 'usuario', $u->perfil_efectivo(), 'perfil guardado por encima del techo' );
		$this->cierto( ! $u->puede( 'eliminar' ) && ! $u->puede( 'gestionar_usuarios' ), 'no consigue permisos extra' );
	}

	public function test_admin_tecnico_no_ve_documentos(): void {
		$u = $this->usuario( 5, 'admin_tecnico', 'admin_tecnico' );
		$this->cierto( $u->tiene_acceso() && ! $u->es_documental() && ! $u->puede( 'listar' ), 'acceso a la app, pero no a documentos' );
	}

	public function test_quien_puede_editar_a_quien(): void {
		$editor = $this->usuario( 1, 'responsable_calidad', 'responsable_calidad' );
		$this->cierto( $this->usuario( 2, 'usuario', 'usuario' )->editable_por( $editor ), 'puede editar a otro usuario documental' );
		$this->cierto( ! $editor->editable_por( $editor ), 'nadie edita sus propios permisos' );
		$this->cierto( ! $this->usuario( 5, 'admin_tecnico', 'admin_tecnico' )->editable_por( $editor ), 'el admin técnico se gestiona en Keycloak' );
		$this->cierto( ! $this->usuario( 6, '', '' )->editable_por( $editor ), 'usuario sin techo no se edita' );
		$this->cierto( ! ( new Usuario( 7 ) )->editable_por( $editor ), 'usuario sin ficha no se edita' );
	}
}
