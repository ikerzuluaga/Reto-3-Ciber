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
