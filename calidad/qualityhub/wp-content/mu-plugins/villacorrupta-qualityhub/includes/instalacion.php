<?php
/**
 * Tablas propias del plugin. Se crean o actualizan solas cuando cambia QHD_VERSION_BD.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qhd_tabla( $nombre ) {
	global $wpdb;
	return $wpdb->prefix . 'qhd_' . $nombre;
}

function qhd_instalar() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();

	// Ficha de cada documento.
	dbDelta( 'CREATE TABLE ' . qhd_tabla( 'documentos' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		titulo varchar(200) NOT NULL,
		tipo varchar(20) NOT NULL,
		responsable varchar(120) NOT NULL,
		ambito varchar(40) NOT NULL,
		propietario bigint(20) unsigned NOT NULL,
		revision_actual bigint(20) unsigned NOT NULL DEFAULT 0,
		creado datetime NOT NULL,
		modificado datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY ambito (ambito)
	) $charset;" );

	// Cada versión del fichero. Las anteriores no se borran al subir una nueva.
	dbDelta( 'CREATE TABLE ' . qhd_tabla( 'revisiones' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		documento_id bigint(20) unsigned NOT NULL,
		numero int(10) unsigned NOT NULL,
		fichero varchar(80) NOT NULL,
		nombre_original varchar(200) NOT NULL,
		extension varchar(10) NOT NULL,
		mime varchar(120) NOT NULL,
		tamano bigint(20) unsigned NOT NULL,
		sha256 char(64) NOT NULL,
		autor bigint(20) unsigned NOT NULL,
		creado datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY documento_id (documento_id)
	) $charset;" );

	// Perfil efectivo, techo autorizado por Keycloak y última conexión de cada usuario.
	// (La columna ambitos ya no se usa: el ámbito es solo la categoría de cada documento.)
	dbDelta( 'CREATE TABLE ' . qhd_tabla( 'usuarios' ) . " (
		user_id bigint(20) unsigned NOT NULL,
		techo varchar(30) NOT NULL DEFAULT '',
		perfil varchar(30) NOT NULL DEFAULT '',
		ambitos varchar(255) NOT NULL DEFAULT '',
		activo tinyint(1) NOT NULL DEFAULT 1,
		ultima_conexion datetime NULL,
		modificado datetime NOT NULL,
		PRIMARY KEY  (user_id)
	) $charset;" );

	// Trazabilidad de documentos y de cambios de permisos.
	dbDelta( 'CREATE TABLE ' . qhd_tabla( 'registro' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		fecha datetime NOT NULL,
		user_id bigint(20) unsigned NOT NULL,
		usuario varchar(60) NOT NULL,
		operacion varchar(30) NOT NULL,
		documento_id bigint(20) unsigned NULL,
		detalle varchar(255) NOT NULL DEFAULT '',
		ip varchar(45) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY documento_id (documento_id),
		KEY fecha (fecha)
	) $charset;" );

	update_option( 'qhd_version_bd', QHD_VERSION_BD, false );
}

add_action( 'init', function () {
	if ( get_option( 'qhd_version_bd' ) !== QHD_VERSION_BD ) {
		qhd_instalar();
	}
}, 1 );

/**
 * Apunta una operación en el registro de trazabilidad.
 */
function qhd_registrar( $operacion, $documento_id = null, $detalle = '' ) {
	global $wpdb;
	$user = wp_get_current_user();
	$wpdb->insert( qhd_tabla( 'registro' ), array(
		'fecha'        => current_time( 'mysql', true ),
		'user_id'      => (int) $user->ID,
		'usuario'      => $user->exists() ? $user->user_login : '-',
		'operacion'    => sanitize_key( $operacion ),
		'documento_id' => $documento_id ? (int) $documento_id : null,
		'detalle'      => mb_substr( sanitize_text_field( $detalle ), 0, 255 ),
		'ip'           => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
	) );
}
