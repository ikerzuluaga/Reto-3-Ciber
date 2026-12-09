<?php
/**
 * Formulario de subida. Variables: $usuario, $ambitos (ámbitos en los que puede subir).
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
?>
<h1>Subir documento</h1>
<p class="sub">El ámbito indica a qué área pertenece el documento. Solo puedes subir documentos de tus ámbitos.</p>
<?php Mensajes::mostrar(); ?>
<?php if ( ! $ambitos ) : ?>
	<p class="msg msg-error" role="alert">No tienes ningún ámbito asignado. Pídelo al Responsable de Calidad.</p>
<?php else : ?>
<form class="hoja estrecha" method="post" action="<?php echo esc_url( Pagina::url_formulario() ); ?>" enctype="multipart/form-data">
	<input type="hidden" name="action" value="qhd_subir">
	<?php wp_nonce_field( 'qhd_subir' ); ?>
	<div class="campo">
		<label for="qhd-titulo">Título</label>
		<input id="qhd-titulo" type="text" name="titulo" maxlength="200" class="ancho" required>
		<p class="ayuda">Empieza por el código, por ejemplo: IT-CAL-02 Calibración de equipos.</p>
	</div>
	<div class="campo dos-campos">
		<div><label for="qhd-tipo">Tipo</label>
			<select id="qhd-tipo" name="tipo" required>
				<?php foreach ( QHD_TIPOS as $clave => $nombre ) : ?><option value="<?php echo esc_attr( $clave ); ?>"><?php echo esc_html( $nombre ); ?></option><?php endforeach; ?>
			</select></div>
		<div><label for="qhd-ambito">Ámbito</label>
			<select id="qhd-ambito" name="ambito" required>
				<?php foreach ( $ambitos as $clave ) : ?><option value="<?php echo esc_attr( $clave ); ?>"><?php echo esc_html( QHD_AMBITOS[ $clave ] ); ?></option><?php endforeach; ?>
			</select></div>
	</div>
	<div class="campo">
		<label for="qhd-responsable">Responsable del documento</label>
		<input id="qhd-responsable" type="text" name="responsable" maxlength="120" value="<?php echo esc_attr( $usuario->nombre ); ?>" class="ancho" required>
	</div>
	<div class="campo">
		<label for="qhd-fichero">Fichero</label>
		<input id="qhd-fichero" type="file" name="fichero" accept="<?php echo esc_attr( '.' . implode( ',.', array_keys( QHD_FORMATOS ) ) ); ?>" required>
		<p class="ayuda"><?php echo esc_html( QHD_FORMATOS_TEXTO ); ?>, máximo 10 MB. Se rechazan ficheros con macros, scripts, objetos incrustados o vínculos externos.</p>
	</div>
	<button class="btn">Subir documento</button>
</form>
<?php endif; ?>
