<?php
/**
 * Gestión de usuarios. Variables: $editar_id, $editado (Usuario|null), $usuarios (Usuario[]), $usuario.
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
?>
<h1>Usuarios</h1>
<p class="sub">El perfil máximo lo decide la organización en Keycloak. Aquí se puede bajar el perfil sin superar ese máximo, asignar los ámbitos de acceso y retirar o devolver el acceso. Cada usuario aparece tras su primer inicio de sesión.</p>
<?php Mensajes::mostrar(); ?>

<?php if ( $editado && $editado->editable_por( $usuario ) ) : ?>
	<form class="hoja estrecha separada" method="post" action="<?php echo esc_url( Pagina::url_formulario() ); ?>">
		<h2 class="sin-margen">Editar a <?php echo esc_html( $editado->nombre ? $editado->nombre : (string) $editado->id ); ?></h2>
		<input type="hidden" name="action" value="qhd_permisos">
		<input type="hidden" name="user_id" value="<?php echo (int) $editado->id; ?>">
		<?php wp_nonce_field( 'qhd_permisos_' . $editado->id ); ?>
		<div class="campo"><label>Perfil máximo</label><?php echo esc_html( Perfiles::nombre( $editado->techo ) ); ?></div>
		<div class="campo">
			<label for="qhd-perfil">Perfil</label>
			<select id="qhd-perfil" name="perfil">
				<?php foreach ( Perfiles::asignables( $editado->techo ) as $p ) : ?>
					<option value="<?php echo esc_attr( $p ); ?>" <?php selected( Perfiles::limitar( $editado->perfil, $editado->techo ), $p ); ?>><?php echo esc_html( Perfiles::nombre( $p ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<fieldset class="campo grupo">
			<legend>Ámbitos de acceso</legend>
			<div class="opciones">
				<?php foreach ( QHD_AMBITOS as $clave => $nombre ) : ?>
					<label><input type="checkbox" name="ambitos[]" value="<?php echo esc_attr( $clave ); ?>" <?php checked( in_array( $clave, $editado->ambitos, true ) ); ?>> <?php echo esc_html( $nombre ); ?></label>
				<?php endforeach; ?>
			</div>
			<p class="ayuda">Documentos que puede consultar y, si es Responsable, subir y revisar. El Responsable de Calidad trabaja con todos los ámbitos.</p>
		</fieldset>
		<div class="campo opciones"><label><input type="checkbox" name="activo" value="1" <?php checked( $editado->activo ); ?>> Acceso activo (si se desmarca, se cierra su sesión al momento)</label></div>
		<div class="botones">
			<button class="btn">Guardar permisos</button>
			<a class="btn btn-sec" href="<?php echo esc_url( Pagina::url( 'usuarios' ) ); ?>">Cancelar</a>
		</div>
	</form>
<?php elseif ( $editar_id ) : ?>
	<p class="msg msg-error" role="alert">Ese usuario no se puede editar aquí: es tu propia cuenta o se gestiona en Keycloak.</p>
<?php endif; ?>

<table class="tabla respons">
	<thead><tr><th>Usuario</th><th>Perfil</th><th>Perfil máximo</th><th>Ámbitos</th><th>Acceso</th><th>Última conexión</th><th></th></tr></thead>
	<tbody>
	<?php foreach ( $usuarios as $u ) : ?>
		<tr>
			<td><strong><?php echo esc_html( $u->nombre ? $u->nombre : '(eliminado)' ); ?></strong><br><span class="tenue"><?php echo esc_html( $u->login ); ?></span></td>
			<td><?php echo esc_html( Perfiles::nombre( Perfiles::limitar( $u->perfil, $u->techo ) ) ); ?></td>
			<td class="tenue"><?php echo esc_html( Perfiles::nombre( $u->techo, 'Ninguno' ) ); ?></td>
			<td><?php echo esc_html( $u->texto_ambitos() ); ?></td>
			<td><?php echo $u->activo ? '<span class="estado estado-ok">Activo</span>' : '<span class="estado estado-no">Retirado</span>'; ?></td>
			<td class="tenue"><?php echo esc_html( Pagina::fecha( $u->ultima_conexion ) ); ?></td>
			<td><?php if ( $u->editable_por( $usuario ) ) : ?><a class="btn btn-sec btn-peq" href="<?php echo esc_url( Pagina::url( 'usuarios', array( 'editar' => $u->id ) ) ); ?>">Editar</a><?php endif; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
