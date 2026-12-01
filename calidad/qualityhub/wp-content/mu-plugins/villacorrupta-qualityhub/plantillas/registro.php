<?php
/**
 * Registro de actividad. Variables: $operacion (filtro), $operaciones, $eventos.
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
?>
<h1>Registro de actividad</h1>
<p class="sub">Últimos 200 eventos: subidas, descargas, revisiones, eliminaciones, cambios de permisos y accesos denegados.</p>
<form class="filtros" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<input type="hidden" name="vista" value="registro">
	<select name="operacion" aria-label="Operación">
		<option value="">Todas las operaciones</option>
		<?php foreach ( $operaciones as $o ) : ?><option value="<?php echo esc_attr( $o ); ?>" <?php selected( $operacion, $o ); ?>><?php echo esc_html( Registro::etiqueta( $o ) ); ?></option><?php endforeach; ?>
	</select>
	<button class="btn btn-sec">Filtrar</button>
</form>
<table class="tabla respons">
	<thead><tr><th>Fecha</th><th>Usuario</th><th>Operación</th><th>Detalle</th><th>IP</th></tr></thead>
	<tbody>
	<?php if ( ! $eventos ) : ?><tr><td class="vacia" colspan="5">No hay eventos.</td></tr><?php endif; ?>
	<?php foreach ( $eventos as $h ) : ?>
		<tr>
			<td class="tenue"><?php echo esc_html( Pagina::fecha( $h['fecha'] ) ); ?></td>
			<td><?php echo esc_html( $h['usuario'] ); ?></td>
			<td><?php echo esc_html( Registro::etiqueta( $h['operacion'] ) ); ?></td>
			<td><?php echo esc_html( $h['detalle'] ); ?></td>
			<td class="tenue"><?php echo esc_html( $h['ip'] ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
