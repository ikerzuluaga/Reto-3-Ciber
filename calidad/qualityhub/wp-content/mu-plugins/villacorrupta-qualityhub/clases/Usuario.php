<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Ficha de un usuario en QualityHub (tabla qhd_usuarios) unida a su cuenta de WordPress.
 * Todas las comprobaciones de permisos pasan por $usuario->puede( 'accion' ).
 */
class Usuario {

	public int $id;
	public string $login  = '';
	public string $nombre = '';
	public string $techo  = '';   // Perfil máximo autorizado por Keycloak.
	public string $perfil = '';   // Perfil guardado (se recorta al techo en perfil_efectivo()).
	public bool $activo   = true;
	public array $ambitos = array(); // Ámbitos asignados por el Responsable de Calidad.
	public ?string $ultima_conexion = null;
	public bool $tiene_ficha = false;

	public function __construct( int $id ) {
		$this->id = $id;
		$wp_user  = $id ? get_userdata( $id ) : false;
		if ( $wp_user ) {
			$this->login  = $wp_user->user_login;
			$this->nombre = $wp_user->display_name;
		}
	}

	/* ---------- Búsquedas ---------- */

	/** Usuario con sesión iniciada. Si no tiene ficha, se devuelve uno sin perfil (sin permisos). */
	public static function actual(): Usuario {
		$id = get_current_user_id();
		return self::buscar( $id ) ?? new self( $id );
	}

