# LibreApp — Biblioteca Virtual

**Estudiante:** Juan Pablo Medina Saldarriaga

**Repositorio GitHub:** https://github.com/pablomedinasalda-blip/LibreApp

**Aplicación en producción:** https://libreapp.website

---

## 1. Descripción general

LibreApp es una aplicación web desarrollada con Laravel 12 para la gestión de una biblioteca virtual.

Permite administrar libros, autores, categorías y préstamos. Los usuarios pueden consultar el catálogo, buscar libros y solicitar préstamos, mientras que los administradores pueden gestionar el inventario y controlar las solicitudes.

El proyecto incorpora una API REST versionada, autenticación mediante Laravel Sanctum, autorización basada en roles y políticas, validación de datos, documentación OpenAPI e integración con servicios externos.

### 1.1 Arquitectura

LibreApp tiene dos aplicaciones que comparten el mismo backend y la misma base de datos:

| Componente | Repositorio | Función |
|---|---|---|
| **LibreApp Web** (este repositorio) | `pablomedinasalda-blip/LibreApp` | Aplicación web (Blade) y API REST `/api/v1` en un único proyecto Laravel |
| **LibreApp Mobile** | `pablomedinasalda-blip/LibreApp-Mobile` | App en Python + Flet (escritorio y Android) que solo usa la API |

```text
Navegador ──(sesión web)──┐
                          ├──► Laravel 12 en Render (Docker) ──► TiDB Cloud (MySQL)
App móvil ──(token Bearer)┘            │
                                       ├──► Backblaze B2 (portadas, bucket privado)
                                       ├──► Resend (correo) · Better Stack (logs) · Sentry (errores)
                                       └──► API Colombia (departamentos)
```

- La web y la API usan los mismos modelos, políticas y reglas de negocio, así que un cambio hecho desde la app móvil se ve de inmediato en la web y al revés.
- La web autentica con sesión y protección CSRF (Laravel Breeze). La API autentica con tokens de Laravel Sanctum.

## 2. Tecnologías utilizadas

- **PHP 8.2:** lenguaje de programación.
- **Laravel 12:** framework backend.
- **MySQL / TiDB:** gestión de base de datos.
- **Laravel Breeze:** autenticación de la aplicación web.
- **Laravel Sanctum:** autenticación de la API mediante tokens.
- **Blade:** motor de plantillas.
- **Tailwind CSS y CSS:** estilos de la interfaz.
- **HTML y JavaScript:** desarrollo frontend.
- **Vite:** compilación de recursos frontend.
- **Composer:** gestión de dependencias PHP.
- **Node.js y npm:** gestión de dependencias JavaScript.
- **Pest:** pruebas automatizadas.
- **Docker:** imagen de producción y entorno local (`compose.local.yaml`).
- **Render:** alojamiento de la aplicación.
- **TiDB Cloud:** base de datos de producción.
- **Backblaze B2:** almacenamiento de portadas.
- **Bruno:** pruebas y documentación de solicitudes HTTP.
- **Scramble:** generación de documentación OpenAPI.
- **Git y GitHub:** control de versiones.

## 3. Funcionalidades principales

### 3.1 Usuarios

- Registro e inicio de sesión.
- Consulta del catálogo de libros.
- Búsqueda por título, ISBN o autor.
- Consulta de detalles y disponibilidad.
- Solicitud de préstamos.
- Consulta de los préstamos propios y de su historial.
- Gestión de la cuenta y recuperación de contraseña.

### 3.2 Administradores

- Crear, consultar, actualizar y eliminar libros.
- Gestionar autores.
- Gestionar categorías.
- Aprobar o rechazar solicitudes de préstamo.
- Registrar devoluciones.
- Consultar información general de la biblioteca en el panel principal.
- Consultar el historial de cada préstamo.
- Administrar el inventario de ejemplares.

### 3.3 Reglas de préstamos

