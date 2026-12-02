<?php
use Villacorrupta\QualityHub\Fichero;
use Villacorrupta\QualityHub\Validador;
use Villacorrupta\QualityHub\ValidadorComprimido;
use Villacorrupta\QualityHub\ValidadorDocx;
use Villacorrupta\QualityHub\ValidadorOdt;
use Villacorrupta\QualityHub\ValidadorOds;
use Villacorrupta\QualityHub\ValidadorOpenDocument;
use Villacorrupta\QualityHub\ValidadorPdf;
use Villacorrupta\QualityHub\ValidadorXlsx;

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

	/** Zip con las entradas indicadas; "mimetype" se guarda sin comprimir y primero, como hace LibreOffice. */
	private function zip( string $nombre, array $entradas ): string {
		$ruta = $this->dir . '/' . $nombre;
		$zip  = new ZipArchive();
		$zip->open( $ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		foreach ( $entradas as $entrada => $contenido ) {
			$zip->addFromString( $entrada, $contenido );
			if ( 'mimetype' === $entrada ) {
				$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
			}
		}
		$zip->close();
		return $ruta;
	}

	/** XLSX mínimo; $tipo permite simular un .xlsm (macroEnabled). */
	private function xlsx( string $nombre, array $extra = array(), string $tipo = 'spreadsheetml.sheet.main+xml' ): string {
		return $this->zip( $nombre, array(
			'[Content_Types].xml'      => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.' . $tipo . '"/></Types>',
			'_rels/.rels'              => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>',
			'xl/workbook.xml'          => '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"/>',
			'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"/>',
		) + $extra );
	}

	/** OpenDocument mínimo del tipo indicado (text o spreadsheet). */
	private function opendocument( string $nombre, string $tipo, array $extra = array(), string $contenido = '<office:document-content/>' ): string {
		return $this->zip( $nombre, array(
			'mimetype'              => 'application/vnd.oasis.opendocument.' . $tipo,
			'content.xml'           => '<?xml version="1.0"?>' . $contenido,
			'META-INF/manifest.xml' => '<?xml version="1.0"?><manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0"/>',
		) + $extra );
	}

	private function error_de( string $ruta, ?string $nombre = null ): string {
		return Fichero::desde_disco( $ruta, $nombre ?? basename( $ruta ) )->error;
	}

	/**
	 * Comprueba que el fichero se rechaza en la barrera del MIME ('formato') o en la del validador ('contenido').
	 * Cuál de las dos lo para depende de la versión de libmagic de cada máquina; lo importante es que no pasa.
	 */
	private function rechazado_por_tipo( string $ruta, string $que ): void {
		$error = $this->error_de( $ruta );
		$this->cierto( in_array( $error, array( 'formato', 'contenido' ), true ), "$que: rechazado (se obtuvo '$error')" );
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
			'proyecto de macros con otra extensión' => array( 'word/vbaProject.xml' => 'VBA' ),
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
		$falso = $this->docx( 'falso.docx', array( 'datos.txt' => 'hola' ), false );
		$this->rechazado_por_tipo( $falso, 'zip cualquiera renombrado a .docx' );
		// El validador de Word, por sí solo, siempre lo rechaza (no depende de libmagic).
		$this->igual( 'contenido', ( new ValidadorDocx() )->comprobar( $falso ), 'ValidadorDocx con un zip que no es Word' );
	}

	public function test_rechaza_bomba_zip(): void {
		// 60 MB de ceros comprimen a unos pocos KB: pasa el límite de subida, pero no el de descompresión.
		$this->igual( 'contenido', $this->error_de( $this->docx( 'bomba.docx', array( 'word/relleno.xml' => str_repeat( '0', 60 * 1024 * 1024 ) ) ) ), 'bomba zip' );
	}

	/* ---------- XLSX, ODT y ODS ---------- */

	public function test_acepta_xlsx_odt_y_ods_correctos(): void {
		$casos = array(
			'registro.xlsx' => array( $this->xlsx( 'registro.xlsx' ), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' ),
			'nota.odt'      => array( $this->opendocument( 'nota.odt', 'text' ), 'application/vnd.oasis.opendocument.text' ),
			'hoja.ods'      => array( $this->opendocument( 'hoja.ods', 'spreadsheet' ), 'application/vnd.oasis.opendocument.spreadsheet' ),
		);
		foreach ( $casos as $nombre => list( $ruta, $mime ) ) {
			$f = Fichero::desde_disco( $ruta, $nombre );
			$this->igual( '', $f->error, "$nombre válido" );
			$this->igual( $mime, $f->mime, "$nombre MIME guardado" );
		}
	}

	public function test_rechaza_xlsx_con_macros_o_datos_externos(): void {
		// Cada caso lleva UNA sola cosa peligrosa.
		$casos = array(
			'macros (vbaProject)'       => array( 'xl/vbaProject.xml' => 'VBA' ),
			'objeto incrustado'         => array( 'xl/embeddings/Documento1.docx' => 'PK' ),
			'control ActiveX'           => array( 'xl/activeX/activeX1.xml' => '<x/>' ),
			'vínculo a otro libro'      => array( 'xl/externalLinks/externalLink1.xml' => '<externalLink/>' ),
			'conexión a datos externos' => array( 'xl/connections.xml' => '<connections/>' ),
			'consulta web'              => array( 'xl/queryTables/queryTable1.xml' => '<queryTable/>' ),
		);
		foreach ( $casos as $que => $extra ) {
			$this->igual( 'activo', $this->error_de( $this->xlsx( 'malo.xlsx', $extra ) ), "XLSX con $que" );
		}
	}

	public function test_rechaza_xlsm_disfrazado_de_xlsx(): void {
		$xlsm = $this->xlsx( 'macros.xlsx', array(), 'spreadsheetml.sheet.macroEnabled.main+xml' );
		$this->rechazado_por_tipo( $xlsm, 'libro con macros renombrado a .xlsx' );
		$this->igual( 'contenido', ( new ValidadorXlsx() )->comprobar( $xlsm ), 'ValidadorXlsx con un libro con macros' );
		$this->igual( 'formato', $this->error_de( $this->xlsx( 'macros.xlsm' ) ), 'extensión .xlsm' );
	}

	public function test_rechaza_opendocument_con_macros_objetos_o_scripts(): void {
		$casos = array(
			'macros de LibreOffice Basic' => array( array( 'Basic/Standard/Module1.xml' => '<module/>' ), '<office:document-content/>' ),
			'scripts'                     => array( array( 'Scripts/python/macro.py' => 'import os' ), '<office:document-content/>' ),
			'objeto incrustado'           => array( array( 'Object 1/content.xml' => '<x/>' ), '<office:document-content/>' ),
			'evento al abrir (macro antigua)' => array( array(), '<office:document-content><script:event-listener script:event-name="dom:load" xlink:href="macro:///Standard.Module1.Main"/></office:document-content>' ),
			'enlace que ejecuta un script'    => array( array(), '<office:document-content><text:a xlink:href="vnd.sun.star.script:Standard.Module1.Main?language=Basic">Ver</text:a></office:document-content>' ),
		);
		foreach ( $casos as $que => list( $extra, $contenido ) ) {
			$this->igual( 'activo', $this->error_de( $this->opendocument( 'malo.odt', 'text', $extra, $contenido ) ), "ODT con $que" );
		}
	}

	public function test_rechaza_opendocument_de_otro_tipo_o_falso(): void {
		// Se rechaza por el MIME real o por el validador (según la versión de libmagic).
		$this->rechazado_por_tipo( $this->opendocument( 'hoja.odt', 'spreadsheet' ), 'hoja de cálculo con extensión .odt' );
		$this->rechazado_por_tipo( $this->opendocument( 'texto.ods', 'text' ), 'texto con extensión .ods' );
		// Segunda barrera: aunque libmagic solo viera un zip, el validador lo rechaza por su entrada mimetype.
		$this->igual( 'contenido', ( new ValidadorOdt() )->comprobar( $this->opendocument( 'hoja2.odt', 'spreadsheet' ) ), 'ValidadorOdt con una hoja de cálculo' );
		$this->igual( 'contenido', ( new ValidadorOds() )->comprobar( $this->opendocument( 'texto2.ods', 'text' ) ), 'ValidadorOds con un texto' );
		$this->igual( 'contenido', ( new ValidadorOdt() )->comprobar( $this->zip( 'sin_mimetype.odt', array( 'content.xml' => '<x/>', 'META-INF/manifest.xml' => '<m/>' ) ) ), 'sin entrada mimetype' );
		$this->rechazado_por_tipo( $this->zip( 'cualquiera.ods', array( 'datos.txt' => 'hola' ) ), 'zip cualquiera con extensión .ods' );
		$this->igual( 'contenido', ( new ValidadorOds() )->comprobar( $this->zip( 'cualquiera2.ods', array( 'datos.txt' => 'hola' ) ) ), 'ValidadorOds con un zip cualquiera' );
	}

	public function test_ejecutables_prohibidos_en_cualquier_formato_comprimido(): void {
		$this->igual( 'activo', $this->error_de( $this->xlsx( 'a.xlsx', array( 'xl/media/setup.exe' => 'MZ' ) ) ), 'ejecutable dentro de un XLSX' );
		$this->igual( 'activo', $this->error_de( $this->opendocument( 'a.ods', 'spreadsheet', array( 'Pictures/payload.js' => 'x' ) ) ), 'script dentro de un ODS' );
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
		foreach ( array( new ValidadorPdf(), new ValidadorDocx(), new ValidadorXlsx(), new ValidadorOdt(), new ValidadorOds() ) as $validador ) {
			$this->cierto( $validador instanceof Validador, get_class( $validador ) . ' implementa Validador' );
		}
		// Herencia: los formatos comprimidos comparten la clase madre, y ODT/ODS la de OpenDocument.
		foreach ( array( new ValidadorDocx(), new ValidadorXlsx(), new ValidadorOdt(), new ValidadorOds() ) as $validador ) {
			$this->cierto( $validador instanceof ValidadorComprimido, get_class( $validador ) . ' hereda de ValidadorComprimido' );
		}
		$this->cierto( new ValidadorOdt() instanceof ValidadorOpenDocument && new ValidadorOds() instanceof ValidadorOpenDocument, 'ODT y ODS heredan de ValidadorOpenDocument' );
		$this->cierto( ! ( new ValidadorPdf() instanceof ValidadorComprimido ), 'el PDF no es un formato comprimido' );
		$this->igual( '', ( new ValidadorPdf() )->comprobar( $this->fichero( 'a.pdf', $this->pdf() ) ), 'ValidadorPdf directo' );
		$this->igual( 'contenido', ( new ValidadorDocx() )->comprobar( $this->fichero( 'a.docx', 'no es un zip' ) ), 'ValidadorDocx con algo que no es zip' );
	}
}