	/** Usuario con ficha en QualityHub, o null si nunca ha entrado. */
	public static function buscar( int $id ): ?Usuario {
		global $wpdb;
		if ( ! $id ) {
			return null;
		}
		$fila = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BaseDatos::tabla( 'usuarios' ) . ' WHERE user_id = %d', $id ), ARRAY_A );
		return $fila ? self::desde_fila( $fila ) : null;
	}

	/** Todos los usuarios que han entrado alguna vez, por nombre. */
	public static function todos(): array {
		global $wpdb;
		$filas = $wpdb->get_results( 'SELECT q.* FROM ' . BaseDatos::tabla( 'usuarios' ) . " q LEFT JOIN {$wpdb->users} u ON u.ID = q.user_id ORDER BY u.display_name", ARRAY_A );
		return array_map( array( self::class, 'desde_fila' ), $filas );
	}

	/** Nombre visible de cualquier cuenta de WordPress (autor, propietario...). */
	public static function nombre_de( int $id ): string {
		$u = get_userdata( $id );
		return $u ? $u->display_name : '(usuario eliminado)';
	}

	private static function desde_fila( array $fila ): Usuario {
		$u                  = new self( (int) $fila['user_id'] );
		$u->techo           = (string) $fila['techo'];
		$u->perfil          = (string) $fila['perfil'];
		$u->activo          = (bool) $fila['activo'];
		$u->ambitos         = Perfiles::normalizar_ambitos( $fila['ambitos'] ?? '' );
		$u->ultima_conexion = $fila['ultima_conexion'];
		$u->tiene_ficha     = true;
		return $u;
	}

	/* ---------- Permisos ---------- */

	/** Perfil con el que trabaja ahora. Cadena vacía si no tiene acceso. */
	public function perfil_efectivo(): string {
		if ( ! $this->tiene_ficha || ! $this->activo || '' === $this->techo ) {
			return '';
		}
		return Perfiles::limitar( $this->perfil, $this->techo );
	}

	/** ¿Puede hacer esta acción? (listar, ver, descargar, subir, revisar, eliminar, gestionar_usuarios) */
	public function puede( string $accion ): bool {
		return Perfiles::permite( $this->perfil_efectivo(), $accion );
	}

	/** Ámbitos cuyos documentos puede ver (el Responsable de Calidad, todos). */
	public function ambitos_efectivos(): array {
		return Perfiles::ambitos_de( $this->perfil_efectivo(), $this->ambitos );
	}

	/** ¿Puede hacer esta acción sobre un documento de ese ámbito? */
	public function puede_en( string $accion, string $ambito ): bool {
		return $this->puede( $accion ) && in_array( $ambito, $this->ambitos_efectivos(), true );
	}

	/** Texto de sus ámbitos para la lista de usuarios: «Todos», sus nombres o «—» si no trabaja con documentos. */
	public function texto_ambitos(): string {
		$perfil = Perfiles::limitar( $this->perfil, $this->techo );
		if ( in_array( $perfil, Perfiles::TODOS_LOS_AMBITOS, true ) ) {
			return 'Todos';
		}
		return Perfiles::es_documental( $perfil ) ? Perfiles::nombres_ambitos( Perfiles::normalizar_ambitos( $this->ambitos ) ) : '—';
	}

	/** ¿Tiene algún acceso a QualityHub? (perfil documental o Administrador técnico) */
	public function tiene_acceso(): bool {
		return '' !== $this->perfil_efectivo();
	}

	/** ¿Trabaja con documentos? (todos menos el Administrador técnico) */
	public function es_documental(): bool {
		return Perfiles::es_documental( $this->perfil_efectivo() );
	}

	/** ¿Puede otro usuario cambiar sus permisos? Nunca los propios ni los del Administrador técnico. */
	public function editable_por( Usuario $editor ): bool {
		return $this->tiene_ficha && $this->id !== $editor->id && Perfiles::es_documental( $this->techo );
	}

	/* ---------- Cambios ---------- */

	/** Guarda perfil, ámbitos y acceso. Si se retira el acceso, se cierran sus sesiones al momento. */
	public function guardar_permisos( string $perfil, bool $activo, array $ambitos ): void {
		global $wpdb;
		$ambitos = Perfiles::normalizar_ambitos( $ambitos );
		$wpdb->update( BaseDatos::tabla( 'usuarios' ), array(
			'perfil'     => $perfil,
			'ambitos'    => implode( ',', $ambitos ),
			'activo'     => $activo ? 1 : 0,
			'modificado' => BaseDatos::ahora(),
		), array( 'user_id' => $this->id ) );
		$this->perfil  = $perfil;
		$this->ambitos = $ambitos;
		$this->activo  = $activo;

		// Rol de WordPress coherente con el acceso: sin acceso, sin rol; con acceso, suscriptor.
		$wp_user = get_userdata( $this->id );
		if ( $wp_user ) {
			$wp_user->set_role( $activo ? 'subscriber' : '' );
			if ( ! $activo ) {
				\WP_Session_Tokens::get_instance( $this->id )->destroy_all();
			}
		}
	}

	/** Texto corto de los permisos, para el registro. */
	public function resumen_permisos(): string {
		return sprintf( '%s; ámbitos: %s; %s', $this->perfil, $this->ambitos ? implode( ',', $this->ambitos ) : 'ninguno', $this->activo ? 'activo' : 'revocado' );
	}

	public function marcar_conexion(): void {
		global $wpdb;
		$wpdb->update( BaseDatos::tabla( 'usuarios' ), array( 'ultima_conexion' => BaseDatos::ahora() ), array( 'user_id' => $this->id ) );
	}

	/**
	 * Al iniciar sesión por SSO: lee el techo del token, crea o actualiza la ficha y fija el rol
	 * de WordPress. Solo el Administrador técnico es administrador de la plataforma.
	 */
	public static function al_iniciar_sesion( $user, $claim ): void {
		global $wpdb;
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$techo = Perfiles::techo_desde_roles( $claim['roles'] ?? array() );
		$ahora = BaseDatos::ahora();
		$ficha = self::buscar( $user->ID );

		if ( ! $ficha ) {
			$wpdb->insert( BaseDatos::tabla( 'usuarios' ), array(
				'user_id'         => $user->ID,
				'techo'           => $techo,
				'perfil'          => $techo, // Primer acceso: el perfil autorizado por la organización.
				'ambitos'         => '',     // Sin ámbitos hasta que el Responsable de Calidad los asigne.
				'activo'          => 1,
				'ultima_conexion' => '' !== $techo ? $ahora : null,
				'modificado'      => $ahora,
			) );
			$perfil = $techo;
		} else {
			$perfil = Perfiles::limitar( $ficha->perfil ? $ficha->perfil : $techo, $techo );
			$datos  = array( 'techo' => $techo, 'perfil' => $perfil, 'modificado' => $ahora );
			if ( '' !== $techo && $ficha->activo ) {
				$datos['ultima_conexion'] = $ahora;
			}
			$wpdb->update( BaseDatos::tabla( 'usuarios' ), $datos, array( 'user_id' => $user->ID ) );
			if ( ! $ficha->activo ) {
				$perfil = '';
			}
		}

		if ( '' === $techo || '' === $perfil ) {
			$user->set_role( '' );
			Registro::apuntar_de( $user, 'acceso_sin_perfil' );
		} elseif ( 'admin_tecnico' === $perfil ) {
			$user->set_role( 'administrator' );
		} else {
			$user->set_role( 'subscriber' );
		}
	}
}