- Cada usuario puede tener máximo tres préstamos activos o vencidos.
- Las solicitudes tienen un plazo inicial de 15 días.
- Los préstamos comienzan en estado `pending`.
- Al aprobar una solicitud, el préstamo pasa a `active` y se descuenta un ejemplar disponible.
- Al registrar una devolución, el préstamo pasa a `returned` y se incrementa la disponibilidad.
- No se pueden aprobar solicitudes si el libro está inactivo o no tiene ejemplares disponibles.
- Solo se pueden actualizar préstamos pendientes.
- Solo se pueden eliminar préstamos pendientes o rechazados.
- Los préstamos activos cuya fecha de devolución ya pasó se marcan como `overdue` automáticamente (ver 6.12).
- Cada cambio de estado se registra en el historial del préstamo (`loan_events`), tanto desde la web como desde la API.
- Las operaciones críticas utilizan transacciones y bloqueos para proteger la integridad del inventario.

## 4. Base de datos

En producción se utiliza TiDB, compatible con MySQL.

Las principales tablas son:

| Tabla | Descripción |
|---|---|
| `users` | Usuarios y roles |
| `authors` | Información de autores |
| `categories` | Categorías de libros |
| `books` | Información e inventario de libros |
| `loans` | Solicitudes y registros de préstamos |
| `loan_events` | Historial de cambios de estado de cada préstamo |
| `personal_access_tokens` | Tokens de la API (Sanctum) |

Además están las tablas estándar de Laravel (`sessions`, `cache`, `jobs`, `password_reset_tokens`, `migrations`).

### Relaciones principales

- Un autor puede tener muchos libros.
- Una categoría puede tener muchos libros.
- Cada libro pertenece a un autor y una categoría.
- Un usuario puede tener múltiples préstamos.
- Un libro puede estar asociado a múltiples préstamos.
- Un préstamo tiene muchos eventos de historial; cada evento puede indicar el usuario que actuó.

### Conexión con TiDB Cloud

TiDB es compatible con MySQL, así que se usa el driver `mysql` de Laravel con conexión TLS:

```env
DB_CONNECTION=mysql
DB_HOST=<host de TiDB Cloud>
DB_PORT=4000
DB_DATABASE=<base de datos>
DB_USERNAME=<usuario>
DB_PASSWORD=<contraseña>
MYSQL_ATTR_SSL_CA=/var/www/html/certs/isrgrootx1.pem
```

`certs/isrgrootx1.pem` es el certificado público de la autoridad ISRG Root X1, con el que se valida el certificado del servidor TiDB. No es un secreto. La imagen Docker ya define `MYSQL_ATTR_SSL_CA` con esa ruta. Los valores reales solo se configuran en Render.

Para desarrollo se usa una base MySQL local. Nunca se debe conectar el entorno local a la base de producción.

## 5. Instalación y ejecución local

### 5.1 Requisitos previos

- PHP 8.2 o superior.
- Composer.
- Node.js y npm.
- MySQL o una base de datos compatible.
- Git.

### 5.2 Clonar el repositorio

```bash
git clone https://github.com/pablomedinasalda-blip/LibreApp.git
cd LibreApp
```

### 5.3 Instalar dependencias

```bash
composer install
npm install
```

### 5.4 Configurar el entorno

Crear el archivo `.env` (no se versiona):

```bash
cp .env.example .env        # Linux / macOS
copy .env.example .env      # Windows
```

Configurar los datos de conexión:

```env
APP_NAME=LibreApp
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=libreapp
DB_USERNAME=root
DB_PASSWORD=
```

Los valores deben ajustarse a la configuración local.

**Variables de entorno.** Ninguna tiene valores reales en el repositorio:

| Grupo | Variables |
|---|---|
| Aplicación | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` |
| Base de datos | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MYSQL_ATTR_SSL_CA` (solo TiDB) |
| Sesión y caché | `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` |
| Correo (Resend) | `MAIL_MAILER`, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` |
| Portadas (Backblaze B2) | `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` |
| Registros y errores | `LOG_STACK`, `LOG_LEVEL`, `BETTER_STACK_SOURCE_TOKEN`, `BETTER_STACK_SOURCE_ENDPOINT`, `SENTRY_LARAVEL_DSN` |

Sin las variables de B2 la aplicación funciona, pero no puede subir ni mostrar portadas.

**Alternativa con Docker.** `compose.local.yaml` levanta la misma imagen de producción con una base MySQL local, en `http://127.0.0.1:8080`:

```bash
cp .env.docker.example .env.docker   # completar APP_KEY y contraseñas locales
docker compose -f compose.local.yaml up -d --build
```

### 5.5 Generar la clave de aplicación

```bash
php artisan key:generate
```

### 5.6 Ejecutar migraciones

Crear previamente la base de datos y ejecutar:

```bash
php artisan migrate
```

### 5.7 Compilar recursos frontend

```bash
npm run build
```

### 5.8 Iniciar la aplicación

```bash
php artisan serve
```

Para desarrollo frontend, ejecutar en otra terminal:

```bash
npm run dev
```

Abrir:

http://127.0.0.1:8000

## 6. API REST

LibreApp cuenta con una API REST organizada bajo el prefijo de versión `/api/v1`.

### 6.1 Direcciones base

**Producción:**

```text
https://libreapp.website/api/v1
```

**Desarrollo local:**

```text
http://127.0.0.1:8000/api/v1
```

Las respuestas utilizan JSON.

### 6.2 Autenticación con Laravel Sanctum

La API utiliza tokens Bearer para proteger las rutas privadas.

Flujo de autenticación:

1. Enviar las credenciales mediante `POST /login`.
2. Recibir el token de acceso.
3. Enviar el token en las solicitudes protegidas.
4. Consultar los datos del usuario autenticado mediante `GET /me`.
5. Cerrar sesión mediante `POST /logout`.

Encabezado de autenticación:

```http
Authorization: Bearer <TOKEN>
Accept: application/json
```

La duración configurada para los tokens es de 10.080 minutos, equivalentes a siete días.

La aplicación también programa la limpieza de tokens vencidos mediante:

```bash
php artisan sanctum:prune-expired --hours=24
```

### 6.3 Endpoints de autenticación

| Método | Endpoint | Descripción | Acceso |
|---|---|---|---|
| POST | `/login` | Iniciar sesión y obtener token | Público |
| POST | `/logout` | Cerrar sesión e invalidar el token actual | Autenticado |
| GET | `/me` | Consultar usuario autenticado | Autenticado |

El inicio de sesión tiene un límite de cinco solicitudes por minuto.

### 6.4 Endpoints de libros

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/books` | Listar libros |
| POST | `/books` | Crear libro |
| GET | `/books/{book}` | Consultar un libro |
| PUT/PATCH | `/books/{book}` | Actualizar libro |
| DELETE | `/books/{book}` | Eliminar libro |

**Parámetros de consulta de libros:**

| Parámetro | Descripción |
|---|---|
| `search` | Buscar por título, ISBN o autor |
| `category_id` | Filtrar por categoría |
| `author_id` | Filtrar por autor |
| `active` | Filtrar por estado activo o inactivo; solo administrador |
| `available` | Mostrar libros con ejemplares disponibles cuando sea `true` |
| `sort` | `title`, `year`, `created_at`, `copies_available` o `isbn` |
| `direction` | `asc` o `desc` |
| `per_page` | Cantidad de registros por página |

La paginación utiliza 15 registros por defecto, con mínimo de 1 y máximo de 100.

Cada libro incluye `cover_url`. Para las portadas del bucket privado es una URL firmada temporal (60 minutos); si la portada es externa, es la URL original. Para cambiar la portada desde la API se envía `multipart/form-data` con `POST /books/{book}` y `_method=PATCH` (jpg, jpeg, png o webp; máximo 2 MB).

Los lectores solamente pueden consultar libros activos. Las operaciones de creación, actualización y eliminación están reservadas al administrador.

### 6.5 Endpoints de categorías

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/categories` | Listar categorías |
| POST | `/categories` | Crear categoría |
| GET | `/categories/{category}` | Consultar categoría |
| PUT/PATCH | `/categories/{category}` | Actualizar categoría |
| DELETE | `/categories/{category}` | Eliminar categoría |

