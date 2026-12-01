<?php
/**
 * Clase base de las pruebas: cada método que empieza por "test_" es una prueba.
 * Las comprobaciones lanzan una excepción si fallan; el ejecutor las cuenta.
 */
abstract class Prueba {

	protected function igual( $esperado, $obtenido, string $que ): void {
		if ( $esperado !== $obtenido ) {
			throw new FalloPrueba( sprintf( '%s: se esperaba %s y se obtuvo %s', $que, var_export( $esperado, true ), var_export( $obtenido, true ) ) );
		}
	}

	protected function cierto( bool $condicion, string $que ): void {
		if ( ! $condicion ) {
			throw new FalloPrueba( $que );
		}
	}

	/** Se ejecuta antes de cada prueba (opcional). */
	public function preparar(): void {}

	/** Se ejecuta después de cada prueba (opcional). */
	public function limpiar(): void {}
}

class FalloPrueba extends Exception {}
