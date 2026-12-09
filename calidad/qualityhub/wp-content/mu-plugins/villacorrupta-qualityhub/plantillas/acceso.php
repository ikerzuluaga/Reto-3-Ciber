<?php
/**
 * Mi acceso. Variables: $usuario.
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
$perfil = $usuario->perfil_efectivo();
?>
<h1>Mi acceso</h1>
<p class="sub">Qué puedes hacer en QualityHub y de dónde viene.</p>
<div class="hoja estrecha">
	<dl class="datos">
		<dt>Perfil</dt><dd class="perfil-dato"><?php echo esc_html( Perfiles::nombre( $perfil ) ); ?></dd>
		<dt>Perfil máximo</dt><dd><?php echo esc_html( Perfiles::nombre( $usuario->techo, 'Ninguno' ) ); ?> <span class="tenue">(lo asigna la organización en Keycloak)</span></dd>
		<?php if ( $usuario->es_documental() ) : ?>
			<dt>Ámbitos</dt><dd><?php echo esc_html( Perfiles::nombres_ambitos( $usuario->ambitos_efectivos() ) ); ?> <span class="tenue">(los asigna el Responsable de Calidad)</span></dd>
		<?php endif; ?>
		<dt>Puedes</dt><dd><?php echo esc_html( Perfiles::DESCRIPCION[ $perfil ] ?? 'Ninguna acción sobre documentos' ); ?></dd>
		<dt>Última conexión</dt><dd><?php echo esc_html( Pagina::fecha( $usuario->ultima_conexion ) ); ?></dd>
	</dl>
</div>
<?php if ( 'admin_tecnico' === $perfil || current_user_can( 'manage_options' ) ) : ?>
	<div class="hoja estrecha nota">
		<p>Como Administrador técnico gestionas la plataforma, pero no tienes acceso a los documentos.</p>
		<a class="btn btn-sec" href="<?php echo esc_url( admin_url() ); ?>">Ir al panel de administración</a>
	</div>
<?php endif; ?>
