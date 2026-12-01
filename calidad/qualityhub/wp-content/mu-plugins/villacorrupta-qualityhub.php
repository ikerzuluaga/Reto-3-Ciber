<?php
/**
 * Plugin Name: Villacorrupta - QualityHub
 * Description: Gestión documental de QualityHub con perfiles, ámbitos, almacén privado y trazabilidad.
 * Version: 0.5.0
 *
 * Es un mu-plugin: WordPress lo carga siempre y no se puede desactivar desde el panel.
 * WordPress no carga las subcarpetas de mu-plugins, por eso este archivo carga el resto.
 *
 * Organización (programación orientada a objetos, espacio de nombres Villacorrupta\QualityHub):
 *   clases/      una clase por fichero (modelos, validadores, pantallas y acciones)
 *   plantillas/  el HTML de cada pantalla
 *   assets/      la hoja de estilos
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QHD_DIR', __DIR__ . '/villacorrupta-qualityhub/' );

require_once QHD_DIR . 'config.php';

// Cargador de clases: Villacorrupta\QualityHub\Documento -> clases/Documento.php
spl_autoload_register( function ( $clase ) {
	$prefijo = 'Villacorrupta\\QualityHub\\';
	if ( 0 === strpos( $clase, $prefijo ) ) {
		$fichero = QHD_DIR . 'clases/' . substr( $clase, strlen( $prefijo ) ) . '.php';
		if ( preg_match( '/^[A-Za-z]+$/', substr( $clase, strlen( $prefijo ) ) ) && is_file( $fichero ) ) {
			require_once $fichero;
		}
	}
} );

Villacorrupta\QualityHub\Plugin::iniciar();
