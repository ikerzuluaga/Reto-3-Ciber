<?php
use Villacorrupta\QualityHub\Fichero;
use Villacorrupta\QualityHub\Validador;
use Villacorrupta\QualityHub\ValidadorDocx;
use Villacorrupta\QualityHub\ValidadorPdf;

/**
 * Validación de ficheros subidos. Los ficheros de prueba (buenos y maliciosos) se generan
 * en una carpeta temporal al ejecutar la prueba: en el repositorio no se guarda ninguno.
 */
class FicheroTest extends Prueba {

	private string $dir;

	public function preparar(): void {
		$this->dir = sys_get_temp_dir() . '/qh-pruebas-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir );
	}

	public function limpiar(): void {
		array_map( 'unlink', glob( $this->dir . '/*' ) );
		rmdir( $this->dir );
	}

	/* ---------- Generadores ---------- */

	private function fichero( string $nombre, string $contenido ): string {
		file_put_contents( $this->dir . '/' . $nombre, $contenido );
		return $this->dir . '/' . $nombre;
	}

	private function pdf( string $extra = '' ): string {
		return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R $extra >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
	}

	/** DOCX mínimo; $extra = entradas adicionales del zip (nombre => contenido). */
	private function docx( string $nombre, array $extra = array(), bool $es_word = true ): string {
		$ruta = $this->dir . '/' . $nombre;
		$zip  = new ZipArchive();
		$zip->open( $ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		$tipo = $es_word ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml' : 'application/xml';
		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="' . $tipo . '"/></Types>' );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>' );
		if ( $es_word ) {
			$zip->addFromString( 'word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Prueba</w:t></w:r></w:p></w:body></w:document>' );
		}
		foreach ( $extra as $entrada => $contenido ) {
			$zip->addFromString( $entrada, $contenido );
		}
		$zip->close();
		return $ruta;
	}

	private function error_de( string $ruta, ?string $nombre = null ): string {
		return Fichero::desde_disco( $ruta, $nombre ?? basename( $ruta ) )->error;
	}

	/* ---------- Ficheros correctos ---------- */

	public function test_acepta_un_pdf_correcto(): void {
		$f = Fichero::desde_disco( $this->fichero( 'procedimiento.pdf', $this->pdf() ), 'procedimiento.pdf' );
		$this->igual( '', $f->error, 'error' );
		$this->cierto( $f->valido() && 'pdf' === $f->extension && 'application/pdf' === $f->mime && $f->tamano > 0, 'datos del fichero' );
		$this->cierto( ! $f->es_subida, 'desde disco se copia, no se mueve' );
	}

	public function test_acepta_un_docx_correcto(): void {
		$f = Fichero::desde_disco( $this->docx( 'instruccion.docx' ), 'instruccion.docx' );
		$this->igual( '', $f->error, 'error' );
		$this->igual( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $f->mime, 'MIME guardado' );
	}

	/* ---------- PDF maliciosos o dañados ---------- */

	public function test_rechaza_pdf_con_contenido_activo(): void {
		// Cada caso lleva UNA sola marca peligrosa, para comprobar que cada una se detecta por sí misma.
		$casos = array(
			'JavaScript (/JavaScript)'        => '/Names << /JavaScript 3 0 R >>',
			'JavaScript (/JS)'                => '/X << /JS (app.alert(1)) >>',
			'lanzar programas (/Launch)'      => '/X << /S /Launch /F (cmd.exe) >>',
			'acción al abrir (/OpenAction)'   => '/OpenAction 3 0 R',
			'acciones automáticas (/AA)'      => '/AA << >>',
			'fichero adjunto (/EmbeddedFile)' => '/X /EmbeddedFile',
			'multimedia (/RichMedia)'         => '/RichMedia << >>',
		);
		foreach ( $casos as $que => $extra ) {
			$this->igual( 'activo', $this->error_de( $this->fichero( 'malo.pdf', $this->pdf( $extra ) ) ), "PDF con $que" );
		}
	}

	public function test_rechaza_pdf_danado(): void {
		$this->igual( 'contenido', $this->error_de( $this->fichero( 'cortado.pdf', "%PDF-1.4\n1 0 obj\n<< >>\nendobj\n" ) ), 'PDF sin %%EOF' );
	}

	/* ---------- Ficheros disfrazados ---------- */

	public function test_rechaza_ficheros_disfrazados_de_pdf(): void {
		$this->igual( 'formato', $this->error_de( $this->fichero( 'texto.pdf', str_repeat( "Esto no es un PDF\n", 20 ) ) ), 'texto con extensión .pdf' );
		$this->igual( 'formato', $this->error_de( $this->fichero( 'programa.pdf', "MZ\x90\x00\x03\x00\x00\x00\x04\x00" . str_repeat( "\x00", 200 ) ) ), 'ejecutable de Windows renombrado' );
		$this->igual( 'formato', $this->error_de( $this->fichero( 'shell.php.pdf', "<?php system(\$_GET['c']); ?>\n" ) ), 'doble extensión con código PHP' );
	}

