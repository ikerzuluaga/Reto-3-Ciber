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

global $wpdb;
$qh_user = get_user_by( 'login', $qh_login );
if ( ! $qh_user ) {
	fwrite( STDERR, "No existe el usuario $qh_login en WordPress (¿ha entrado alguna vez por Keycloak?).\n" );
	exit( 1 );
}
wp_set_current_user( $qh_user->ID );
if ( ! qhd_puede( 'subir', array( 'ambito' => 'calidad' ) ) || 'responsable_calidad' !== qhd_perfil() ) {
	fwrite( STDERR, "$qh_login no es Responsable de Calidad en QualityHub.\n" );
	exit( 1 );
}
$problemas = qhd_almacen_problemas();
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
	$existe = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . qhd_tabla( 'documentos' ) . ' WHERE titulo = %s', $item['titulo'] ) );
	if ( $existe ) {
		echo "YA EXISTE  {$item['titulo']}\n";
		continue;
	}
	if ( ! isset( QHD_TIPOS[ $item['tipo'] ], QHD_AMBITOS[ $item['ambito'] ] ) ) {
		echo "DATOS MAL  {$item['titulo']}\n";
		continue;
	}
	// Validar todas las revisiones antes de crear nada.
	$validadas = array();
	foreach ( $item['revisiones'] as $fichero ) {
		$ruta = rtrim( $qh_dir, '/' ) . '/' . basename( $fichero );
		$v    = is_file( $ruta ) ? qhd_validar_contenido( $ruta, $fichero ) : array( 'ok' => false, 'error' => 'sin_fichero' );
		if ( ! $v['ok'] ) {
			echo "RECHAZADO  {$item['titulo']} ($fichero: {$v['error']})\n";
			continue 2;
		}
		$validadas[] = array( $ruta, $v );
	}
	$ahora = current_time( 'mysql', true );
	$wpdb->insert( qhd_tabla( 'documentos' ), array(
		'titulo'      => $item['titulo'],
		'tipo'        => $item['tipo'],
		'responsable' => $item['responsable'],
		'ambito'      => $item['ambito'],
		'propietario' => $qh_user->ID,
		'creado'      => $ahora,
		'modificado'  => $ahora,
	) );
	$doc_id = (int) $wpdb->insert_id;
	foreach ( $validadas as $i => $par ) {
		$rev = qhd_guardar_revision( $doc_id, array( 'tmp_name' => $par[0] ), $par[1], false );
		if ( ! $rev ) {
			echo "ERROR      {$item['titulo']} (no se pudo guardar en el almacén)\n";
			continue 2;
		}
		qhd_registrar( 0 === $i ? 'subida' : 'revision', $doc_id, $item['titulo'] . ' (rev. ' . $rev['numero'] . ', carga inicial)' );
	}
	echo "CARGADO    {$item['titulo']} (" . count( $validadas ) . " rev.)\n";
}
