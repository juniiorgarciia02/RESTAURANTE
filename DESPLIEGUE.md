# Despliegue del sistema de restaurante

Guía para instalar el sistema en el servidor del restaurante (Linux recomendado;
también funciona en Windows con Laragon).

## Requisitos

- PHP 8.2+ con extensiones: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`,
  `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `gd` (PDF)
- MySQL 8 o MariaDB 10.6+ (y `mysqldump` para los respaldos)
- Composer 2
- Servidor web (Nginx o Apache) apuntando a la carpeta `public/`
- HTTPS (certificado SSL) si se accede fuera de la red local

## Instalación

```bash
git clone <repositorio> restaurante
cd restaurante
composer install --no-dev --optimize-autoloader

cp .env.example .env
#   APP_ENV=production
#   APP_DEBUG=false            <- obligatorio en producción
#   APP_URL=https://...
#   DB_* con un usuario de MySQL propio (no root)
#   ADMIN_DEFAULT_PASSWORD=una-clave-segura
php artisan key:generate

php artisan migrate --force
php artisan db:seed --force          # roles, admin, caja 1 y categorías por defecto

php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Permisos de escritura para el usuario del servidor web en `storage/` y
`bootstrap/cache/`.

**No ejecutar** `DemoDataSeeder` en el servidor del cliente.

## Tarea programada (obligatoria para e-CF)

Reintenta los e-CF en contingencia y consulta su estado cada minuto.

Linux (`crontab -e` del usuario del servidor web):

```
* * * * * cd /ruta/restaurante && php artisan schedule:run >> /dev/null 2>&1
```

Windows: Programador de tareas, cada 1 minuto:
`php C:\ruta\restaurante\artisan schedule:run`

## Después de instalar

1. Entrar con `admin@admin.com` y la clave de `ADMIN_DEFAULT_PASSWORD`; cambiarla.
2. *Empresa*: razón social, RNC, dirección, NCF y opciones del restaurante.
3. *Comprobantes (NCF)*: registrar los rangos autorizados (B01, B02, B04... o E31, E32, E34).
4. *Cajas*: crear las cajas físicas.
5. *Usuarios*: crear cajeros y supervisores.
6. *Configuración del restaurante*: crear áreas, mesas, grupos de modificadores y asignarlos a platos.
7. *Productos*: crear platos/bebidas/insumos, definir estaciones y cargar recetas.
8. Para e-CF: *Empresa* > conector PSFE (URL y clave), ambiente "Pruebas"
   hasta completar la certificación; luego "Producción".

## Actualizar a una nueva versión

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # permisos nuevos
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

Hacer un respaldo (*Administración > Respaldos*) antes de cada actualización.
