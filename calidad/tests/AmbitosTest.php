<?php
use Villacorrupta\QualityHub\Perfiles;
use Villacorrupta\QualityHub\Usuario;

/**
 * Ámbitos de acceso: el Responsable solo modifica (y el Usuario solo consulta) documentos de los
 * ámbitos que le asigna el Responsable de Calidad. El Responsable de Calidad trabaja con todos.
 */
class AmbitosTest extends Prueba {

	private function usuario( string $perfil, array $ambitos, bool $activo = true ): Usuario {
		$u              = new Usuario( 10 );
		$u->techo       = $perfil;
		$u->perfil      = $perfil;
		$u->ambitos     = $ambitos;
		$u->activo      = $activo;
		$u->tiene_ficha = true;
		return $u;
	}

	public function test_la_lista_de_ambitos_se_limpia(): void {
		$this->igual( array( 'calidad', 'administracion' ), Perfiles::normalizar_ambitos( 'administracion,calidad,calidad' ), 'texto de la base de datos, sin repetir y en orden' );
		$this->igual( array( 'financiera' ), Perfiles::normalizar_ambitos( array( 'financiera', 'inventado', '' ) ), 'ámbitos inventados fuera' );
		$this->igual( array(), Perfiles::normalizar_ambitos( '' ), 'sin ámbitos' );
		$this->igual( array(), Perfiles::normalizar_ambitos( null ), 'dato vacío' );
	}

	public function test_ambitos_segun_el_perfil(): void {
		$todos = array_keys( QHD_AMBITOS );
		$this->igual( $todos, Perfiles::ambitos_de( 'responsable_calidad', array() ), 'el Responsable de Calidad trabaja con todos' );
		$this->igual( array( 'calidad' ), Perfiles::ambitos_de( 'responsable', array( 'calidad' ) ), 'el Responsable, solo los asignados' );
		$this->igual( array( 'calidad' ), Perfiles::ambitos_de( 'usuario', array( 'calidad' ) ), 'el Usuario, solo los asignados' );
		$this->igual( array(), Perfiles::ambitos_de( 'admin_tecnico', $todos ), 'el Administrador técnico no tiene ámbitos documentales' );
		$this->igual( array(), Perfiles::ambitos_de( '', $todos ), 'sin perfil no hay ámbitos' );
	}

	public function test_el_responsable_solo_modifica_documentos_de_su_ambito(): void {
		$u = $this->usuario( 'responsable', array( 'calidad' ) );
		$this->cierto( $u->puede_en( 'revisar', 'calidad' ) && $u->puede_en( 'subir', 'calidad' ), 'revisa y sube en Calidad' );
		$this->cierto( ! $u->puede_en( 'revisar', 'financiera' ) && ! $u->puede_en( 'subir', 'financiera' ), 'no revisa ni sube en Financiera' );
		$this->cierto( ! $u->puede_en( 'ver', 'administracion' ) && ! $u->puede_en( 'descargar', 'administracion' ), 'no ve ni descarga fuera de su ámbito' );
		$this->cierto( ! $u->puede_en( 'eliminar', 'calidad' ), 'en su ámbito tampoco elimina' );
	}

	public function test_el_usuario_solo_consulta_documentos_autorizados(): void {
		$u = $this->usuario( 'usuario', array( 'calidad' ) );
		$this->cierto( $u->puede_en( 'ver', 'calidad' ) && $u->puede_en( 'descargar', 'calidad' ), 'consulta Calidad' );
		$this->cierto( ! $u->puede_en( 'ver', 'financiera' ), 'no consulta Financiera' );
		$this->cierto( ! $u->puede_en( 'revisar', 'calidad' ), 'en su ámbito tampoco revisa' );
	}

	public function test_el_responsable_de_calidad_gestiona_todos_los_ambitos(): void {
		$u = $this->usuario( 'responsable_calidad', array() );
		foreach ( array_keys( QHD_AMBITOS ) as $ambito ) {
			$this->cierto( $u->puede_en( 'revisar', $ambito ) && $u->puede_en( 'eliminar', $ambito ), "gestiona $ambito sin tenerlo asignado" );
		}
	}