**Parámetros de consulta:**

| Parámetro | Descripción |
|---|---|
| `search` | Buscar por nombre o slug |
| `per_page` | Cantidad de registros por página |

La respuesta incluye el conteo de libros asociados a cada categoría.

Las operaciones de escritura están reservadas al administrador. No se permite eliminar categorías que tengan libros asociados.

### 6.6 Endpoints de préstamos

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/loans` | Listar préstamos |
| POST | `/loans` | Crear solicitud |
| GET | `/loans/{loan}` | Consultar préstamo |
| PUT/PATCH | `/loans/{loan}` | Actualizar solicitud pendiente |
| DELETE | `/loans/{loan}` | Eliminar solicitud pendiente o rechazada |
| POST | `/loans/{loan}/approve` | Aprobar solicitud |
| POST | `/loans/{loan}/reject` | Rechazar solicitud |
| POST | `/loans/{loan}/return` | Registrar devolución |
| GET | `/loans/{loan}/events` | Historial del préstamo |

**Parámetros de consulta:**

| Parámetro | Descripción |
|---|---|
| `search` | Notas, título o ISBN del libro y, para el administrador, nombre o correo del usuario |
| `user_id` | Filtrar por usuario; solo administrador |
| `book_id` | Filtrar por libro |
| `category_id` | Filtrar por la categoría del libro |
| `status` | Filtrar por estado |
| `date_field` | `created_at`, `loan_date`, `due_date` o `return_date`, con `date_from` y `date_to` (`AAAA-MM-DD`) |
| `sort` | `id`, `created_at`, `loan_date`, `due_date`, `return_date` o `status` |
| `direction` | `asc` o `desc` |
| `per_page` | Cantidad de registros por página |

Los parámetros no válidos responden **422**. Cada préstamo incluye la categoría y el autor de su libro.

Estados permitidos:

- `pending`
- `active`
- `overdue`
- `returned`
- `rejected`

Los lectores solamente pueden consultar y gestionar sus propios préstamos, según las reglas de autorización. El administrador puede consultar los préstamos de todos los usuarios y ejecutar las operaciones administrativas.

### 6.7 Resumen de la biblioteca

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/resumen` | Consultar estadísticas generales |

Incluye:

- Cantidad total de libros.
- Libros activos e inactivos.
- Ejemplares disponibles y totales.
- Cantidad de categorías.
- Préstamos agrupados por estado.
- Cantidad total de usuarios y administradores.
- Total de autores y libros sin ejemplares disponibles.
- Libros por categoría (`books_by_category`).
- Préstamos de los últimos 6 meses (`loans_by_month`): todos para el administrador y solo los propios para el lector.
- Datos del usuario (`me`): sus préstamos por estado, el límite de 3 préstamos activos y sus próximas devoluciones.
- Préstamos y libros recientes (`recent_loans`, `recent_books`).

### 6.8 API pública de departamentos

| Método | Endpoint | Acceso |
|---|---|---|
| GET | `/departamentos` | Público |

Este endpoint consume la API externa de API Colombia y devuelve información de los departamentos colombianos.

La respuesta incluye:

- Identificador.
- Nombre.
- Descripción.
- Capital.
- Municipios.
- Población.
- Superficie.

La respuesta también informa el origen de los datos y el total de departamentos recuperados.

### 6.9 Autores

| Método | Endpoint | Acceso |
|---|---|---|
| GET | `/authors` | Autenticado (`search`, `per_page`; incluye `books_count`) |
| GET | `/authors/{author}` | Autenticado |
| POST | `/authors` | Administrador |
| PUT/PATCH | `/authors/{author}` | Administrador |
| DELETE | `/authors/{author}` | Administrador. Responde **409** si el autor tiene libros |

### 6.10 Usuarios

`GET /users` (solo administrador): listado con `search`, `role` y `per_page`, incluye `loans_count`. Se usa para filtrar préstamos por usuario.

