<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Reglas de los perfiles. Única fuente de verdad de los permisos.
 *
 * - El "techo" es el perfil máximo que autoriza la organización: llega de Keycloak (rol del
 *   cliente qualityhub, mapeado desde los grupos qh-* de LDAP) en el claim "roles".
 * - El "perfil" es el efectivo dentro de QualityHub. El Responsable de Calidad puede ajustarlo,
 *   pero nunca por encima del techo. Sin techo no hay acceso (denegación por defecto).
 * - Los permisos dependen solo del perfil: el ámbito es una categoría, no una restricción.
 * - El Administrador técnico administra la plataforma pero no tiene acceso a documentos.
 */
class Perfiles {

	/** Acciones permitidas a cada perfil documental. */
	const PERMISOS = array(
		'usuario'             => array( 'listar', 'ver', 'descargar' ),
		'responsable'         => array( 'listar', 'ver', 'descargar', 'subir', 'revisar' ),
		'responsable_calidad' => array( 'listar', 'ver', 'descargar', 'subir', 'revisar', 'eliminar', 'gestionar_usuarios' ),
	);

	/** Resumen para la pantalla "Mi acceso". */
	const DESCRIPCION = array(
		'usuario'             => 'Consultar y descargar documentos',
		'responsable'         => 'Consultar, descargar, subir documentos y nuevas revisiones',
		'responsable_calidad' => 'Todo lo anterior, eliminar documentos, gestionar usuarios y ver el registro',
	);

	/** ¿Ese perfil puede hacer esa acción? */
	public static function permite( string $perfil, string $accion ): bool {
		return in_array( $accion, self::PERMISOS[ $perfil ] ?? array(), true );
	}

	/** Perfil máximo a partir de los roles del token. Si hay varios, gana el de más privilegio. */
	public static function techo_desde_roles( $roles ): string {
		$roles = is_array( $roles ) ? $roles : array();
		foreach ( array( 'responsable_calidad', 'responsable', 'usuario' ) as $perfil ) {
			if ( in_array( $perfil, $roles, true ) ) {
				return $perfil;
			}
		}
		return in_array( 'admin_tecnico', $roles, true ) ? 'admin_tecnico' : '';
	}

	/** Ajusta un perfil para que no supere el techo. */
	public static function limitar( string $perfil, string $techo ): string {
		if ( '' === $techo ) {
			return '';
		}
		if ( 'admin_tecnico' === $techo || 'admin_tecnico' === $perfil || ! isset( QHD_NIVEL[ $perfil ] ) ) {
			return $techo;
		}
		return QHD_NIVEL[ $perfil ] > QHD_NIVEL[ $techo ] ? $techo : $perfil;
	}

	/** ¿El perfil da acceso a documentos? (El Administrador técnico no.) */
	public static function es_documental( string $perfil ): bool {
		return isset( QHD_NIVEL[ $perfil ] );
	}

	/** Perfiles documentales que se pueden asignar con un techo dado (de menor a mayor). */
	public static function asignables( string $techo ): array {
		if ( ! isset( QHD_NIVEL[ $techo ] ) ) {
			return array();
		}
		return array_keys( array_filter( QHD_NIVEL, function ( $nivel ) use ( $techo ) {
			return $nivel <= QHD_NIVEL[ $techo ];
		} ) );
	}

	/** Nombre para mostrar de un perfil. */
	public static function nombre( string $perfil, string $si_no_hay = 'Sin perfil' ): string {
		return QHD_PERFILES[ $perfil ] ?? $si_no_hay;
	}
}
