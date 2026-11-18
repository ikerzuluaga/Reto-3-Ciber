<?php
// Tabla de traducción: rol de Keycloak => rol de WordPress.
// El orden importa: gana el primero que coincida (de más a menos privilegio).
const VC_ROLES = array(
	'calidad-admin'  => 'administrator',
	'calidad-editor' => 'editor',
	'calidad-autor'  => 'author',
	'calidad-lector' => 'subscriber',
);

// Recibe el usuario de WordPress y los datos del token ($claim).
function vc_aplicar_rol( $user, $claim ) {
	$roles = isset( $claim['roles'] ) && is_array( $claim['roles'] ) ? $claim['roles'] : array();
	foreach ( VC_ROLES as $rol_kc => $rol_wp ) {
		if ( in_array( $rol_kc, $roles, true ) ) {
			$user->set_role( $rol_wp );   // sustituye el rol que tuviera
			return;
		}
	}
	$user->set_role( '' );                // sin rol de calidad: sin permisos
}

// El plugin OIDC avisa en dos momentos: usuario ya existente y usuario recién creado.
add_action( 'openid-connect-generic-update-user-using-current-claim', 'vc_aplicar_rol', 10, 2 );
add_action( 'openid-connect-generic-user-create', 'vc_aplicar_rol', 10, 2 );
