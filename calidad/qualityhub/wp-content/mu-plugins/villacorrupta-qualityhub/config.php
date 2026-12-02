<?php
/**
 * Configuración de QualityHub. Cualquier cambio aquí se hace en Git, no desde el panel.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Versión del esquema de base de datos: al cambiarla se actualizan las tablas.
define( 'QHD_VERSION_BD', '1' );

// Almacén privado de ficheros: fuera de la carpeta pública de WordPress.
if ( ! defined( 'QHD_ALMACEN' ) ) {
	define( 'QHD_ALMACEN', '/var/qh-docs' );
}

// Tamaño máximo de subida: 10 MB.
define( 'QHD_TAMANO_MAX', 10 * 1024 * 1024 );

// Formatos permitidos: extensión => tipos MIME reales aceptados (el primero es el que se envía al descargar).
// Son los que nombra la especificación. Cada uno tiene su validador (ver Fichero::VALIDADORES).
const QHD_FORMATOS = array(
	'pdf'  => array( 'application/pdf' ),
	'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ),
	'xlsx' => array( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' ),
	'odt'  => array( 'application/vnd.oasis.opendocument.text' ),
	'ods'  => array( 'application/vnd.oasis.opendocument.spreadsheet' ),
);

// Texto para la interfaz con los formatos permitidos.
const QHD_FORMATOS_TEXTO = 'PDF, Word (.docx), Excel (.xlsx) y OpenDocument (.odt, .ods)';

// Ámbitos (áreas a las que pertenece cada documento). Lista fija: se cambia aquí.
const QHD_AMBITOS = array(
	'calidad'        => 'Calidad',
	'financiera'     => 'Financiera',
	'administracion' => 'Administración',
);

// Tipos de documento de la especificación.
const QHD_TIPOS = array(
	'procedimiento' => 'Procedimiento',
	'instruccion'   => 'Instrucción',
	'registro'      => 'Registro',
);

// Perfiles, de más a menos privilegio documental. La clave es el rol del cliente qualityhub en Keycloak.
const QHD_PERFILES = array(
	'responsable_calidad' => 'Responsable de Calidad',
	'responsable'         => 'Responsable',
	'usuario'             => 'Usuario',
	'admin_tecnico'       => 'Administrador técnico',
);

// Nivel de cada perfil para comparar "techos". admin_tecnico va aparte: no tiene acceso documental.
const QHD_NIVEL = array(
	'usuario'             => 1,
	'responsable'         => 2,
	'responsable_calidad' => 3,
);
