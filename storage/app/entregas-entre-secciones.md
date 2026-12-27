# Entregas entre secciones

Fecha: 2026-12-11.
Respaldo Git previo solicitado por el usuario: `4edf9ad`, publicado en `origin/main`.

## Funcionamiento

En la edición del perfil se agregó:
**Permitir préstamos de herramientas y entregas de insumos entre secciones**.

El campo es `perfiles.puede_entregar_entre_secciones`. Por defecto es falso.
No se activó automáticamente para ningún perfil, ni siquiera administradores.
Se mantiene el significado previo de secciones vacías: acceso a todas.

- Desactivado: conserva la restricción de sección del almacén y del trabajador.
- Activado: permite entregar entre las secciones autorizadas al perfil.
- Siempre se requieren los permisos del módulo correspondiente, acceso al
  almacén de origen y acceso a la sección del trabajador.
- El préstamo mantiene su ubicación de origen para descuentos y devoluciones.
- Los movimientos conservan el trabajador, su sección y el almacén de origen.

Para `Almacenista-Tajo`, seleccionar sus secciones y activar el nuevo permiso.
No hace falta cambiar de sección al trabajador ni mover existencias.

## Aplicación segura

- Migración nueva: `2024_01_01_000024_add_cross_section_deliveries_to_perfiles.php`.
- Se ejecutó exclusivamente esa migración en el contenedor `erpbms-app-1`.
- Su `up()` únicamente agrega la columna booleana con valor predeterminado falso.
- Se copiaron modelo de perfil, controladores de perfiles, inventario y préstamos,
  formulario de perfiles y migración al contenedor.
- Se limpió la caché de vistas. No se reconstruyó ni recreó Docker.
- No se ejecutaron `fresh`, `refresh`, rollback ni operaciones de borrado.
- Respaldo previo de los cinco archivos reemplazados y snapshot de perfiles:
  `C:\Users\SERVIDOR\AppData\Local\Temp\opencode\erp-bms-entre-secciones-1797031483117`.
  Este respaldo es del alcance modificado, no un backup completo de SQL Server.
- Comparación antes/después: todos los campos previos de todos los perfiles
  idénticos; todos los nuevos permisos desactivados; conteos de préstamos,
  historial de préstamos, existencias y movimientos sin cambios.

## Pruebas

- 29 pruebas, 288 aserciones satisfactorias del conjunto Almacen.
- Escrituras de prueba aisladas, sin red, con SQLite en memoria.
- Se verifican autorización explícita, revocación, sección ajena del trabajador,
  almacén ajeno, devolución al origen y configuración del permiso desde perfiles.
- Prueba de migración: conserva perfil y préstamo preexistentes y es idempotente.
- GET internos autenticados con SQL Server: edición de perfil, alta de préstamo
  y alta de movimiento HTTP 200; nuevo permiso visible.
- No se registró una entrega real ni se modificaron permisos reales.

## Pendiente

El usuario debe activar el nuevo permiso en los perfiles que decida.
Los cambios de esta tarea aún no tienen un nuevo commit/push.
Para futuras recreaciones de Docker, reconstruir desde el proyecto actualizado
y respaldar antes los archivos persistentes. La imagen anterior sigue obsoleta.
