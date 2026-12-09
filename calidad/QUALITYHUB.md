# QualityHub · estructura del código

QualityHub es un mu-plugin de WordPress (`qualityhub/wp-content/mu-plugins/`) escrito con
programación orientada a objetos, en el espacio de nombres `Villacorrupta\QualityHub`.
Cada clase está en su propio fichero dentro de `villacorrupta-qualityhub/clases/` y se carga sola
(autoload) la primera vez que se usa.

```
villacorrupta-qualityhub.php        carga config.php, registra el autoload y llama a Plugin::iniciar()
villacorrupta-qualityhub/
├── config.php                      constantes: almacén, tamaño máximo, formatos, ámbitos, tipos, perfiles
├── clases/
├── plantillas/                     HTML de cada pantalla (sin lógica de negocio)
└── assets/qualityhub.css           hoja de estilos (autorizada en la CSP por su huella SHA-256)
```

## Clases

| Clase | Qué hace |
|---|---|
| `Plugin` | Engancha cada clase a WordPress (hooks). Es el índice del plugin. |
| `BaseDatos` | Nombres de las tablas `qhd_*` y su creación/actualización. |
| `Usuario` | Ficha de un usuario: techo, perfil, ámbitos y acceso. `$usuario->puede('subir')` decide los permisos y `$usuario->puede_en('revisar', $ambito)` los limita a sus ámbitos. Sincroniza el perfil al entrar por Keycloak. |
| `Perfiles` | Reglas de los perfiles: matriz de permisos, techo desde los roles del token, límite al techo y ámbitos de cada perfil. |
| `Acceso` | Control de acceso general: panel de WordPress, API REST, respuesta 403 y avisos. |
| `Documento` | Un documento: alta, listado con filtros, nuevas revisiones, eliminación. |
| `Revision` | Una versión del fichero de un documento: guardado, huella, descarga. |
| `Fichero` | Fichero recibido y su validación (tamaño, extensión, MIME real, contenido). Elige el validador con su tabla `VALIDADORES`. |
| `Validador` (interfaz) | Contrato de los validadores de contenido: `comprobar($ruta)`. |
| `ValidadorPdf` | PDF: cabecera y final correctos, sin JavaScript, acciones automáticas ni adjuntos. |
| `ValidadorComprimido` (abstracta) | Base de los formatos que son un zip: límite de entradas, bomba zip y ejecutables dentro. Cada hija define `prohibido()` y `revisar_estructura()`. |
| `ValidadorDocx`, `ValidadorXlsx` | Word y Excel: estructura correcta, sin macros, objetos incrustados ni ActiveX; en Excel, además, sin vínculos ni conexiones a datos externos. |
| `ValidadorOpenDocument` (abstracta) → `ValidadorOdt`, `ValidadorOds` | LibreOffice: entrada `mimetype` del tipo correcto, sin macros Basic/Scripts, objetos incrustados ni eventos que lancen scripts. |
| `Almacen` | Almacén privado fuera de la web: nombres aleatorios, permisos 640, rutas seguras. |
| `Registro` | Trazabilidad: apuntar operaciones y consultarlas. |
| `Mensajes` | Mensajes tras una acción (en la URL solo viaja un código de una lista cerrada). |
| `Pagina` | Marco común: cabeceras de seguridad, cabecera con menú, plantilla, errores y utilidades. |
| `Pantallas` | Una pantalla por método (`documentos`, `documento`, `subir`, `usuarios`, `registro`, `acceso`). |
| `Acciones` | Un formulario por método (`subir`, `revisar`, `eliminar`, `descargar`, `permisos`): nonce → permiso → validación → cambio → registro. |

## Flujo de una petición

- **Ver una pantalla** (`/?vista=documento&id=3`): `Plugin` → `Pantallas::atender()` → `Pantallas::documento()`
  comprueba `$usuario->puede('ver')` y que el documento sea de uno de sus ámbitos, carga el `Documento` y sus `Revision`, y `Pagina::mostrar()`
  pinta `plantillas/documento.php`.
- **Enviar un formulario** (`admin-post.php?action=qhd_revisar`): `Plugin` → `Acciones::revisar()`
  comprueba nonce, permiso y ámbito del documento, crea un `Fichero` desde la subida, lo valida con su `Validador`,
  `Documento::anadir_revision()` lo guarda en el `Almacen`, se apunta en el `Registro` y se vuelve
  a la ficha con un mensaje.

