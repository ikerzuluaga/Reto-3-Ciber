<?php
/**
 * Plugin Name: Villacorrupta - QualityHub
 * Description: Gestión documental de QualityHub con perfiles, ámbitos, almacén privado y trazabilidad.
 * Version: 0.4.0
 *
 * Es un mu-plugin: WordPress lo carga siempre y no se puede desactivar desde el panel.
 * WordPress no carga las subcarpetas de mu-plugins, por eso este archivo carga el resto.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QHD_DIR', __DIR__ . '/villacorrupta-qualityhub/' );

require_once QHD_DIR . 'config.php';
require_once QHD_DIR . 'includes/instalacion.php';
require_once QHD_DIR . 'includes/perfiles.php';
require_once QHD_DIR . 'includes/almacen.php';
require_once QHD_DIR . 'includes/admin.php';
require_once QHD_DIR . 'includes/validacion.php';
require_once QHD_DIR . 'includes/documentos.php';
require_once QHD_DIR . 'includes/usuarios.php';
require_once QHD_DIR . 'includes/web.php';
