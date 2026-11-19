# Instalación en el cliente (Windows + Laragon)

Guía para dejar el sistema funcionando en la PC servidor del supermercado.
Las cajas se conectan por la red local con el navegador (`http://<ip-del-servidor>`).

## 1. Preparar la PC servidor

1. Instalar **Laragon Full** (incluye Apache, PHP 8.2+ y MySQL 8).
2. Copiar la carpeta del sistema a `C:\laragon\www\SUPERMERCADO`.
   **No** copiar `.env`, `storage\logs\*.log`, `storage\app\backups\*` ni la base de datos de desarrollo.
3. Fijar una **IP estática** a la PC servidor (p. ej. `192.168.1.10`) y abrir el puerto 80 en el firewall de Windows.

## 2. Base de datos

En HeidiSQL (Laragon → Base de datos), crear la base y un usuario propio (no usar `root`):

```sql
CREATE DATABASE supermercado CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'supermercado'@'localhost' IDENTIFIED BY '<contraseña-segura>';
GRANT ALL PRIVILEGES ON supermercado.* TO 'supermercado'@'localhost';
FLUSH PRIVILEGES;
```

## 3. Configuración (.env)

```powershell
cd C:\laragon\www\SUPERMERCADO
copy .env.production.example .env
```

Completar en `.env` todo lo marcado con `<...>`:

| Variable | Valor |
|---|---|
| `APP_URL` | IP del servidor, p. ej. `http://192.168.1.10` |
| `DB_PASSWORD` | la contraseña del paso 2 |
| `ADMIN_EMAIL` / `ADMIN_DEFAULT_PASSWORD` | correo y clave inicial del dueño |
| `MYSQLDUMP_PATH` | ruta exacta, p. ej. `C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe` |
| `BACKUP_COPY_PATH` | carpeta en **otro disco o USB**, p. ej. `D:\Respaldos` |

`APP_DEBUG` debe quedar en `false` y `APP_ENV` en `production`.

## 4. Instalar

```powershell
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

`db:seed` crea los roles (Administrador, Supervisor, Cajero, Inventario) y el administrador con `ADMIN_EMAIL`.
**No** ejecutar `DemoDataSeeder` en el cliente.

> Después de cualquier cambio en `.env`, volver a ejecutar `php artisan config:cache`.

## 5. Tareas programadas (obligatorio)

Sin esto **no** se reenvían los e-CF en contingencia ni se hace el respaldo diario.

Programador de tareas de Windows → *Crear tarea*:

- **General:** "Ejecutar tanto si el usuario inició sesión como si no" y "Ejecutar con los privilegios más altos".
- **Desencadenador:** diariamente, repetir cada **1 minuto** durante **indefinidamente**.
- **Acción:** programa `C:\laragon\bin\php\<versión>\php.exe`,
  argumentos `artisan schedule:run`,
  iniciar en `C:\laragon\www\SUPERMERCADO`.

Verificar con `php artisan schedule:list`: deben aparecer `ecf:process` (cada minuto) y `backup:run` (diario).

Laragon debe iniciar con Windows (Laragon → Preferencias → *Run Laragon when Windows starts* y *Start All automatically*).

## 6. Primer ingreso (como administrador)

1. Entrar con `ADMIN_EMAIL` y cambiar la contraseña (menú de usuario → Perfil).
2. **Empresa:** nombre, **RNC**, dirección, logo, pie del ticket. Activar *Usar comprobantes fiscales*.
   Si emite e-CF: proveedor **HTTP (PSFE)**, URL y clave del PSFE, ambiente `prod`.
3. **Cajas:** la instalación ya crea la **Caja 1 (C01)**. Crear solo las adicionales (Caja 2 con código C02, etc.).
   También vienen creadas las categorías *GENERAL* (productos) y *GASTOS GENERALES*.
4. **Comprobantes (NCF):** registrar los rangos autorizados por la DGII de **B01, B02 y B04** (o E31, E32, E34).
   Sin B04/E34 no se pueden hacer devoluciones. Si compra a informales (agricultores, carniceros sin RNC),
   registrar también **B11** (comprobante de compras) y **B13** (gastos menores).
5. **Usuarios:** crear cajeros y supervisores con su rol.
6. **Productos:** importar desde CSV (Productos → Importar) o crearlos. Para empacados, agregar las
   **presentaciones** (Caja x24, Paquete x6) con su código de barras. Para carnes/quesos, unidad base **Libra**.
   Si vende al por mayor: llenar *Precio por mayor* y *Desde (cantidad)* en el producto, y marcar a los
   colmados/negocios como **Cliente mayorista**. Las **Ofertas** (precio especial, 2x1, 3 por X) se crean en Inventario → Ofertas.
7. Si hay balanza de etiquetas: Empresa → Balanza, y usar el *probador de etiquetas* con una etiqueta real.
8. **Respaldos:** pulsar *Crear respaldo ahora* y confirmar que aparece también en `BACKUP_COPY_PATH`.

## 7. Prueba antes de abrir

Con un cajero: abrir turno → vender (efectivo con cambio, tarjeta) → anular con supervisor → devolución →
cerrar turno y verificar que el cuadre dé diferencia 0. Imprimir el ticket en la impresora real (80 mm).

## Pre-cuentas

En la caja, **F9** imprime una *pre-cuenta* ("NO ES FACTURA") con los precios y un QR. No cobra, no lleva NCF
y no mueve inventario. Para cobrarla, se escanea el QR o se escribe el número (`PC-45`) en el campo de escaneo:
el carrito se llena con los precios de hoy y se cobra como cualquier venta, con su NCF. Vencen a los 3 días
(`POS_QUOTE_VALID_DAYS`). El supervisor las ve y anula en Ventas → Pre-cuentas.

## Operación mensual

- Antes del día 15: Reportes → **Libros para el Contador** → descargar el libro de ventas, el de compras y gastos,
  el inventario al cierre y los **606, 607 y 608** del mes anterior, y entregarlos al contador.
  (El inventario al cierre se guarda solo el día 1 a las 12:05 a.m.; la tarea programada debe estar activa.)
- Después de presentarlos: Empresa → *Cierre de período fiscal* → poner el último día del mes declarado.
- Revisar la campana de notificaciones: avisa de NCF por agotarse/vencer, e-CF sin enviar o rechazados y respaldos.

## Sin internet (facturación electrónica)

Se puede vender sin internet: la factura se imprime y queda en **contingencia**. La caja muestra
cuántas están pendientes y el sistema las envía solas cuando vuelve la conexión (reintenta durante
`ECF_RETRY_HOURS`, 72 horas por defecto). Si pasan más días sin señal, con internet pulsar
**Facturación Electrónica → Procesar pendientes ahora**: envía todas, incluso las fuera de plazo.
La contable revisa el resultado en **Reportes → Envío de e-CF a la DGII** (se puede bajar en Excel).
Toda factura emitida se envía; si alguna salió mal, se corrige con una nota de crédito.

## Restaurar un respaldo

En el **Símbolo del sistema (cmd)**, no en PowerShell (PowerShell no acepta el signo `<`):

```bat
"C:\laragon\bin\mysql\<versión>\bin\mysql.exe" -u supermercado -p supermercado < D:\Respaldos\backup_AAAA-MM-DD_HH-MM-SS.sql
```

Hacerlo en una PC de prueba primero al menos una vez, para confirmar que los respaldos sirven.
