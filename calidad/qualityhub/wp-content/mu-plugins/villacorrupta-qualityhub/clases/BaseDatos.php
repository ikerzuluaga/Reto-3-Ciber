<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Tablas propias del plugin. Se crean o actualizan solas cuando cambia QHD_VERSION_BD.
 */
class BaseDatos {

	/** Nombre completo de una tabla: prefijo de WordPress + qhd_ + nombre. */
	public static function tabla( string $nombre ): string {
		global $wpdb;
		return $wpdb->prefix . 'qhd_' . $nombre;
	}

	/** Fecha y hora actuales en UTC, en el formato de la base de datos. */
	public static function ahora(): string {
		return current_time( 'mysql', true );
	}

	public static function actualizar_si_hace_falta(): void {
		if ( get_option( 'qhd_version_bd' ) !== QHD_VERSION_BD ) {
			self::instalar();
		}
	}

	public static function instalar(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		// Ficha de cada documento.
		dbDelta( 'CREATE TABLE ' . self::tabla( 'documentos' ) . " (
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
		dbDelta( 'CREATE TABLE ' . self::tabla( 'revisiones' ) . " (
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
		dbDelta( 'CREATE TABLE ' . self::tabla( 'usuarios' ) . " (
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
		dbDelta( 'CREATE TABLE ' . self::tabla( 'registro' ) . " (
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
}
