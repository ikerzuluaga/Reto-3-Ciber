<?php
use Villacorrupta\QualityHub\Almacen;

/** El almacén solo admite los nombres aleatorios que genera el propio plugin. */
class AlmacenTest extends Prueba {

	public function test_acepta_nombres_generados_por_el_plugin(): void {
		$nombre = bin2hex( random_bytes( 16 ) ) . '.pdf';
		$this->igual( rtrim( QHD_ALMACEN, '/' ) . '/' . $nombre, Almacen::ruta( $nombre ), 'nombre PDF generado' );
		foreach ( array( 'docx', 'xlsx', 'odt', 'ods' ) as $ext ) {
			$this->cierto( null !== Almacen::ruta( str_repeat( 'a', 32 ) . '.' . $ext ), "nombre $ext generado" );
		}
	}

	public function test_rechaza_recorrido_de_directorios_y_otros_nombres(): void {
		$malos = array(
			'../../etc/passwd',
			'../' . str_repeat( 'a', 32 ) . '.pdf',
			str_repeat( 'a', 32 ) . '.php',
			str_repeat( 'a', 32 ) . '.pdf.php',
			str_repeat( 'a', 32 ) . '.xlsm',
			str_repeat( 'a', 32 ) . '.docm',
			str_repeat( 'A', 32 ) . '.pdf',
			str_repeat( 'a', 31 ) . '.pdf',
			str_repeat( 'g', 32 ) . '.pdf',
			'informe.pdf',
			str_repeat( 'a', 32 ) . ".pdf\n",
			'',
		);
		foreach ( $malos as $nombre ) {
			$this->igual( null, Almacen::ruta( $nombre ), 'nombre ' . json_encode( $nombre ) );
		}
	}

	public function test_comprueba_el_almacen(): void {
		if ( is_dir( QHD_ALMACEN ) ) {
			rmdir( QHD_ALMACEN );
		}
		$this->igual( 1, count( Almacen::problemas() ), 'avisa si el almacén no existe' );
		mkdir( QHD_ALMACEN, 0750 );
		$this->igual( array(), Almacen::problemas(), 'almacén correcto: existe, se puede escribir y está fuera de la web' );
		rmdir( QHD_ALMACEN );
	}
}
