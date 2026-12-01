<?php
/**
 * Carga inicial de documentos de ejemplo en QualityHub (se ejecuta UNA vez desde consola y se borra).
 *
 * Uso (dentro del contenedor, como www-data):
 *   php cargar-ejemplos.php /var/www/html /tmp/qh-ejemplos vquiles
 *
 * - Usa las mismas validaciones que la subida web (formato real, contenido activo, tamaño).
 * - Los documentos quedan a nombre del usuario indicado (debe ser Responsable de Calidad y
 *   haber entrado al menos una vez por Keycloak).
 * - Si un documento con el mismo título ya existe, se salta (se puede repetir sin duplicar).
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
if ( 4 !== $argc ) {
	fwrite( STDERR, "Uso: php cargar-ejemplos.php <ruta_wordpress> <carpeta_ejemplos> <usuario>\n" );
	exit( 1 );
}
list( , $qh_wp, $qh_dir, $qh_login ) = $argv;
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require rtrim( $qh_wp, '/' ) . '/wp-load.php';

use Villacorrupta\QualityHub\Almacen;
use Villacorrupta\QualityHub\Documento;
use Villacorrupta\QualityHub\Fichero;
use Villacorrupta\QualityHub\Registro;
use Villacorrupta\QualityHub\Usuario;

$qh_user = get_user_by( 'login', $qh_login );
if ( ! $qh_user ) {
	fwrite( STDERR, "No existe el usuario $qh_login en WordPress (¿ha entrado alguna vez por Keycloak?).\n" );
	exit( 1 );
}
wp_set_current_user( $qh_user->ID );
if ( 'responsable_calidad' !== Usuario::actual()->perfil_efectivo() ) {
	fwrite( STDERR, "$qh_login no es Responsable de Calidad en QualityHub.\n" );
	exit( 1 );
}
$problemas = Almacen::problemas();
if ( $problemas ) {
	fwrite( STDERR, implode( "\n", $problemas ) . "\n" );
	exit( 1 );
}

$indice = json_decode( (string) file_get_contents( rtrim( $qh_dir, '/' ) . '/indice.json' ), true );
if ( ! is_array( $indice ) ) {
	fwrite( STDERR, "No se puede leer indice.json.\n" );
	exit( 1 );
}

foreach ( $indice as $item ) {
	if ( Documento::buscar_por_titulo( $item['titulo'] ) ) {
		echo "YA EXISTE  {$item['titulo']}\n";
		continue;
	}
	if ( ! Documento::datos_validos( $item['titulo'], $item['tipo'], $item['responsable'], $item['ambito'] ) ) {
		echo "DATOS MAL  {$item['titulo']}\n";
		continue;
	}
	// Validar todas las revisiones antes de crear nada (mismas comprobaciones que la subida web).
	$ficheros = array();
	foreach ( $item['revisiones'] as $nombre ) {
		$fichero = Fichero::desde_disco( rtrim( $qh_dir, '/' ) . '/' . basename( $nombre ), $nombre );
		if ( ! $fichero->valido() ) {
			echo "RECHAZADO  {$item['titulo']} ($nombre: {$fichero->error})\n";
			continue 2;
		}
		$ficheros[] = $fichero;
	}
	// La primera revisión crea el documento; las siguientes se añaden en orden.
	$documento = Documento::crear( $item['titulo'], $item['tipo'], $item['responsable'], $item['ambito'], $qh_user->ID, $ficheros[0] );
	if ( ! $documento ) {
		echo "ERROR      {$item['titulo']} (no se pudo guardar en el almacén)\n";
		continue;
	}
	Registro::apuntar( 'subida', $documento->id, $item['titulo'] . ' (rev. 1, carga inicial)' );
	foreach ( array_slice( $ficheros, 1 ) as $fichero ) {
		$revision = $documento->anadir_revision( $fichero );
		if ( ! $revision ) {
			echo "ERROR      {$item['titulo']} (no se pudo guardar en el almacén)\n";
			continue 2;
		}
		Registro::apuntar( 'revision', $documento->id, $item['titulo'] . ' (rev. ' . $revision->numero . ', carga inicial)' );
	}
	echo "CARGADO    {$item['titulo']} (" . count( $ficheros ) . " rev.)\n";
}
