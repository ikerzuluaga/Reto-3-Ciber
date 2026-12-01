<?php
/**
 * Ejecuta todas las pruebas de QualityHub:   php calidad/tests/ejecutar.php
 * Devuelve código 0 si todo pasa y 1 si algo falla (así la CI lo marca en rojo).
 */
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Prueba.php';

$ok = 0;
$fallos = array();
foreach ( glob( __DIR__ . '/*Test.php' ) as $fichero ) {
	require_once $fichero;
	$clase = basename( $fichero, '.php' );
	foreach ( get_class_methods( $clase ) as $metodo ) {
		if ( 0 !== strpos( $metodo, 'test_' ) ) {
			continue;
		}
		$prueba = new $clase();
		$nombre = $clase . ' › ' . str_replace( '_', ' ', substr( $metodo, 5 ) );
		try {
			$prueba->preparar();
			$prueba->$metodo();
			echo "OK     $nombre\n";
			$ok++;
		} catch ( Throwable $e ) {
			echo "FALLO  $nombre\n       " . $e->getMessage() . "\n";
			$fallos[] = $nombre;
		} finally {
			$prueba->limpiar();
		}
	}
}
printf( "\n%d pruebas correctas, %d fallos\n", $ok, count( $fallos ) );
exit( $fallos ? 1 : 0 );