### 6.11 Historial de préstamos

`GET /loans/{loan}/events` devuelve la cronología del préstamo (mismos permisos que consultarlo): `created`, `updated`, `approved`, `rejected`, `returned` y `overdue`, con el estado anterior y nuevo, la descripción, el usuario que actuó (`null` si fue el sistema) y la fecha. Las acciones realizadas desde la web también se registran.

### 6.12 Préstamos vencidos

Los préstamos activos cuya fecha de devolución ya pasó se marcan como `overdue` y se registra el evento correspondiente:

- Comando `php artisan loans:mark-overdue`, programado cada hora en `routes/console.php`.
- Como Render Free no ofrece tareas programadas, el middleware `SyncOverdueLoans` ejecuta la misma actualización en las peticiones web y API, como máximo una vez cada 10 minutos.

## 7. Integración con APIs públicas

### 7.1 API Colombia

**URL externa:**

```text
https://api-colombia.com/api/v1/Department
```

**Método:** GET.

La integración está implementada en:

```text
app/Services/ApiColombiaService.php
```

Características:

- Consumo mediante el cliente HTTP de Laravel.
- Solicitud con formato JSON.
- Tiempo de espera de 10 segundos.
- Tres intentos de solicitud con intervalo de 300 milisegundos.
- Validación de la estructura de la respuesta.
- Almacenamiento en caché durante 24 horas.
- Transformación de los datos recibidos.
- Manejo controlado de errores.

Cuando el servicio externo no está disponible, Laravel registra el error y responde con HTTP `503`.

### 7.2 Open-Meteo

También se exploró y probó la API pública Open-Meteo mediante solicitudes guardadas en Bruno.

La colección de solicitudes se encuentra en:

```text
apis-publicas/
```

Open-Meteo se utilizó como API pública adicional para explorar solicitudes HTTP, parámetros y respuestas JSON.

La integración implementada dentro de Laravel corresponde a API Colombia.

## 8. Validaciones y manejo de respuestas

La API utiliza Laravel Form Requests para validar los datos recibidos.

Clases implementadas:

- `StoreBookRequest`
- `UpdateBookRequest`
- `StoreAuthorRequest`
- `UpdateAuthorRequest`
- `StoreCategoryRequest`
- `UpdateCategoryRequest`
- `StoreLoanRequest`
- `UpdateLoanRequest`

Entre las validaciones se encuentran:

- Campos obligatorios y opcionales.
- Tipos de datos.
- Longitud máxima de campos.
- Existencia de categorías, autores, libros y otros registros relacionados.
- Unicidad de ISBN y slug.
- Cantidades de ejemplares.
- Formatos y tamaño de imágenes.
- Estados permitidos de los préstamos.

### Códigos HTTP utilizados

| Código | Significado |
|---|---|
| 200 | Solicitud procesada correctamente |
| 201 | Recurso creado |
| 401 | Usuario no autenticado |
| 403 | Operación no autorizada |
| 404 | Recurso no encontrado |
| 409 | Conflicto con el estado o las relaciones del recurso |
| 422 | Error de validación |
| 429 | Límite de solicitudes excedido |
| 503 | Servicio externo no disponible |

## 9. Seguridad y autorización

La aplicación utiliza autenticación y autorización mediante mecanismos de Laravel.

### Roles

- `admin`: administrador.
- `reader`: lector.

### Políticas de autorización

Se implementaron las siguientes políticas:

- `BookPolicy`
- `AuthorPolicy`
- `CategoryPolicy`
- `LoanPolicy`

Las políticas controlan las operaciones según el rol y la propiedad de los recursos.

Reglas principales:

- Solo el administrador puede crear, actualizar y eliminar libros.
- Solo el administrador puede crear, actualizar y eliminar categorías y autores.
- Solo el administrador puede consultar el listado de usuarios (`GET /users`).
- Los lectores consultan libros activos.
- Los lectores solo pueden consultar y gestionar sus propios préstamos.
- Solo el administrador puede aprobar o rechazar préstamos y registrar devoluciones.

