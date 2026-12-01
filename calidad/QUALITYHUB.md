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
| `Usuario` | Ficha de un usuario: techo, perfil, acceso. `$usuario->puede('subir')` decide los permisos. Sincroniza el perfil al entrar por Keycloak. |
| `Perfiles` | Reglas de los perfiles: matriz de permisos, techo desde los roles del token, límite al techo. |
| `Acceso` | Control de acceso general: panel de WordPress, API REST, respuesta 403 y avisos. |
| `Documento` | Un documento: alta, listado con filtros, nuevas revisiones, eliminación. |
| `Revision` | Una versión del fichero de un documento: guardado, huella, descarga. |
| `Fichero` | Fichero recibido y su validación (tamaño, extensión, MIME real, contenido). |
| `Validador` (interfaz) | Contrato de los validadores de contenido. |
| `ValidadorPdf`, `ValidadorDocx` | Validación de cada formato. `Fichero` elige el adecuado (polimorfismo). |
| `Almacen` | Almacén privado fuera de la web: nombres aleatorios, permisos 640, rutas seguras. |
| `Registro` | Trazabilidad: apuntar operaciones y consultarlas. |
| `Mensajes` | Mensajes tras una acción (en la URL solo viaja un código de una lista cerrada). |
| `Pagina` | Marco común: cabeceras de seguridad, cabecera con menú, plantilla, errores y utilidades. |
| `Pantallas` | Una pantalla por método (`documentos`, `documento`, `subir`, `usuarios`, `registro`, `acceso`). |
| `Acciones` | Un formulario por método (`subir`, `revisar`, `eliminar`, `descargar`, `permisos`): nonce → permiso → validación → cambio → registro. |

## Flujo de una petición

- **Ver una pantalla** (`/?vista=documento&id=3`): `Plugin` → `Pantallas::atender()` → `Pantallas::documento()`
  comprueba `$usuario->puede('ver')`, carga el `Documento` y sus `Revision`, y `Pagina::mostrar()`
  pinta `plantillas/documento.php`.
- **Enviar un formulario** (`admin-post.php?action=qhd_revisar`): `Plugin` → `Acciones::revisar()`
  comprueba nonce y permiso, crea un `Fichero` desde la subida, lo valida con su `Validador`,
  `Documento::anadir_revision()` lo guarda en el `Almacen`, se apunta en el `Registro` y se vuelve
  a la ficha con un mensaje.

La base de datos no cambia respecto a la versión anterior (mismas tablas y columnas).

## Carga de ejemplos

`ejemplos-qualityhub/cargar-ejemplos.php` usa las mismas clases (`Fichero::desde_disco`,
`Documento::crear`, `anadir_revision`), así que pasa exactamente las mismas validaciones que la subida web.
