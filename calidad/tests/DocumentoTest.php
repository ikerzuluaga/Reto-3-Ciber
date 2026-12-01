<?php
use Villacorrupta\QualityHub\Documento;
use Villacorrupta\QualityHub\Registro;

/** Datos de un documento que no necesitan la base de datos. */
class DocumentoTest extends Prueba {

	private function documento( string $titulo, string $tipo = 'procedimiento', string $ambito = 'calidad' ): Documento {
		$d         = new Documento();
		$d->titulo = $titulo;
		$d->tipo   = $tipo;
		$d->ambito = $ambito;
		return $d;
	}

	public function test_separa_codigo_y_nombre_del_titulo(): void {
		$d = $this->documento( 'PR-CAL-01 Control de la documentación' );
		$this->igual( 'PR-CAL-01', $d->codigo(), 'código' );
		$this->igual( 'Control de la documentación', $d->nombre(), 'nombre' );
		$sin = $this->documento( 'Manual de bienvenida' );
		$this->igual( '', $sin->codigo(), 'sin código' );
		$this->igual( 'Manual de bienvenida', $sin->nombre(), 'el título entero es el nombre' );
	}

	public function test_nombres_de_tipo_y_ambito(): void {
		$d = $this->documento( 'IT-FIN-01 Conciliación', 'instruccion', 'financiera' );
		$this->igual( 'Instrucción', $d->nombre_tipo(), 'tipo' );
		$this->igual( 'Financiera', $d->nombre_ambito(), 'ámbito' );
	}

	public function test_validacion_del_formulario_de_alta(): void {
		$this->cierto( Documento::datos_validos( 'PR-CAL-03 Nuevo', 'procedimiento', 'Calidad', 'calidad' ), 'datos correctos' );
		$malos = array(
			'título vacío'             => array( '', 'procedimiento', 'R', 'calidad' ),
			'título de más de 200'     => array( str_repeat( 'a', 201 ), 'procedimiento', 'R', 'calidad' ),
			'responsable vacío'        => array( 'T', 'procedimiento', '', 'calidad' ),
			'responsable de más de 120' => array( 'T', 'procedimiento', str_repeat( 'r', 121 ), 'calidad' ),
			'tipo inventado'           => array( 'T', 'manual', 'R', 'calidad' ),
			'ámbito inventado'         => array( 'T', 'procedimiento', 'R', 'rrhh' ),
		);
		foreach ( $malos as $que => $datos ) {
			$this->cierto( ! Documento::datos_validos( ...$datos ), $que );
		}
		$this->cierto( Documento::datos_validos( str_repeat( 'á', 200 ), 'registro', 'R', 'administracion' ), '200 caracteres con tildes caben (se cuentan caracteres, no bytes)' );
	}

	public function test_etiquetas_del_registro(): void {
		$this->igual( 'Nueva revisión', Registro::etiqueta( 'revision' ), 'operación conocida' );
		$this->igual( 'otra_cosa', Registro::etiqueta( 'otra_cosa' ), 'operación desconocida se muestra tal cual' );
	}
}
