<?php
/**
 * Listado de documentos. Variables: $filtros, $documentos (Documento[]), $ambitos (ámbitos del usuario), $usuario.
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
?>
<div class="fila-titulo">
	<div>
		<h1>Documentos</h1>
		<p class="sub">Documentación del sistema de gestión de la calidad. Siempre se descarga la revisión vigente salvo que elijas otra.</p>
	</div>
	<?php if ( $usuario->puede( 'subir' ) && $ambitos ) : ?>
		<a class="btn" href="<?php echo esc_url( Pagina::url( 'subir' ) ); ?>">Subir documento</a>
	<?php endif; ?>
</div>
<?php Mensajes::mostrar(); ?>

<form class="filtros" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search">
	<input type="hidden" name="vista" value="documentos">
	<select name="ambito" aria-label="Ámbito">
		<option value="">Todos mis ámbitos</option>
		<?php foreach ( $ambitos as $clave ) : ?>
			<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $filtros['ambito'], $clave ); ?>><?php echo esc_html( QHD_AMBITOS[ $clave ] ); ?></option>
		<?php endforeach; ?>
	</select>
	<select name="tipo" aria-label="Tipo">
		<option value="">Todos los tipos</option>
		<?php foreach ( QHD_TIPOS as $clave => $nombre ) : ?>
			<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $filtros['tipo'], $clave ); ?>><?php echo esc_html( $nombre ); ?></option>
		<?php endforeach; ?>
	</select>
	<input type="search" name="buscar" value="<?php echo esc_attr( $filtros['buscar'] ); ?>" placeholder="Buscar por título o responsable" aria-label="Buscar">
	<button class="btn btn-sec">Filtrar</button>
</form>

<table class="tabla respons">
	<thead><tr><th>Código</th><th>Documento</th><th>Ámbito</th><th>Responsable</th><th>Revisión</th><th>Actualizado</th></tr></thead>
	<tbody>
	<?php if ( ! $documentos ) : ?>
		<tr><td class="vacia" colspan="6"><?php echo $ambitos ? 'No hay documentos con estos filtros.' : 'No tienes ningún ámbito asignado. Pídelo al Responsable de Calidad.'; ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $documentos as $d ) : ?>
		<tr>
			<td class="codigo"><?php echo esc_html( $d->codigo() ); ?></td>
			<td class="doc"><a href="<?php echo esc_url( Pagina::url_documento( $d->id ) ); ?>"><?php echo esc_html( $d->nombre() ); ?></a><br><span class="tenue"><?php echo esc_html( $d->nombre_tipo() . ' · ' . strtoupper( $d->extension ) ); ?></span></td>
			<td><?php echo Pagina::etiqueta_ambito( $d->ambito ); // phpcs:ignore -- escapado en la función. ?></td>
			<td><?php echo esc_html( $d->responsable ); ?></td>
			<td>Rev. <?php echo (int) $d->numero; ?></td>
			<td class="tenue"><?php echo esc_html( Pagina::fecha( $d->modificado ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