Otras medidas:

- Autenticación mediante Sanctum.
- Protección de rutas privadas con `auth:sanctum` en la API, y con `auth` y `role:admin` en la web: el lector recibe **403** en la gestión de libros, autores y categorías.
- Las rutas de la API tienen nombres propios (`api.v1.*`), así que los enlaces de la web nunca apuntan a la API.
- Validación mediante Form Requests.
- Limitación de solicitudes al inicio de sesión.
- Protección CSRF en la aplicación web.
- Uso de variables de entorno para credenciales.
- Configuración de producción con `APP_DEBUG=false` y HTTPS.

## 10. Documentación de la API con Scramble

El proyecto utiliza Scramble para generar documentación OpenAPI a partir de las rutas y estructuras de Laravel.

Rutas disponibles:

**Documentación interactiva:**

```text
https://libreapp.website/docs/api
```

**Documento OpenAPI JSON:**

```text
https://libreapp.website/docs/api.json
```

En producción, el acceso a la documentación está protegido mediante la autorización `viewApiDocs` para administradores.

### 10.1 API v2

La API v2 está disponible sin modificar ni retirar el contrato v1.

**Direcciones de producción:**

- Base v1: `https://libreapp.website/api/v1`
- Base v2: `https://libreapp.website/api/v2`
- Documentación interactiva v1: `https://libreapp.website/docs/api`
- OpenAPI v1: `https://libreapp.website/docs/api.json`
- Documentación interactiva v2: `https://libreapp.website/docs/api-v2`
- OpenAPI v2: `https://libreapp.website/docs/api-v2.json`

La primera operación publicada en v2 es `GET /books` (requiere token Sanctum). Su respuesta utiliza una estructura con `data`, `type`, `id`, `attributes`, `relationships`, `availability` y `meta`, incluyendo la información de autor, categoría, portada, disponibilidad y paginación. Admite búsqueda, categoría, disponibilidad, tamaño de página y ordenación.

La v1 conserva su contrato y sus rutas existentes. Las dos versiones se documentan y prueban de forma independiente en Bruno.

## 10.2 Reportes de préstamos

La API ofrece exportaciones protegidas por Sanctum:

| Método | Endpoint | Resultado |
|---|---|---|
| GET | `/api/v1/reports/loans/excel` | Archivo Excel con historial y hoja de resumen |
| GET | `/api/v1/reports/loans/pdf` | Reporte PDF en formato A4 horizontal |

Los reportes admiten filtros por texto, estado, categoría, libro, usuario (administrador) y rango de fechas. Los lectores solo pueden exportar sus propios préstamos. El campo de fecha puede ser `created_at`, `loan_date`, `due_date` o `return_date`.

## 10.3 Recepción de errores de la aplicación móvil

La ruta `POST /api/v1/mobile-errors` está protegida por Sanctum y limitada por tasa. Recibe eventos permitidos de la aplicación móvil (`http_error`, `network_error`, `timeout` y `unexpected_error`) con metadatos controlados, sin enviar contraseñas ni tokens dentro del cuerpo del evento.

Los eventos se registran mediante los canales configurados para Laravel, Better Stack y Sentry. La aplicación móvil informa errores de red, tiempos de espera y respuestas de servidor 5xx cuando dispone de una sesión autenticada. Los fallos del monitoreo no interrumpen la operación original de la aplicación.

## 11. Colección de pruebas Bruno

El proyecto incluye solicitudes HTTP organizadas en:

```text
apis-publicas/
```

La colección permite probar los endpoints de LibreApp y las APIs públicas exploradas.

Se incluyen entornos:

```text
apis-publicas/environments/local.yml
apis-publicas/environments/production.yml
```

**Entorno local:**

```text
http://127.0.0.1:8000
```

**Entorno de producción:**

```text
https://libreapp.website
```

El token se configura como variable secreta `token` en el entorno correspondiente.

Las solicitudes autenticadas utilizan:

```http
Authorization: Bearer {{token}}
```

