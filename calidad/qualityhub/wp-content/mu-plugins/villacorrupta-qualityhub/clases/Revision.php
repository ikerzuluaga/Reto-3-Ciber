<?php
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;

/**
 * Una versión del fichero de un documento (tabla qhd_revisiones).
 */
class Revision {

	public int $id;
	public int $documento_id;
	public int $numero;
	public string $fichero;          // Nombre aleatorio dentro del almacén.
	public string $nombre_original;
	public string $extension;
	public string $mime;
	public int $tamano;
	public string $sha256;
	public int $autor;
	public string $creado;

	public static function buscar( int $id ): ?Revision {
		global $wpdb;
		if ( ! $id ) {
			return null;
		}
		$fila = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BaseDatos::tabla( 'revisiones' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $fila ? self::desde_fila( $fila ) : null;
	}

	/** @return Revision[] De la más reciente a la más antigua. */
	public static function de_documento( int $documento_id ): array {
		global $wpdb;
		$filas = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . BaseDatos::tabla( 'revisiones' ) . ' WHERE documento_id = %d ORDER BY numero DESC', $documento_id ), ARRAY_A );
		return array_map( array( self::class, 'desde_fila' ), $filas );
	}

	/** Guarda el fichero en el almacén y crea la fila con el siguiente número de revisión. */
	public static function guardar( int $documento_id, Fichero $f ): ?Revision {
		global $wpdb;
		$fichero = Almacen::guardar( $f );
		if ( ! $fichero ) {
			return null;
		}
		$numero = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(numero) FROM ' . BaseDatos::tabla( 'revisiones' ) . ' WHERE documento_id = %d', $documento_id ) );
		$ok     = $wpdb->insert( BaseDatos::tabla( 'revisiones' ), array(
			'documento_id'    => $documento_id,
			'numero'          => $numero,
			'fichero'         => $fichero,
			'nombre_original' => mb_substr( $f->nombre, 0, 200 ),
			'extension'       => $f->extension,
			'mime'            => $f->mime,
			'tamano'          => $f->tamano,
			'sha256'          => hash_file( 'sha256', Almacen::ruta( $fichero ) ),
			'autor'           => get_current_user_id(),
			'creado'          => BaseDatos::ahora(),
		) );
		if ( ! $ok ) {
			Almacen::borrar( $fichero );
			return null;
		}
		return self::buscar( (int) $wpdb->insert_id );
	}

	private static function desde_fila( array $fila ): Revision {
		$r                  = new self();
		$r->id              = (int) $fila['id'];
		$r->documento_id    = (int) $fila['documento_id'];
		$r->numero          = (int) $fila['numero'];
		$r->fichero         = (string) $fila['fichero'];
		$r->nombre_original = (string) $fila['nombre_original'];
		$r->extension       = (string) $fila['extension'];
		$r->mime            = (string) $fila['mime'];
		$r->tamano          = (int) $fila['tamano'];
		$r->sha256          = (string) $fila['sha256'];
		$r->autor           = (int) $fila['autor'];
		$r->creado          = (string) $fila['creado'];
		return $r;
	}

	/** Ruta en el almacén (null si el nombre no es uno generado por el plugin). */
	public function ruta(): ?string {
		return Almacen::ruta( $this->fichero );
	}

	public function es_vigente( Documento $documento ): bool {
		return $this->id === $documento->revision_actual;
	}

	public function nombre_autor(): string {
		return Usuario::nombre_de( $this->autor );
	}

	public function tamano_legible(): string {
		return size_format( $this->tamano, 1 );
	}

	/** Enlace de descarga firmado con nonce. */
	public function url_descarga(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=qhd_descargar&rev=' . $this->id ), 'qhd_descargar_' . $this->id );
	}

	/** Nombre del fichero descargado, construido por el servidor: título + revisión + extensión. */
	public function nombre_descarga( Documento $documento ): string {
		return sanitize_file_name( remove_accents( $documento->titulo ) ) . '_rev' . $this->numero . '.' . $this->extension;
	}
}
