<?php
/**
 * Ficha de un documento. Variables: $documento, $revisiones (Revision[]), $vigente (Revision|null),
 * $historial (filas del registro), $usuario.
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
$puede_descargar = $usuario->puede( 'descargar' );
?>
<a class="btn btn-sec btn-peq volver" href="<?php echo esc_url( Pagina::url( 'documentos' ) ); ?>">← Volver a documentos</a>
<?php Mensajes::mostrar(); ?>
<div class="ficha">
	<div>
		<?php if ( $documento->codigo() ) : ?><p class="ficha-cod"><?php echo esc_html( $documento->codigo() ); ?></p><?php endif; ?>
		<h1><?php echo esc_html( $documento->nombre() ); ?></h1>
		<p class="sub"><?php echo esc_html( $documento->nombre_tipo() ); ?> · <?php echo Pagina::etiqueta_ambito( $documento->ambito ); // phpcs:ignore ?></p>

		<h2>Revisiones</h2>
		<table class="tabla respons">
			<thead><tr><th>Revisión</th><th>Fecha</th><th>Autor</th><th>Formato</th><th>Huella SHA-256</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $revisiones as $r ) : ?>
				<tr>
					<td><strong>Rev. <?php echo (int) $r->numero; ?></strong><?php echo $r->es_vigente( $documento ) ? '<span class="sello">VIGENTE</span>' : ''; ?></td>
					<td class="tenue"><?php echo esc_html( Pagina::fecha( $r->creado ) ); ?></td>
					<td><?php echo esc_html( $r->nombre_autor() ); ?></td>
					<td><?php echo esc_html( strtoupper( $r->extension ) . ' · ' . $r->tamano_legible() ); ?></td>
					<td class="hash" title="<?php echo esc_attr( $r->sha256 ); ?>"><?php echo esc_html( substr( $r->sha256, 0, 16 ) ); ?>…</td>
					<td><?php if ( $puede_descargar ) : ?><a class="btn btn-sec btn-peq" href="<?php echo esc_url( $r->url_descarga() ); ?>">Descargar</a><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2>Historial</h2>
		<table class="tabla respons">
			<thead><tr><th>Fecha</th><th>Usuario</th><th>Operación</th><th>Detalle</th></tr></thead>
			<tbody>
			<?php foreach ( $historial as $h ) : ?>
				<tr>
					<td class="tenue"><?php echo esc_html( Pagina::fecha( $h['fecha'] ) ); ?></td>
					<td><?php echo esc_html( $h['usuario'] ); ?></td>
					<td><?php echo esc_html( Registro::etiqueta( $h['operacion'] ) ); ?></td>
					<td><?php echo esc_html( $h['detalle'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<aside class="lateral">
		<div class="hoja">
			<h2>Datos</h2>
			<dl class="datos">
				<dt>Responsable</dt><dd><?php echo esc_html( $documento->responsable ); ?></dd>
				<dt>Subido por</dt><dd><?php echo esc_html( $documento->nombre_propietario() ); ?></dd>
				<dt>Creado</dt><dd><?php echo esc_html( Pagina::fecha( $documento->creado ) ); ?></dd>
				<dt>Actualizado</dt><dd><?php echo esc_html( Pagina::fecha( $documento->modificado ) ); ?></dd>
			</dl>
			<?php if ( $vigente && $puede_descargar ) : ?>
				<a class="btn btn-ancho" href="<?php echo esc_url( $vigente->url_descarga() ); ?>">Descargar revisión vigente</a>
			<?php endif; ?>
		</div>

		<?php if ( $usuario->puede( 'revisar' ) ) : ?>
			<div class="hoja">
				<h2>Nueva revisión</h2>
				<form method="post" action="<?php echo esc_url( Pagina::url_formulario() ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="qhd_revisar">
					<input type="hidden" name="id" value="<?php echo (int) $documento->id; ?>">
					<?php wp_nonce_field( 'qhd_revisar_' . $documento->id ); ?>
					<div class="campo">
						<label for="qhd-rev">Fichero (máx. 10 MB)</label>
						<input id="qhd-rev" type="file" name="fichero" accept="<?php echo esc_attr( '.' . implode( ',.', array_keys( QHD_FORMATOS ) ) ); ?>" required>
						<p class="ayuda"><?php echo esc_html( QHD_FORMATOS_TEXTO ); ?>. La revisión anterior se conserva.</p>
					</div>
					<button class="btn">Guardar revisión</button>
				</form>
			</div>
		<?php endif; ?>

		<?php if ( $usuario->puede( 'eliminar' ) ) : ?>
			<div class="hoja hoja-peligro">
				<h2>Eliminar</h2>
				<form method="post" action="<?php echo esc_url( Pagina::url_formulario() ); ?>">
					<input type="hidden" name="action" value="qhd_eliminar">
					<input type="hidden" name="id" value="<?php echo (int) $documento->id; ?>">
					<?php wp_nonce_field( 'qhd_eliminar_' . $documento->id ); ?>
					<div class="campo opciones"><label><input type="checkbox" name="confirmar" value="1"> Confirmo que quiero eliminar el documento y todas sus revisiones</label></div>
					<button class="btn btn-peligro">Eliminar documento</button>
				</form>
			</div>
		<?php endif; ?>
	</aside>
</div>