No se deben guardar tokens reales, contraseñas ni claves privadas en la colección ni en el repositorio.

## 12. Integraciones con servicios externos

### 12.1 Resend — Servicio de correo electrónico

Se integró Resend como servicio de envío de correos electrónicos.

Configuración principal:

```env
MAIL_MAILER=resend
RESEND_API_KEY=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="${APP_NAME}"
```

Dominio configurado y verificado:

```text
libreapp.website
```

Se comprobó el envío de un correo de prueba desde el entorno local y su recepción correcta.

La configuración de producción utiliza las variables de entorno correspondientes en Render.

### 12.2 Better Stack — Registro y seguimiento de logs

Better Stack se integró para recibir registros de la aplicación.

Configuración mediante variables de entorno:

```env
LOG_LEVEL=warning
LOG_STACK=single,betterstack,sentry
BETTER_STACK_SOURCE_TOKEN=
BETTER_STACK_SOURCE_ENDPOINT=
```

La integración permite centralizar registros de Laravel y consultar eventos generados por la aplicación.

Se verificó la recepción de registros de producción en Better Stack.

### 12.3 Backblaze B2 — Almacenamiento de archivos

Se integró Backblaze B2 mediante su compatibilidad con Amazon S3.

**Bucket configurado:**

```text
libreapp-archivos
```

**Región:**

```text
us-east-005
```

**Endpoint:**

```text
https://s3.us-east-005.backblazeb2.com
```

Variables principales:

```env
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-005
AWS_BUCKET=libreapp-archivos
AWS_ENDPOINT=https://s3.us-east-005.backblazeb2.com
AWS_USE_PATH_STYLE_ENDPOINT=true
```

La aplicación utiliza el disco S3 de Laravel para almacenar portadas de libros en la carpeta `portadas/`.

El controlador de libros permite:

- Cargar portadas al crear libros.
- Reemplazar portadas al actualizar libros.
- Eliminar las portadas anteriores cuando corresponde.
- Eliminar archivos asociados cuando se elimina un libro.

Se realizó una prueba local de conexión mediante carga, verificación y eliminación de un archivo temporal.

### 12.4 Sentry — Seguimiento de errores

Sentry se integró para capturar y analizar excepciones de la aplicación.

Variable principal:

```env
SENTRY_LARAVEL_DSN=
```

La integración permite reportar excepciones y apoyar el diagnóstico de fallos.

Se verificó la recepción de un evento de prueba desde el entorno local. La configuración de producción se encuentra establecida mediante las variables de entorno de Render.

## 13. Despliegue en producción

La aplicación se encuentra desplegada en Render.

- **Aplicación:** https://libreapp.website
- **Repositorio:** https://github.com/pablomedinasalda-blip/LibreApp
- **Base de datos:** TiDB Cloud.

### 13.1 Funcionamiento del despliegue

- Render construye el `Dockerfile` en cada cambio de la rama `main`:
  - etapa `node:22-alpine`: compila los recursos con Vite;
  - etapa `php:8.2-apache`: instala las dependencias de Composer sin las de desarrollo.
- El contenedor escucha en el puerto `10000` y arranca con `docker/render/start.sh`.
- Las variables de entorno (sección 5.4) se configuran en el panel de Render. Ninguna está en el repositorio.
- `/up` es la ruta de verificación de estado de Laravel.

### 13.2 Migraciones en el despliegue

Render Free no ofrece *Pre-Deploy Command* ni consola. Por eso `docker/render/start.sh` ejecuta `php artisan migrate --force --isolated` antes de iniciar Apache:

- Si una migración falla, Apache no se inicia y Render mantiene la versión anterior.
- En los reinicios no hay nada que migrar.

Las migraciones son aditivas. Se revisan en un pull request y se prueban contra TiDB, con una copia del respaldo de producción, antes de desplegarse.

### 13.3 Tareas programadas

Render Free tampoco ejecuta tareas programadas. El paso de préstamos a `overdue` se hace con el middleware `SyncOverdueLoans` (ver 6.12). `sanctum:prune-expired` y `loans:mark-overdue` quedan programados en `routes/console.php` para un servidor con *scheduler*.

