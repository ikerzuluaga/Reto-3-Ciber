<?php
use Villacorrupta\QualityHub\Perfiles;

/** Reglas de perfiles y permisos: la matriz completa y el "techo" que llega de Keycloak. */
class PerfilesTest extends Prueba {

	const ACCIONES = array( 'listar', 'ver', 'descargar', 'subir', 'revisar', 'eliminar', 'gestionar_usuarios' );

	/** Qué puede hacer cada perfil (lo que dice la especificación). */
	const ESPERADO = array(
		'usuario'             => array( 'listar', 'ver', 'descargar' ),
		'responsable'         => array( 'listar', 'ver', 'descargar', 'subir', 'revisar' ),
		'responsable_calidad' => array( 'listar', 'ver', 'descargar', 'subir', 'revisar', 'eliminar', 'gestionar_usuarios' ),
		'admin_tecnico'       => array(),  // Administra la plataforma, no ve documentos.
		''                    => array(),  // Sin perfil: denegación por defecto.
	);

	public function test_matriz_completa_de_permisos(): void {
		foreach ( self::ESPERADO as $perfil => $permitidas ) {
			foreach ( self::ACCIONES as $accion ) {
				$this->igual( in_array( $accion, $permitidas, true ), Perfiles::permite( $perfil, $accion ), "perfil '$perfil' acción '$accion'" );
			}
		}
	}

	public function test_acciones_desconocidas_o_perfiles_inventados_se_deniegan(): void {
		$this->igual( false, Perfiles::permite( 'responsable_calidad', 'borrar_todo' ), 'acción inventada' );
		$this->igual( false, Perfiles::permite( 'superadmin', 'ver' ), 'perfil inventado' );
	}

	public function test_techo_desde_roles_gana_el_de_mas_privilegio(): void {
		$this->igual( 'responsable_calidad', Perfiles::techo_desde_roles( array( 'usuario', 'responsable_calidad', 'responsable' ) ), 'varios roles' );
		$this->igual( 'responsable', Perfiles::techo_desde_roles( array( 'responsable', 'admin_tecnico' ) ), 'documental antes que admin técnico' );
		$this->igual( 'admin_tecnico', Perfiles::techo_desde_roles( array( 'admin_tecnico' ) ), 'solo admin técnico' );
	}

	public function test_sin_roles_de_qualityhub_no_hay_techo(): void {
		$this->igual( '', Perfiles::techo_desde_roles( array() ), 'sin roles' );
		$this->igual( '', Perfiles::techo_desde_roles( array( 'gestion', 'consulta', 'offline_access' ) ), 'roles de otra aplicación' );
		$this->igual( '', Perfiles::techo_desde_roles( 'responsable' ), 'dato que no es una lista' );
		$this->igual( '', Perfiles::techo_desde_roles( null ), 'dato vacío' );
	}

	public function test_el_perfil_nunca_supera_el_techo(): void {
		$this->igual( 'usuario', Perfiles::limitar( 'responsable_calidad', 'usuario' ), 'por encima del techo se recorta' );
		$this->igual( 'responsable', Perfiles::limitar( 'responsable_calidad', 'responsable' ), 'recorte a responsable' );
		$this->igual( 'usuario', Perfiles::limitar( 'usuario', 'responsable_calidad' ), 'por debajo del techo se respeta' );
		$this->igual( 'responsable', Perfiles::limitar( 'inventado', 'responsable' ), 'perfil inventado pasa a ser el techo' );
		$this->igual( '', Perfiles::limitar( 'responsable_calidad', '' ), 'sin techo no hay perfil' );
		$this->igual( 'admin_tecnico', Perfiles::limitar( 'usuario', 'admin_tecnico' ), 'el admin técnico no se mezcla con perfiles documentales' );
		$this->igual( 'usuario', Perfiles::limitar( 'admin_tecnico', 'usuario' ), 'no se puede escalar a admin técnico desde la app' );
	}

	public function test_perfiles_asignables_hasta_el_techo(): void {
		$this->igual( array( 'usuario' ), Perfiles::asignables( 'usuario' ), 'techo usuario' );
		$this->igual( array( 'usuario', 'responsable' ), Perfiles::asignables( 'responsable' ), 'techo responsable' );
		$this->igual( array( 'usuario', 'responsable', 'responsable_calidad' ), Perfiles::asignables( 'responsable_calidad' ), 'techo responsable de calidad' );
		$this->igual( array(), Perfiles::asignables( 'admin_tecnico' ), 'al admin técnico no se le asignan perfiles documentales' );
		$this->igual( array(), Perfiles::asignables( '' ), 'sin techo' );
	}
}
