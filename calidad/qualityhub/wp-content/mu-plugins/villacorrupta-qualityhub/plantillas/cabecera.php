<?php
/**
 * Cabecera común. Variables: $titulo, $css, $menu, $activa, $usuario (Usuario), $wp_user (WP_User).
 */
namespace Villacorrupta\QualityHub;

defined( 'ABSPATH' ) || exit;
$perfil = $usuario->perfil_efectivo();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $titulo ); ?> · QualityHub</title>
<style><?php echo $css; // phpcs:ignore -- hoja de estilos propia, leída del disco. ?></style>
</head>
<body>
<a class="salto" href="#contenido">Saltar al contenido</a>
<header class="cab">
	<div class="cab-in">
		<a class="marca" href="<?php echo esc_url( Pagina::url() ); ?>">QualityHub <small>Villacorrupta</small></a>
		<?php if ( $wp_user->exists() ) : ?>
		<nav class="nav" aria-label="Principal">
			<?php foreach ( $menu as $vista => $texto ) : ?>
				<a href="<?php echo esc_url( Pagina::url( $vista ) ); ?>"<?php echo $vista === $activa ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $texto ); ?></a>
			<?php endforeach; ?>
		</nav>
		<div class="quien">
			<a class="yo" href="<?php echo esc_url( Pagina::url( 'acceso' ) ); ?>" title="Mi acceso"<?php echo 'acceso' === $activa ? ' aria-current="page"' : ''; ?>><strong><?php echo esc_html( $wp_user->display_name ); ?></strong><?php echo $perfil ? ' · ' . esc_html( Perfiles::nombre( $perfil ) ) : ''; ?></a>
			<form class="salir-form" method="post" action="<?php echo esc_url( Pagina::url_formulario() ); ?>">
				<input type="hidden" name="action" value="qhd_salir">
				<?php wp_nonce_field( 'qhd_salir' ); ?>
				<button class="salir">Cerrar sesión</button>
			</form>
		</div>
		<?php endif; ?>
	</div>
</header>
<main id="contenido">
