# Corrección del registro de préstamos

Fecha: 2026-12-07
Proyecto: `G:\Desarrollos\ERP BMS`
Contenedor: `erpbms-app-1`

## Causa confirmada

La aplicación activa tenía una versión anterior del módulo. Su servicio de
préstamos omitía `ubicacion_id` al insertar y su modelo tampoco permitía
asignarlo. SQL Server ya tenía el esquema multi-almacén, con esa columna
obligatoria. El código del proyecto local ya contemplaba esa ubicación.

## Corrección aplicada

- Sincronizados 22 archivos de inventario/préstamos y sus rutas con el proyecto.
- Verificado que las diferencias de rutas fuera de estos módulos eran nulas.
- Limpiadas las cachés de rutas y vistas.
- No se cambiaron tablas ni registros de negocio.
- No se desplegaron los cambios pendientes de viáticos.
- Respaldo previo de los archivos existentes y manifiesto:
  `C:\Users\SERVIDOR\AppData\Local\Temp\opencode\erp-bms-prestamos-backup-1796670160192`

## Pruebas

- PHPUnit: **25 pruebas, 249 aserciones, todas satisfactorias**.
- Ejecutadas en un contenedor aislado, sin red y con SQLite en memoria.
- Se agregaron dos regresiones en `tests/Feature/AlmacenTest.php`:
  - El préstamo toma la ubicación de la existencia, no una ubicación manipulada
    enviada desde el formulario.
  - Un préstamo sin stock suficiente no deja registros parciales.
- La prueba existente verifica devolución a la ubicación original e historial.
- En el contenedor activo, usando SQL Server y solicitudes GET internas
  autenticadas: listado, formulario, historial, búsqueda de herramientas e
  inventario respondieron HTTP 200.
- Sintaxis PHP verificada en controlador, servicios, modelo de préstamo y rutas.
- `git diff --check` sin errores.

No se registró un préstamo real en SQL Server; las pruebas de escritura usaron
la base aislada.

## Persistencia del despliegue

La sincronización corrige el contenedor activo y el código local ya contiene la
versión correcta. No se reconstruyó la imagen, para no desplegar otros cambios
pendientes ni recrear un contenedor sin volúmenes.

Antes de recrearlo se debe reconstruir la imagen desde este proyecto y
respaldar los archivos persistentes de `storage`. Recrearlo con la imagen
anterior volvería a introducir el código antiguo.
