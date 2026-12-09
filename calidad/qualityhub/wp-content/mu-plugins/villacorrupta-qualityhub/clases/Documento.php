<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Documento del sistema de calidad (tabla qhd_documentos). Cada documento tiene una o más
 * revisiones; la vigente es la que indica revision_actual.
 */
class Documento {

	public int $id;
	public string $titulo;
	public string $tipo;
	public string $responsable;
	public string $ambito;
	public int $propietario;
	public int $revision_actual;
	public string $creado;
	public string $modificado;

	// Datos de la revisión vigente (solo se rellenan en el listado).
	public int $numero       = 0;
	public string $extension = '';

	/* ---------- Búsquedas ---------- */

	public static function buscar( int $id ): ?Documento {
		global $wpdb;
		$fila = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BaseDatos::tabla( 'documentos' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $fila ? self::desde_fila( $fila ) : null;
	}

	public static function buscar_por_titulo( string $titulo ): ?Documento {
		global $wpdb;
		$fila = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BaseDatos::tabla( 'documentos' ) . ' WHERE titulo = %s', $titulo ), ARRAY_A );
		return $fila ? self::desde_fila( $fila ) : null;
	}

	/**
	 * Listado con filtros opcionales: ambito, tipo y buscar (en título o responsable).
	 * $ambitos limita el listado a los ámbitos del usuario (lista vacía: ningún documento).
	 */
	public static function listar( array $filtros = array(), ?array $ambitos = null ): array {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( null !== $ambitos ) {
			$ambitos = Perfiles::normalizar_ambitos( $ambitos );
			if ( ! $ambitos ) {
				return array();
			}
			$where[] = 'd.ambito IN (' . implode( ',', array_fill( 0, count( $ambitos ), '%s' ) ) . ')';
			$args    = array_merge( $args, $ambitos );
		}
		if ( ! empty( $filtros['ambito'] ) && isset( QHD_AMBITOS[ $filtros['ambito'] ] ) ) {
			$where[] = 'd.ambito = %s';
			$args[]  = $filtros['ambito'];
		}
		if ( ! empty( $filtros['tipo'] ) && isset( QHD_TIPOS[ $filtros['tipo'] ] ) ) {
			$where[] = 'd.tipo = %s';
			$args[]  = $filtros['tipo'];
		}
		if ( ! empty( $filtros['buscar'] ) ) {
			$where[] = '(d.titulo LIKE %s OR d.responsable LIKE %s)';
			$like    = '%' . $wpdb->esc_like( $filtros['buscar'] ) . '%';
			$args[]  = $like;
			$args[]  = $like;
		}
		$sql   = 'SELECT d.*, r.numero, r.extension FROM ' . BaseDatos::tabla( 'documentos' ) . ' d LEFT JOIN ' . BaseDatos::tabla( 'revisiones' ) . ' r ON r.id = d.revision_actual WHERE ' . implode( ' AND ', $where ) . ' ORDER BY d.modificado DESC';
		$filas = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
		return array_map( array( self::class, 'desde_fila' ), $filas );
	}

	private static function desde_fila( array $fila ): Documento {
		$d                  = new self();
		$d->id              = (int) $fila['id'];
		$d->titulo          = (string) $fila['titulo'];
		$d->tipo            = (string) $fila['tipo'];
		$d->responsable     = (string) $fila['responsable'];
		$d->ambito          = (string) $fila['ambito'];
		$d->propietario     = (int) $fila['propietario'];
		$d->revision_actual = (int) $fila['revision_actual'];
		$d->creado          = (string) $fila['creado'];
		$d->modificado      = (string) $fila['modificado'];
		$d->numero          = (int) ( $fila['numero'] ?? 0 );
		$d->extension       = (string) ( $fila['extension'] ?? '' );
		return $d;
	}

	/* ---------- Alta, revisiones y baja ---------- */

	/** ¿Son válidos los datos del formulario de alta? */
	public static function datos_validos( string $titulo, string $tipo, string $responsable, string $ambito ): bool {
		return '' !== $titulo && mb_strlen( $titulo ) <= 200
			&& '' !== $responsable && mb_strlen( $responsable ) <= 120
			&& isset( QHD_TIPOS[ $tipo ], QHD_AMBITOS[ $ambito ] );
	}

	/**
	 * Crea el documento con su primera revisión. Si el fichero no se puede guardar,
	 * no queda nada a medias y devuelve null.
	 */
	public static function crear( string $titulo, string $tipo, string $responsable, string $ambito, int $propietario, Fichero $fichero ): ?Documento {
		global $wpdb;
		$ahora = BaseDatos::ahora();
		$wpdb->insert( BaseDatos::tabla( 'documentos' ), array(
			'titulo'      => $titulo,
			'tipo'        => $tipo,
			'responsable' => $responsable,
			'ambito'      => $ambito,
			'propietario' => $propietario,
			'creado'      => $ahora,
			'modificado'  => $ahora,
		) );
		$documento = self::buscar( (int) $wpdb->insert_id );
		if ( ! $documento ) {
			return null;
		}
		if ( ! $documento->anadir_revision( $fichero ) ) {
			$wpdb->delete( BaseDatos::tabla( 'documentos' ), array( 'id' => $documento->id ) );
			return null;
		}
		return $documento;
	}

	/** Guarda una nueva revisión y la marca como vigente. Las anteriores se conservan. */
	public function anadir_revision( Fichero $fichero ): ?Revision {
		global $wpdb;
		$revision = Revision::guardar( $this->id, $fichero );
		if ( ! $revision ) {
			return null;
		}
		$this->revision_actual = $revision->id;
		$this->modificado      = BaseDatos::ahora();
		$wpdb->update( BaseDatos::tabla( 'documentos' ), array( 'revision_actual' => $this->revision_actual, 'modificado' => $this->modificado ), array( 'id' => $this->id ) );
		return $revision;
	}

	/** Borra el documento, sus revisiones y sus ficheros. El registro se conserva. */
	public function eliminar(): void {
		global $wpdb;
		foreach ( $this->revisiones() as $revision ) {
			Almacen::borrar( $revision->fichero );
		}
		$wpdb->delete( BaseDatos::tabla( 'revisiones' ), array( 'documento_id' => $this->id ) );
		$wpdb->delete( BaseDatos::tabla( 'documentos' ), array( 'id' => $this->id ) );
	}

	/* ---------- Datos para mostrar ---------- */

	/** @return Revision[] De la más reciente a la más antigua. */
	public function revisiones(): array {
		return Revision::de_documento( $this->id );
	}

	public function revision_vigente(): ?Revision {
		return Revision::buscar( $this->revision_actual );
	}

	/** Código del título ("PR-CAL-01 Control..." -> "PR-CAL-01"). Vacío si no empieza por un código. */
	public function codigo(): string {
		return $this->partir_titulo()[0];
	}

	/** Título sin el código. */
	public function nombre(): string {
		return $this->partir_titulo()[1];
	}

	public function nombre_tipo(): string {
		return QHD_TIPOS[ $this->tipo ] ?? $this->tipo;
	}

	public function nombre_ambito(): string {
		return QHD_AMBITOS[ $this->ambito ] ?? $this->ambito;
	}

	public function nombre_propietario(): string {
		return Usuario::nombre_de( $this->propietario );
	}

	private function partir_titulo(): array {
		if ( preg_match( '/^([A-Z]{2,3}-[A-Z]{2,4}-\d{2,3})\s+(.+)$/u', $this->titulo, $m ) ) {
			return array( $m[1], $m[2] );
		}
		return array( '', $this->titulo );
	}
}
