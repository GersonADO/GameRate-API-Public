# GameRate API en Render Free

## Variables del servicio web

Configurar estos valores en Environment de Render. Los marcadores entre `<...>`
deben sustituirse en Render, nunca guardarse con credenciales reales en Git.

| Variable | Valor |
| --- | --- |
| `APP_NAME` | `GameRate` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | `<secreto nuevo de Laravel, base64 de 32 bytes>` |
| `APP_URL` | `<URL HTTPS real del servicio Render, sin barra final>` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | `<URL interna real de PostgreSQL de Render>` |
| `LOG_CHANNEL` | `stderr` |
| `CACHE_STORE` | `database` |
| `SESSION_DRIVER` | `database` |
| `QUEUE_CONNECTION` | `sync` |
| `MAIL_MAILER` | `log` |

Crear una clave nueva una sola vez, por ejemplo con este comando PHP independiente
de Laravel, que no carga el entorno ni conecta a una base de datos:

```sh
php -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;'
```

Guardar la salida como secreto `APP_KEY` en Render y conservarla entre reinicios y
despliegues. No publicar la salida ni generar claves en el arranque. El Dockerfile
ya establece `SESSION_SECURE_COOKIE=true` y usa `PORT=10000` como valor de respaldo;
Render puede proporcionar `PORT`.

Usar PostgreSQL en la misma región para su URL interna. No copiar variables de
bases locales. Dejar sin definir `DB_CACHE_CONNECTION`,
`DB_CACHE_LOCK_CONNECTION` y `SESSION_CONNECTION` para que caché y sesiones usen
la conexión predeterminada `pgsql`; conservar también los nombres de tabla por
defecto.

## HTTPS, proxy y Sanctum

Render termina TLS antes de enviar HTTP al contenedor. En producción,
`bootstrap/app.php` usa el mecanismo oficial `trustProxies` de Laravel 13 con
`at: ['REMOTE_ADDR']` y solo `Request::HEADER_X_FORWARDED_PROTO`.
Esto permite reconocer HTTPS y generar enlaces HTTPS a partir de la petición.
Las URLs del disco público usan `APP_URL`, que el entrypoint exige HTTPS.

`REMOTE_ADDR` selecciona el intermediario inmediato dinámicamente; no es una
lista de IP verificadas de Render. Esta configuración presupone que el tráfico
HTTP de producción llega por el ingress de Render, que establece el protocolo
reenviado, sin exponer Apache directamente a Internet. Si cambia esa topología,
se deben configurar las IP/CIDR verificadas del proxy. No se confía en
`X-Forwarded-Host`, `X-Forwarded-For`, `X-Forwarded-Port`,
`X-Forwarded-Prefix` ni `Forwarded`. Fuera de producción no se activa esta confianza.

Se mantienen `CGIPassAuth On` de Apache y las reglas de `public/.htaccess` que
preservan `Authorization` y `X-XSRF-Token`, necesarios para los mecanismos de
autenticación existentes. No cambia la configuración de Sanctum.

## Arranque y migraciones

1. El entrypoint valida `PORT`, producción, debug desactivado, `APP_URL` HTTPS,
   clave de 32 bytes, conexión `pgsql` y estructura de `DB_URL` (esquema
   PostgreSQL, host, usuario y nombre de base), sin imprimir secretos.
2. Prepara permisos, directorios y el enlace `public/storage`; valida Apache.
3. Solo con `APP_ENV=production` y `DB_CONNECTION=pgsql`, ejecuta:

   ```sh
   php artisan migrate --database=pgsql --force --no-interaction
   ```

4. Con `set -eu`, cualquier error de validación o migración detiene el arranque;
   Apache solo se inicia después del éxito.

Las migraciones son incrementales: Laravel registra las aplicadas y ejecuta solo
las pendientes. El primer arranque crea el esquema. No se ejecutan durante
`docker build`, no se ejecutan seeders y no se usan comandos de recreación,
reversión o limpieza ni herramientas del entorno de testing. El arranque rechaza
otros entornos o conexiones antes de llegar a Artisan. `DB_URL` debe apuntar
exclusivamente a la base de producción prevista.

Para esta entrega se contempla una única instancia; evitar despliegues o
ejecuciones manuales simultáneos de migraciones sobre la misma base.

## Tablas disponibles

| Uso | Tabla | Migración existente |
| --- | --- | --- |
| Caché y bloqueos | `cache`, `cache_locks` | `0001_01_01_000001_create_cache_table.php` |
| Sesiones | `sessions` | `0001_01_01_000000_create_users_table.php` |
| Tokens Sanctum | `personal_access_tokens` | `2026_10_29_023843_create_personal_access_tokens_table.php` |

Estas migraciones usan Schema Builder compatible con PostgreSQL. No hacen falta
migraciones adicionales para `CACHE_STORE=database` o `SESSION_DRIVER=database`.
`QUEUE_CONNECTION=sync` ejecuta los trabajos en el proceso actual, sin worker.

## Imágenes y almacenamiento temporal

El Dockerfile configura `upload_max_filesize=2M` y `post_max_size=8M` en
`$PHP_INI_DIR/conf.d/gamerate.ini`. Se mantienen las validaciones de imágenes:
JPG/JPEG, PNG y WebP, máximo `2048` KiB; los avatares conservan también su
validación de decodificación.

Las portadas siguen en `storage/app/public`, accesibles mediante `public/storage`.
El sistema de archivos de Render Free es efímero: los archivos subidos pueden
perderse con reinicios, redespliegues o reemplazos de instancia aunque sus rutas
sigan en PostgreSQL. Es una limitación aceptada para esta entrega escolar.
No se integra almacenamiento externo.

## Antes del primer despliegue

- Publicar los cambios revisados cuando se autorice y crear los servicios de
  Render en una tarea posterior.
- Configurar las variables anteriores con la URL HTTPS y la URL interna reales,
  y una `APP_KEY` nueva y estable.
- Construir y probar la imagen cuando haya un motor Docker disponible, o revisar
  el build de Render; las comprobaciones estáticas no sustituyen ese build.
- En el primer arranque, revisar los logs de migraciones y Apache; después
  comprobar `/up`, autenticación Sanctum y URLs HTTPS de respuestas e imágenes.
- Planificar la recarga manual de imágenes si se pierde el almacenamiento efímero.
