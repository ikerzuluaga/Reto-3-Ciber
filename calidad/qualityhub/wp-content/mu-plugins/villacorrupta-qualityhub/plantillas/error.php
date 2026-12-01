<?php
/**
 * Página de error. Variables: $titulo, $texto, $volver (URL o vacío).
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
?>
<div class="hoja estrecha aviso">
	<h1><?php echo esc_html( $titulo ); ?></h1>
	<p class="sub"><?php echo esc_html( $texto ); ?></p>
	<?php if ( $volver ) : ?>
		<a class="btn btn-sec volver" href="<?php echo esc_url( $volver ); ?>">← Volver a QualityHub</a>
	<?php endif; ?>
</div>
