<?php
// Confianza en la CA de laboratorio solo para las llamadas a Keycloak.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
add_filter( 'http_request_args', function ( $args, $url ) {
    if ( 0 === strpos( $url, 'https://10.11.0.79:8081/' ) ) {
        $args['sslcertificates'] = WP_CONTENT_DIR . '/certs/lab-ca.crt';
    }
    return $args;
}, 10, 2 );