### 13.4 Medidas de producción

- HTTPS habilitado y `APP_ENV=production`.
- `APP_DEBUG=false`.
- Credenciales almacenadas en Render.
- Integración de registros con Better Stack.
- Configuración de Sentry y Resend.

## 14. Pruebas realizadas

### 14.1 Pruebas automatizadas

```bash
php artisan test
```

**Resultado actualizado: 83 pruebas aprobadas (342 aserciones)**, ejecutadas contra TiDB 8.5, el mismo motor que producción. Cubren:

- autenticación con Sanctum, permisos por rol y respuestas 401, 403, 404, 409 y 422;
- CRUD de libros, autores y categorías, y portadas;
- reglas de préstamo, historial, vencimiento automático, filtros, ordenación y paginación;
- resumen del dashboard;
- rutas de la web: ningún enlace de las vistas apunta a la API, el menú de cada rol abre sus módulos, y se puede ver, editar y actualizar una categoría o un autor;
- listados web con número consecutivo («N.º») en lugar del id interno, que TiDB asigna por bloques (PR #11);
- eliminaciones en la web: una categoría o un autor con libros, o un libro con préstamos, no se eliminan, y el listado muestra el motivo (PR #10). Antes, la categoría respondía 500.

### 14.2 Pruebas en producción

| Prueba | Resultado |
|---|---|
| Inicio de sesión de administrador y lector desde la API (`scripts/probar_autenticacion.py` de LibreApp Mobile) | Correcto con ambos perfiles |
| Sincronización web ↔ móvil (`scripts/probar_sincronizacion.py --con-web` de LibreApp Mobile) | Correcto |

La prueba de sincronización cubre:

- creación de autor, categoría y libro desde la API, visibles en el catálogo público de la web;
- portada subida a Backblaze B2 y descargada con su URL firmada;
- solicitud del lector, rechazo del administrador e historial del préstamo;
- libro desactivado que deja de verse en la web;
- comparación del catálogo web con la API;
- categoría creada en la web y leída desde la API;
- eliminación de todos los registros de prueba.

### 14.3 Navegación web

El menú lateral llevaba a `/api/v1/...` en Libros, Autores, Categorías y Préstamos, y ver o editar una categoría o un autor fallaba. Se corrigió en el PR #9:

- Pruebas automatizadas, en 14.1.
- Clic real en Chromium, en escritorio (1366 px) y móvil (390 px), con los roles de administrador y lector, contra una copia local del backend: cada opción del menú abre su módulo y no hay errores de JavaScript.

### 14.4 Otras verificaciones

- Consulta de departamentos desde API Colombia.
- Documentación Scramble.
- Recepción de registros en Better Stack.
- Envío de correo de prueba con Resend.
- Conexión con Backblaze B2.
- Recepción de evento de prueba en Sentry desde el entorno local.

## 15. Evidencias del proyecto

Se recomienda incorporar capturas de pantalla de:

1. Página principal de LibreApp.
2. Catálogo de libros.
3. Detalle de un libro.
4. Panel administrativo.
5. Gestión de libros.
6. Gestión de autores y categorías.
7. Administración de préstamos.
8. Pruebas de autenticación en Bruno.
9. Respuesta del endpoint de departamentos.
10. Documentación Scramble.
11. Dominio verificado en Resend.
12. Correo de prueba recibido.
13. Registros de producción en Better Stack.
14. Bucket de Backblaze B2.
15. Evento de prueba en Sentry.
16. Aplicación desplegada en Render.

## 16. Autor

**Juan Pablo Medina Saldarriaga**

Proyecto académico:

**LibreApp — Biblioteca Virtual**

Repositorio:

https://github.com/pablomedinasalda-blip/LibreApp

## 17. Licencia

Este proyecto utiliza Laravel, un framework de código abierto distribuido bajo licencia MIT.

La licencia y las condiciones de uso del proyecto LibreApp deberán definirse según las decisiones de su autor.