	public function test_rechaza_extensiones_no_permitidas(): void {
		foreach ( array( 'shell.php', 'macro.docm', 'informe.exe', 'pagina.html', 'imagen.svg', 'sin_extension' ) as $nombre ) {
			$this->igual( 'formato', $this->error_de( $this->fichero( $nombre, $this->pdf() ) ), $nombre );
		}
	}

	public function test_la_extension_se_toma_del_nombre_y_no_se_engana_con_mayusculas(): void {
		$this->igual( '', $this->error_de( $this->fichero( 'a.pdf', $this->pdf() ), 'INFORME.PDF' ), 'PDF en mayúsculas es válido' );
		$this->igual( 'formato', $this->error_de( $this->fichero( 'a.pdf', $this->pdf() ), 'informe.pdf.php' ), 'la última extensión manda' );
	}

	/* ---------- DOCX maliciosos o falsos ---------- */

	public function test_rechaza_docx_con_macros_u_objetos_incrustados(): void {
		$casos = array(
			'macros (vbaProject.bin)' => array( 'word/vbaProject.bin' => 'VBA' ),
			'objeto OLE incrustado'   => array( 'word/embeddings/oleObject1.bin' => 'OLE' ),
			'hoja de Excel incrustada' => array( 'word/embeddings/Hoja1.xlsx' => 'PK' ),
			'binario sin tipo'        => array( 'word/datos.bin' => 'BIN' ),
			'control ActiveX'         => array( 'word/activeX/activeX1.xml' => '<x/>' ),
			'script'                  => array( 'word/payload.js' => 'alert(1)' ),
			'ejecutable'              => array( 'word/media/setup.exe' => 'MZ' ),
		);
		foreach ( $casos as $que => $extra ) {
			$this->igual( 'activo', $this->error_de( $this->docx( 'malo.docx', $extra ) ), "DOCX con $que" );
		}
	}

	public function test_rechaza_zip_que_no_es_un_documento_word(): void {
		$this->igual( 'contenido', $this->error_de( $this->docx( 'falso.docx', array( 'datos.txt' => 'hola' ), false ) ), 'zip cualquiera renombrado a .docx' );
	}

	public function test_rechaza_bomba_zip(): void {
		// 60 MB de ceros comprimen a unos pocos KB: pasa el límite de subida, pero no el de descompresión.
		$this->igual( 'contenido', $this->error_de( $this->docx( 'bomba.docx', array( 'word/relleno.xml' => str_repeat( '0', 60 * 1024 * 1024 ) ) ) ), 'bomba zip' );
	}

	/* ---------- Tamaño y ausencia ---------- */

	public function test_rechaza_ficheros_vacios_o_demasiado_grandes(): void {
		$this->igual( 'tamano', $this->error_de( $this->fichero( 'vacio.pdf', '' ) ), 'fichero vacío' );
		$grande = $this->fichero( 'grande.pdf', $this->pdf() );
		$h      = fopen( $grande, 'r+' );
		ftruncate( $h, QHD_TAMANO_MAX + 1 );
		fclose( $h );
		$this->igual( 'tamano', $this->error_de( $grande ), 'más de 10 MB' );
	}

	public function test_fichero_inexistente(): void {
		$this->igual( 'sin_fichero', $this->error_de( $this->dir . '/no-existe.pdf' ), 'ruta que no existe' );
	}

	public function test_subida_incorrecta(): void {
		$this->igual( 'sin_fichero', Fichero::desde_subida( null )->error, 'sin fichero en el formulario' );
		$this->igual( 'tamano', Fichero::desde_subida( array( 'error' => UPLOAD_ERR_INI_SIZE, 'tmp_name' => '', 'name' => 'a.pdf', 'size' => 0 ) )->error, 'PHP corta la subida por tamaño' );
		$this->igual( 'sin_fichero', Fichero::desde_subida( array( 'error' => UPLOAD_ERR_OK, 'tmp_name' => $this->fichero( 'a.pdf', $this->pdf() ), 'name' => 'a.pdf', 'size' => 10 ) )->error, 'fichero que no viene de una subida HTTP real' );
	}

	/* ---------- Polimorfismo ---------- */

	public function test_los_validadores_cumplen_la_misma_interfaz(): void {
		foreach ( array( new ValidadorPdf(), new ValidadorDocx() ) as $validador ) {
			$this->cierto( $validador instanceof Validador, get_class( $validador ) . ' implementa Validador' );
		}
		$this->igual( '', ( new ValidadorPdf() )->comprobar( $this->fichero( 'a.pdf', $this->pdf() ) ), 'ValidadorPdf directo' );
		$this->igual( 'contenido', ( new ValidadorDocx() )->comprobar( $this->fichero( 'a.docx', 'no es un zip' ) ), 'ValidadorDocx con algo que no es zip' );
	}
}