## Ámbitos de acceso

Cada documento pertenece a un ámbito (Calidad, Financiera o Administración, en `QHD_AMBITOS`). El Responsable
de Calidad asigna a cada usuario sus ámbitos de acceso en la pantalla **Usuarios**:

| Perfil | Qué hace con los ámbitos |
|---|---|
| Usuario | Consulta y descarga solo los documentos de sus ámbitos |
| Responsable | Consulta, sube y añade revisiones solo en sus ámbitos |
| Responsable de Calidad | Trabaja con todos los ámbitos, sin necesidad de asignarlos |
| Administrador técnico | Sin acceso a documentos |

Un usuario nuevo no tiene ámbitos hasta que se le asignan (mínimo privilegio). El listado, la ficha, la descarga,
la subida y las revisiones lo comprueban en el servidor: fuera de su ámbito se responde 403 y se apunta en el
registro (`denegado`, motivo `fuera_de_ambito`). Los cambios de ámbitos quedan en el registro con el antes y el después.

Los ámbitos de cada usuario se guardan en la columna `ambitos` de `qhd_usuarios` (ya existía; no hay cambios de tablas).

## Carga de ejemplos

`ejemplos-qualityhub/cargar-ejemplos.php` usa las mismas clases (`Fichero::desde_disco`,
`Documento::crear`, `anadir_revision`), así que pasa exactamente las mismas validaciones que la subida web.

## Pruebas

`calidad/tests/` (fuera de la carpeta pública de WordPress). Se ejecutan sin WordPress ni base de datos:

```bash
php calidad/tests/ejecutar.php
```

La CI de GitHub las lanza en cada push. Los ficheros de prueba (buenos y maliciosos) se generan en una
carpeta temporal durante la ejecución: en el repositorio no se guarda ningún fichero malicioso.

| Fichero | Qué comprueba |
|---|---|
| `PerfilesTest.php` | La matriz completa de permisos (4 perfiles × 7 acciones), el techo que llega de Keycloak y que el perfil nunca lo supera. |
| `AmbitosTest.php` | Ámbitos de acceso: el Responsable solo modifica y el Usuario solo consulta documentos de sus ámbitos, el Responsable de Calidad trabaja con todos, sin ámbitos no se ve nada, el listado solo pide documentos de sus ámbitos y las acciones lo comprueban en el servidor. |
| `UsuarioTest.php` | Perfil efectivo, acceso retirado, perfil manipulado en la base de datos, admin técnico sin documentos y quién puede editar a quién. |
| `FicheroTest.php` | PDF con JavaScript, `/Launch`, adjuntos o acciones automáticas; DOCX y XLSX con macros, objetos incrustados, ActiveX o ejecutables; XLSX con vínculos, conexiones o consultas externas; `.xlsm` disfrazado; ODT/ODS con macros, scripts, objetos o eventos, o de otro tipo; ficheros disfrazados (texto, `.exe` o PHP con extensión `.pdf`); extensiones prohibidas; bomba zip; tamaño. |
| `AlmacenTest.php` | Que el almacén solo acepta los nombres aleatorios del plugin (sin recorrido de directorios ni extensiones peligrosas). |
| `DocumentoTest.php` | Separación de código y nombre, validación del formulario de alta y etiquetas del registro. |
| `EstructuraTest.php` | Análisis estático del código: todos los ficheros bloquean el acceso directo, cada clase en su fichero y espacio de nombres, plantillas sin acceso a la petición ni a la base de datos, sin funciones peligrosas (`eval`, `exec`, `unserialize`…), consultas con `prepare()` y plantillas sin estilos en línea ni JavaScript (CSP). |

Las pruebas se validaron quitando a propósito cada una de las 19 reglas de detección de los validadores:
en todos los casos alguna prueba falla. Durante su desarrollo detectaron un fallo real, ya corregido: la expresión
que comprueba los nombres del almacén aceptaba un salto de línea al final.

## Formatos admitidos

PDF, DOCX, XLSX, ODT y ODS (los que nombra la especificación), máximo 10 MB. La lista está en `config.php`
(`QHD_FORMATOS`) y de ahí la toman el almacén, los mensajes y los formularios. Para añadir un formato:
su línea en `QHD_FORMATOS`, una clase que implemente `Validador` y su entrada en `Fichero::VALIDADORES`.
