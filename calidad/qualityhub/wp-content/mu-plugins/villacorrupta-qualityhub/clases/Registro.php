<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de trazabilidad: quién hizo qué, cuándo, sobre qué documento y desde qué IP.
 * Las filas no se borran nunca (tampoco al eliminar un documento).
 */
class Registro {

	/** Nombre legible de cada operación (en la base de datos se guarda la clave). */
	const ETIQUETAS = array(
		'subida'            => 'Subida',
		'revision'          => 'Nueva revisión',
		'descarga'          => 'Descarga',
		'eliminacion'       => 'Eliminación',
		'permisos'          => 'Cambio de permisos',
		'subida_rechazada'  => 'Subida rechazada',
		'denegado'          => 'Acceso denegado',
		'acceso_sin_perfil' => 'Acceso sin perfil',
		'cierre_sesion'     => 'Cierre de sesión',
	);

	/** Apunta una operación del usuario con sesión iniciada. */
	public static function apuntar( string $operacion, ?int $documento_id = null, string $detalle = '' ): void {
		$user = wp_get_current_user();
		self::insertar( array(
			'user_id'      => (int) $user->ID,
			'usuario'      => $user->exists() ? $user->user_login : '-',
			'operacion'    => sanitize_key( $operacion ),
			'documento_id' => $documento_id ? $documento_id : null,
			'detalle'      => mb_substr( sanitize_text_field( $detalle ), 0, 255 ),
		) );
	}

	/** Apunta un evento de un usuario que todavía no tiene sesión (durante el inicio de sesión). */
	public static function apuntar_de( \WP_User $user, string $operacion ): void {
		self::insertar( array(
			'user_id'   => (int) $user->ID,
			'usuario'   => $user->user_login,
			'operacion' => $operacion,
		) );
	}

	/** Historial de un documento (últimos 50 eventos). */
	public static function de_documento( int $documento_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BaseDatos::tabla( 'registro' ) . ' WHERE documento_id = %d ORDER BY id DESC LIMIT 50', $documento_id ), ARRAY_A );
	}

	/** Últimos 200 eventos, opcionalmente de una sola operación. */
	public static function ultimos( string $operacion = '' ): array {
		global $wpdb;
		$tabla = BaseDatos::tabla( 'registro' );
		if ( '' === $operacion ) {
			return $wpdb->get_results( "SELECT * FROM $tabla ORDER BY id DESC LIMIT 200", ARRAY_A );
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tabla WHERE operacion = %s ORDER BY id DESC LIMIT 200", $operacion ), ARRAY_A );
	}

	/** Operaciones que aparecen en el registro (para el filtro). */
	public static function operaciones(): array {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT operacion FROM ' . BaseDatos::tabla( 'registro' ) . ' ORDER BY operacion' );
	}

	public static function etiqueta( string $operacion ): string {
		return self::ETIQUETAS[ $operacion ] ?? $operacion;
	}

	private static function insertar( array $datos ): void {
		global $wpdb;
		$datos['fecha'] = BaseDatos::ahora();
		$datos['ip']    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$wpdb->insert( BaseDatos::tabla( 'registro' ), $datos );
	}
}