	public function test_sin_ambitos_o_sin_acceso_no_hay_documentos(): void {
		$this->cierto( ! $this->usuario( 'responsable', array() )->puede_en( 'ver', 'calidad' ), 'sin ámbitos asignados no ve nada' );
		$this->cierto( ! $this->usuario( 'responsable', array( 'calidad' ), false )->puede_en( 'ver', 'calidad' ), 'con el acceso retirado, tampoco' );
		$this->cierto( ! $this->usuario( 'admin_tecnico', array( 'calidad' ) )->puede_en( 'ver', 'calidad' ), 'el Administrador técnico no ve documentos aunque tenga ámbitos' );
		$this->cierto( ! $this->usuario( 'responsable', array( 'inventado' ) )->puede_en( 'ver', 'inventado' ), 'un ámbito inventado no da acceso' );
	}

	public function test_si_le_bajan_el_perfil_pierde_lo_que_no_le_toca(): void {
		$u        = $this->usuario( 'responsable', array( 'calidad' ) );
		$u->techo = 'usuario'; // La organización le baja el perfil máximo en Keycloak.
		$this->cierto( $u->puede_en( 'ver', 'calidad' ) && ! $u->puede_en( 'revisar', 'calidad' ), 'conserva la consulta de su ámbito, pero ya no revisa' );
	}

	public function test_texto_de_ambitos_en_la_lista_de_usuarios(): void {
		$this->igual( 'Todos', $this->usuario( 'responsable_calidad', array() )->texto_ambitos(), 'Responsable de Calidad' );
		$this->igual( 'Calidad, Financiera', $this->usuario( 'responsable', array( 'financiera', 'calidad' ) )->texto_ambitos(), 'Responsable con dos ámbitos' );
		$this->igual( 'Ninguno', $this->usuario( 'usuario', array() )->texto_ambitos(), 'Usuario sin ámbitos' );
		$this->igual( '—', $this->usuario( 'admin_tecnico', array() )->texto_ambitos(), 'Administrador técnico' );
	}

	public function test_las_acciones_y_pantallas_comprueban_el_ambito_en_el_servidor(): void {
		// Si alguien quita la comprobación del ámbito de una acción, esta prueba falla.
		$acciones  = file_get_contents( QHD_DIR . 'clases/Acciones.php' );
		$pantallas = file_get_contents( QHD_DIR . 'clases/Pantallas.php' );
		foreach ( array( 'revisar', 'eliminar', 'descargar' ) as $accion ) {
			$this->cierto( false !== strpos( $acciones, "exigir_en( '$accion'" ), "la acción $accion comprueba el ámbito del documento" );
		}
		$this->cierto( false !== strpos( $acciones, "puede_en( 'subir', \$ambito )" ), 'la subida comprueba el ámbito elegido' );
		$this->cierto( false !== strpos( $pantallas, "puede_en( 'ver', \$documento->ambito )" ), 'la ficha comprueba el ámbito del documento' );
		$this->cierto( false !== strpos( $pantallas, 'Documento::listar( $filtros, $this->usuario->ambitos_efectivos() )' ), 'el listado se limita a los ámbitos del usuario' );
	}

	public function test_el_listado_solo_pide_documentos_de_sus_ambitos(): void {
		// Base de datos simulada: guarda la consulta que se habría lanzado.
		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' );
		}
		$GLOBALS['wpdb'] = new class() {
			public string $prefix = 'qh_';
			public array $consultas = array();
			public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
			public function prepare( $sql, $args ) { return vsprintf( str_replace( '%s', "'%s'", $sql ), $args ); }
			public function get_results( $sql ) { $this->consultas[] = $sql; return array(); }
		};
		\Villacorrupta\QualityHub\Documento::listar( array(), array( 'financiera', 'calidad' ) );
		$sql = end( $GLOBALS['wpdb']->consultas );
		$this->cierto( false !== strpos( $sql, "d.ambito IN ('calidad','financiera')" ), 'la consulta filtra por sus ámbitos' );

		$antes = count( $GLOBALS['wpdb']->consultas );
		$this->igual( array(), \Villacorrupta\QualityHub\Documento::listar( array(), array() ), 'sin ámbitos, lista vacía' );
		$this->igual( $antes, count( $GLOBALS['wpdb']->consultas ), 'sin ámbitos ni siquiera se consulta la base de datos' );

		\Villacorrupta\QualityHub\Documento::listar( array( 'ambito' => 'administracion' ), array( 'calidad' ) );
		$sql = end( $GLOBALS['wpdb']->consultas );
		$this->cierto( false !== strpos( $sql, "d.ambito IN ('calidad')" ) && false !== strpos( $sql, "d.ambito = 'administracion'" ), 'filtrar por otro ámbito no amplía el acceso: se cumplen las dos condiciones' );
		unset( $GLOBALS['wpdb'] );
	}
}
