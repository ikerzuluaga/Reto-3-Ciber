<?php
/**
 * Plugin Name: Villacorrupta - Bastionado
 * Description: Medidas de bastionado de QualityHub según la guía de Desarrollo Seguro. Se carga siempre, sea cual sea el tema activo.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // No se puede abrir este archivo directamente desde el navegador
}

// Ocultar la versión de WordPress (etiqueta meta generator y feeds)
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

// Mensaje de error genérico en el login: no revela si el usuario existe
add_filter( 'login_errors', function () {
    return 'Usuario o contraseña incorrectos.';
} );

// Quitar la versión de WordPress de las direcciones de scripts y estilos (?ver=6.8.2)
function villacorrupta_quitar_version( $src ) {
    global $wp_version;
    if ( $src && strpos( $src, 'ver=' . $wp_version ) !== false ) {
        $src = remove_query_arg( 'ver', $src );
    }
    return $src;
}
add_filter( 'script_loader_src', 'villacorrupta_quitar_version' );
add_filter( 'style_loader_src', 'villacorrupta_quitar_version' );

// Sesión de WordPress: máximo 8 horas, también con "Recuérdame" (por defecto 2 o 14 días)
add_filter( 'auth_cookie_expiration', function () {
	return 8 * HOUR_IN_SECONDS;
} );

// No delatar WordPress en las redirecciones (cabecera X-Redirect-By: WordPress)
add_filter( 'x_redirect_by', '__return_false' );
