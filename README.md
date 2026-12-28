# Landora

Plataforma web para crear, publicar y medir **landing pages** orientadas a la captación de **leads** (contactos de posibles clientes). Es una versión simplificada de herramientas profesionales como Unbounce: se diseña la página con un editor visual, se publica en su propia dirección, se capturan los datos del formulario y se mide qué campañas funcionan.

Proyecto Intermodular del Ciclo Formativo de Grado Superior en Desarrollo de Aplicaciones Web (DAW) · IES El Cañaveral (Móstoles).

**Demo en producción:** https://landora.714studio.es

## Funcionalidades

- **Usuarios y roles:** login propio, roles de administrador y editor, y gestión de usuarios desde el panel de administración. Cada editor solo ve y modifica sus landings.
- **Editor visual:** secciones de 1 a 3 columnas con titulares, textos, botones, imágenes, vídeos (YouTube, Vimeo o archivo) y formulario configurable (texto, email, teléfono, desplegable, país y consentimiento). Vista móvil, panel de estructura y CSS personalizado. El diseño se guarda como JSON.
- **Publicación:** cada landing tiene su dirección (`/slug`) y se publica o se pasa a borrador con un botón. El servidor convierte el JSON en HTML filtrando cada dato.
- **Captura de leads:** validación en el servidor según los campos definidos en el editor, límite de envíos por minuto, campo trampa antispam y registro de la campaña de origen (UTM).
- **Webhook:** envío de cada lead a otra herramienta (por ejemplo, un CRM), firmado con HMAC-SHA256, con protección SSRF, historial de envíos y reintentos.
- **Analítica:** visitas, visitantes únicos (con una huella anónima diaria, sin guardar la IP), leads y tasa de conversión por día, dispositivo y campaña, con gráficos.
- **Datos personales:** borrado de leads individuales y comando para eliminar los que superan el plazo de conservación.
- **XML:** exportación e importación del diseño de una landing.

## Tecnologías

- PHP 8.4 y Laravel 13
- MySQL (desarrollo) / MariaDB (producción)
- Blade, HTML5, CSS3 y JavaScript sin frameworks
- Chart.js (vía CDN) para los gráficos
- PHPUnit para las pruebas automáticas

## Requisitos

- PHP 8.4 con las extensiones habituales de Laravel (OpenSSL, PDO, pdo_mysql, Mbstring, Tokenizer, XML, DOM, Ctype, cURL, Fileinfo) y `pdo_sqlite` para las pruebas
- Composer
- MySQL 8 o MariaDB 10.6 o superior
- Servidor web Apache o Nginx con la raíz apuntando a la carpeta `public/`

## Instalación en local

1. Clonar el repositorio:
   ```bash
   git clone https://github.com/mop761/landora.git
   cd landora
   ```
2. Instalar las dependencias:
   ```bash
   composer install
   ```
3. Crear el archivo de entorno y la clave de la aplicación:
   ```bash
   copy .env.example .env      # en Linux/macOS: cp .env.example .env
   php artisan key:generate
   ```
4. Crear una base de datos vacía (por ejemplo, `landora`) y poner sus datos en `.env` (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
5. Crear las tablas y los usuarios de prueba:
   ```bash
   php artisan migrate --seed
   ```
   Usuarios de prueba (solo para local): `admin@landora.test` y `editor@landora.test`, con contraseña `password`.
6. Arrancar el servidor de desarrollo:
   ```bash
   php artisan serve
   ```
   y abrir http://127.0.0.1:8000

## Comandos propios

| Comando | Qué hace |
| --- | --- |
| `php artisan landora:admin` | Crea un administrador pidiendo los datos por consola (la contraseña no se muestra). Es la forma de crear el primer usuario en producción. |
| `php artisan landora:limpiar-leads` | Elimina los leads de más de 12 meses. Admite `--meses=N` y `--forzar` (sin confirmación). |
| `php artisan landora:demo <id o slug>` | Genera 30 días de visitas y leads de demostración en una landing. Con `--borrar` los elimina sin tocar los datos reales. |

## Pruebas

```bash
php artisan test
```

Las pruebas unitarias comprueban piezas sueltas (renderizador, validación de leads, slugs, webhook, analítica y XML). Las de integración hacen peticiones reales a la aplicación contra una base de datos SQLite en memoria, que se crea limpia en cada prueba: permisos entre usuarios, captura de leads, validación del diseño, borrado en cascada, privacidad e importación XML. No tocan la base de datos real.

## Despliegue en producción

Resumen de los pasos en un hosting con acceso SSH:

```bash
git clone https://github.com/mop761/landora.git landora
cd landora
composer install --no-dev --optimize-autoloader
cp .env.example .env            # y editar: APP_ENV=production, APP_DEBUG=false, APP_URL, base de datos…
php artisan key:generate --force
php artisan migrate --force
php artisan landora:admin
php artisan optimize
```

Para actualizar: `git pull`, `php artisan migrate --force` (si hay migraciones nuevas) y `php artisan optimize`.

En producción **no** se ejecuta el seeder (crearía usuarios con contraseñas conocidas). El archivo `.env` no está en el repositorio, porque contiene claves.

## Estructura principal

```
app/
  Console/Commands/     Comandos propios (landora:admin, landora:limpiar-leads, landora:demo)
  Http/Controllers/     Controladores (login, landings, analítica, webhook, administración)
  Http/Middleware/      Middleware de roles
  Models/               Modelos Eloquent (User, Landing, Lead, LandingVisit, WebhookDelivery)
  Support/              Lógica propia: renderizador, validación de leads y del diseño, slugs,
                        webhook, analítica, visitas y XML
database/migrations/    Estructura de la base de datos
public/js/editor.js     Editor visual
resources/views/        Vistas Blade
routes/web.php          Rutas
tests/                  Pruebas automáticas (Unit y Feature)
```

## Autor

Mario Ortega Porras · Modalidad libre · IES El Cañaveral.
