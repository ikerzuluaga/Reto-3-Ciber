<?php
/**
 * Análisis de la estructura del código: reglas de seguridad que deben cumplir todos los
 * ficheros del plugin. Si alguien añade un fichero que se las salta, la CI lo detecta.
 */
class EstructuraTest extends Prueba {

	private function ficheros_php(): array {
		$base     = dirname( QHD_DIR ); // mu-plugins
		$ficheros = array( $base . '/villacorrupta-qualityhub.php' );
		$iter     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( QHD_DIR, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iter as $f ) {
			if ( 'php' === $f->getExtension() ) {
				$ficheros[] = $f->getPathname();
			}
		}
		return $ficheros;
	}

	private function relativo( string $ruta ): string {
		return str_replace( dirname( QHD_DIR ) . '/', '', $ruta );
	}

	public function test_ningun_fichero_se_puede_ejecutar_abriendolo_directamente(): void {
		foreach ( $this->ficheros_php() as $f ) {
			$this->cierto( (bool) preg_match( "/defined\(\s*'ABSPATH'\s*\)/", file_get_contents( $f ) ), $this->relativo( $f ) . ' comprueba ABSPATH' );
		}
	}

	public function test_cada_clase_esta_en_su_fichero_y_en_el_espacio_de_nombres(): void {
		foreach ( glob( QHD_DIR . 'clases/*.php' ) as $f ) {
			$codigo = file_get_contents( $f );
			$nombre = basename( $f, '.php' );
			$this->cierto( false !== strpos( $codigo, 'namespace Villacorrupta\\QualityHub;' ), "$nombre usa el espacio de nombres" );
			$this->cierto( (bool) preg_match( '/^(abstract |final )?(class|interface) ' . $nombre . '\b/m', $codigo ), "$nombre.php define $nombre" );
		}
	}

	public function test_las_plantillas_no_leen_la_peticion_ni_tocan_la_base_de_datos(): void {
		foreach ( glob( QHD_DIR . 'plantillas/*.php' ) as $f ) {
			$codigo = file_get_contents( $f );
			$this->cierto( ! preg_match( '/\$_(GET|POST|REQUEST|FILES|COOKIE)/', $codigo ), basename( $f ) . ' no lee $_GET/$_POST (la entrada se valida en las clases)' );
			$this->cierto( ! preg_match( '/\$wpdb/', $codigo ), basename( $f ) . ' no hace consultas' );
		}
	}

	public function test_no_se_usan_funciones_peligrosas(): void {
		$peligrosas = '/\b(eval|assert|exec|shell_exec|system|passthru|popen|proc_open|unserialize|create_function)\s*\(/';
		foreach ( $this->ficheros_php() as $f ) {
			$this->cierto( ! preg_match( $peligrosas, file_get_contents( $f ), $m ), $this->relativo( $f ) . ' sin funciones peligrosas' . ( $m ? ' (usa ' . $m[1] . ')' : '' ) );
		}
	}

	public function test_las_consultas_con_variables_usan_prepare(): void {
		// Una consulta que mete una variable del usuario sin $wpdb->prepare() sería inyección SQL.
		foreach ( glob( QHD_DIR . 'clases/*.php' ) as $f ) {
			foreach ( file( $f ) as $n => $linea ) {
				if ( preg_match( '/\$wpdb->(get_row|get_results|get_var|get_col|query)\(\s*([\'"])/', $linea ) && preg_match( '/\$(id|titulo|operacion|filtros|documento_id)\b/', $linea ) ) {
					$this->cierto( false !== strpos( $linea, 'prepare(' ), basename( $f ) . ':' . ( $n + 1 ) . ' usa prepare()' );
				}
			}
		}
	}

	public function test_no_se_usa_la_url_del_login_local(): void {
		// WPS Hide Login reescribe las URL de wp-login.php con la ruta secreta del login local:
		// si el plugin las pintara (p. ej. en "Cerrar sesión"), la ruta quedaría a la vista de todos.
		foreach ( $this->ficheros_php() as $f ) {
			$codigo = preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', file_get_contents( $f ) ); // sin comentarios
			$this->cierto( ! preg_match( '/\b(wp_logout_url|wp_login_url|wp_lostpassword_url|wp_registration_url|auth_redirect)\s*\(/', $codigo, $m ), $this->relativo( $f ) . ' no usa la URL del login local' . ( $m ? ' (usa ' . $m[1] . ')' : '' ) );
		}
	}

	public function test_la_hoja_de_estilos_no_tiene_estilos_en_linea_en_las_plantillas(): void {
		// La CSP solo autoriza la hoja de estilos por su huella: un style="" no se aplicaría.
		foreach ( glob( QHD_DIR . 'plantillas/*.php' ) as $f ) {
			$this->cierto( ! preg_match( '/\sstyle\s*=/', file_get_contents( $f ) ), basename( $f ) . ' sin atributos style' );
			$this->cierto( ! preg_match( '/<script/i', file_get_contents( $f ) ), basename( $f ) . ' sin JavaScript' );
		}
	}
}
