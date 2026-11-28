# Fondacio – Automatización en sistemas de riego

Plataforma web para monitorear la temperatura y la humedad de un sistema de riego de la
fundación Fondacio. Un prototipo con sensores envía las lecturas a una API en PHP, que las
guarda en MySQL, y un dashboard web las muestra con gráficas, límites y alertas.

Proyecto del curso Informática Social – Universidad Católica de Colombia.
Se construye sobre el dashboard heredado del proyecto **HomeCrop**.

- **Equipo:** Julián Andrés Chaves Lozano y Jhon Alexander Parra Olarte
- **Orientador:** profesor Diego Romero

## Cómo funciona

```
Prototipo (sensores) ──HTTP──> API PHP (ingesta.php) ──> MySQL ──> Dashboard web
```

1. El prototipo mide temperatura y humedad y envía un mensaje HTTP a la API.
2. La API valida los datos y los guarda en MySQL.
3. El dashboard consulta la base de datos y muestra las lecturas, gráficas y alertas.

> **Estado del prototipo:** el firmware original de HomeCrop es para Arduino
> ([diaromerori/HomeCrop](https://github.com/diaromerori/HomeCrop)), pero el prototipo
> va a cambiar y todavía no está definido. La API no depende del hardware: cualquier
> dispositivo que envíe el mensaje descrito en [API de ingesta](#api-de-ingesta-guía-para-el-prototipo)
> puede usarla.

## Tecnologías

- PHP 8.2 con Apache (imagen `php:8.2-apache-bookworm`)
- MySQL 8.0
- Plantilla SB Admin 2 (Bootstrap 4), jQuery y DataTables
- Chart.js (desde CDN) para las gráficas
- Docker y Docker Compose

## Estructura principal

```
├── index.php, bd/            Página de inicio de sesión y su lógica
├── dashboard/                Dashboard (una página .php por sección)
│   ├── api/ingesta.php       API que recibe las lecturas del prototipo
│   ├── bd/                   Backend del dashboard (consultas, conexión, exportaciones)
│   ├── js/                   Scripts de las páginas
│   ├── tools/                Simulador para enviar lecturas de prueba
│   └── crud_2019.sql         Script de la base de datos crud_2019
├── database/migrations/      Migraciones versionadas de la aplicación
├── database/seeds/           Datos de demostración opcionales
├── bin/migrate.php           Ejecutor de migraciones
├── login_2019.sql            Script de la base de datos de usuarios
├── Dockerfile
└── docker-compose.yml
```

El sistema usa dos bases de datos:

- **login_2019:** usuarios para iniciar sesión.
- **crud_2019:** lecturas, límites, tokens, puntos, etc. La estructura se mantiene con
  migraciones versionadas en `database/migrations/`.

## Levantar el proyecto con Docker

Requisito: tener instalado [Docker Desktop](https://www.docker.com/products/docker-desktop/)
y abierto.

1. Copiar `.env.example` a `.env` y reemplazar las dos contraseñas por secretos aleatorios
   diferentes (por ejemplo, generados con `openssl rand -hex 32`). Mantener `.env` privado;
   Git lo excluye.

2. El `docker-compose.yml` usa una red y un volumen *externos*, así que hay que crearlos
   una sola vez:

   ```bash
   docker network create homecrop-net
   docker volume create homecrop_homecrop_mysql
   ```

3. Desde la carpeta del repositorio, levantar los contenedores:

   ```bash
   docker compose up -d --build
   ```

   La primera vez MySQL importa `login_2019.sql` y `dashboard/crud_2019.sql`.
   Esto solo ocurre cuando el volumen está vacío. El servicio `migrate` aplica las migraciones
   pendientes antes de que inicie la aplicación.

4. Abrir **http://localhost:8080** e iniciar sesión con el usuario `admin`
   (la contraseña está en `login_2019.sql`).

5. Comprobar que la aplicación está lista:

   ```bash
   docker compose ps
   curl --fail http://localhost:8080/health.php
   ```

   `app` y `db` deben estar saludables. El contenedor de una sola ejecución `migrate` debe
   terminar con código `0`; consulta su salida con `docker compose logs migrate`.

Para detener los contenedores sin perder los datos:

```bash
docker compose down
```

El servicio `migrate` crea o actualiza el usuario configurado en `APP_DB_USER` y le concede
solo permisos `SELECT`, `INSERT`, `UPDATE` y `DELETE` sobre las dos bases. `root` se reserva
para las migraciones y ese aprovisionamiento. PHP y MySQL trabajan en `America/Bogota` (UTC-05:00).
El Dockerfile instala las dependencias frontend requeridas durante la construcción de la imagen.

El despliegue documentado es local con Docker. Para desplegar en un servidor remoto hace falta
configurar allí Docker, la red/volumen, secretos y DNS o dominio; no hay un destino remoto definido
en este repositorio.

## API de ingesta (guía para el prototipo)

### Dirección y método

| | |
|---|---|
| **URL** | `http://<servidor>:8080/dashboard/api/ingesta.php` |
| **Método** | `POST` (`application/x-www-form-urlencoded`) |
| **Autenticación** | Encabezado `Authorization: Bearer <token>` |
| **Campo** | `msg` |

### Formato del mensaje

Pares `clave=valor` separados por punto y coma (`;`). También se acepta `:` en lugar de `=`.

```
temperatura=24.5;nt=101;humedad=60;nh=55
```

| Variable | Claves aceptadas | Tipo |
|---|---|---|
| Temperatura (°C) | `temperatura`, `temp`, `t` | Número decimal |
| Humedad (%) | `humedad`, `hum`, `h` | Número decimal |
| Número de temperatura | `n_temp`, `nt`, `num_t`, `numero_t` | Número entero |
| Número de humedad | `n_hum`, `nh`, `num_h`, `numero_h` | Número entero |

- Las claves que no están en la tabla se ignoran.
- **Usar punto como separador decimal** (`24.5`). La coma también se toma como separador
  entre pares, así que `24,5` se guardaría como `24`.

### Validación

Antes de guardar, la API revisa que:

- La temperatura y la humedad sean números dentro del rango del sensor:
  - temperatura: **-50 a 125 °C**
  - humedad: **0 a 100 %**
- `nt` y `nh` sean números enteros.
- El mensaje traiga al menos temperatura o humedad.

Si algún dato no cumple, **se rechaza el mensaje completo** y no se guarda nada.

Los rangos salen del firmware HomeCrop (`sensors.cpp`) y están en cuatro constantes al
inicio de `dashboard/api/ingesta.php` (`TEMP_MIN`, `TEMP_MAX`, `HUM_MIN`, `HUM_MAX`).
Si el nuevo prototipo usa otros sensores, se ajustan ahí.

### Respuestas

**200 – lectura guardada** (fechas y horas en hora de Colombia)

```json
{"ok":true,"fecha":"2026-10-05","registrado_en":"2026-10-05 02:57:28","zona_horaria":"America/Bogota","valores":{"temperatura":"24.50","n_temp":"101","humedad":"60.00","n_hum":"55"}}
```

**400 – datos inválidos** (no se guarda nada)

```json
{"ok":false,"error":"Datos inválidos","detalles":["temperatura debe ser un número (se recibió 'hola')"]}
```

Otros mensajes 400: `Falta el parámetro msg` y `No se encontraron variables válidas en el mensaje`.

**500 – error al guardar en la base de datos.** El detalle técnico queda en el log del
servidor, no en la respuesta.

### Ejemplo

```bash
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  --data-urlencode "msg=temperatura=24.5;nt=101;humedad=60;nh=55" \
  http://localhost:8080/dashboard/api/ingesta.php
```

Crear el token desde **Dashboard → Tokens**. Se muestra una sola vez y se guarda únicamente
su hash. No enviar tokens en la URL; dispositivos que no puedan configurar encabezados pueden
mandar el campo `token` dentro del cuerpo POST. Sin token válido la API responde `401`, y los
métodos distintos de POST reciben `405`. Apache reenvía el encabezado `Authorization` a PHP para
que la API pueda validar el token Bearer.

En Windows PowerShell, escribir `curl.exe` en lugar de `curl`.

Si una lectura válida queda fuera de los límites definidos en **Configurar Alertas**, se
guarda igual y se marca como alerta en el dashboard.

## Probar sin el prototipo

`dashboard/tools/simulador_http.php` genera una lectura aleatoria y la envía a la API. Requiere
una sesión de administrador y solicita el token en un formulario POST, sin incluirlo en la URL.
Abrir:

```
http://localhost:8080/dashboard/tools/simulador_http.php?url=http://app/dashboard/api/ingesta.php
```

El destino usa `app` y no lleva `:8080`, porque el simulador llama a la API desde dentro del
contenedor, donde Apache escucha en el puerto 80. Cada envío crea una lectura nueva.

## Páginas del dashboard

En el menú lateral, todas las opciones excepto Dashboard y Components aparecen solo para el
usuario administrador.

| Página | Archivo | Qué hace |
|---|---|---|
| Dashboard (Panel Diario) | `index.php` | Resumen de las lecturas del día y las últimas 50 lecturas. Se actualiza cada 10 s. El administrador puede generar el PDF del día. |
| Estadísticas | `estadisticas.php` | Gráficas de temperatura y humedad de las últimas 24 h, con líneas punteadas para los límites mínimo y máximo. Se actualiza cada 10 s. |
| Telemetría | `telemetria.php` | Primer registro y total de lecturas de cada día. Botón para ver todas las lecturas de un día. |
| Configurar Alertas | `config_alertas.php` | Define los límites mínimo y máximo de temperatura y humedad. Un campo vacío significa "sin límite". |
| Historial de alertas | `alertas.php` | Lista las alertas por lecturas fuera de rango. Exporta a CSV. |
| Logs | `logs.php` | Registro de auditoría del sistema. Exporta a CSV. |
| Usuarios | `usuarios.php` | Listado de los usuarios registrados (solo lectura). |
| Gestionar Usuarios | `usuarios_admin.php` | Crear, editar y eliminar usuarios. Las contraseñas nuevas se guardan con `password_hash`. |
| Reportes PDF | `adjuntos.php` | Lista los reportes PDF diarios. El administrador puede generar, ver o eliminar el reporte de una fecha (incluye el total y la lista de lecturas del día). Se guardan en `dashboard/reportes/`. |
| Puntos | `puntos.php` | Registro de puntos de medición (nombre, usuario, `n_temp`, `n_hum`, descripción). Por ahora no se relaciona con las lecturas. |
| Tokens | `tokens.php` | Genera tokens aleatorios con descripción y estado activo/inactivo. La API exige un token activo y solo conserva su hash. |
| Perfil / Configuración | `profile.php`, `settings.php` | Menú del usuario: nombre de usuario y rol, y opción para mostrar u ocultar notificaciones emergentes. |
| Components | `buttons.php`, `cards.php` | Páginas de ejemplo de la plantilla SB Admin 2, sin contenido del proyecto. |

## Problemas conocidos y pendientes

| Consideración | Efecto |
|---|---|
| La ingesta exige un token activo | Crear uno en **Dashboard → Tokens** y configurarlo en el prototipo antes de enviar datos. El token se muestra una sola vez. |
| El usuario de la aplicación no puede modificar el esquema | Añadir cambios de estructura como migraciones en `database/migrations/`; Docker las ejecuta con credenciales separadas. |
| El firmware HomeCrop envía a `/crud/dashboard/api/ingesta.php` | En Docker la ruta es `/dashboard/api/ingesta.php`. El nuevo prototipo debe usar la ruta nueva. |
| Despliegue en un servidor | Pendiente. |

## Datos de demostración

`database/seeds/2026-10-simulated-readings.sql` contiene diez lecturas con fechas entre el 20
y el 31 de octubre de 2026, a distintas horas de Colombia. Las diez ya están cargadas en la
instancia Docker local usada para validar este cambio. El seed es idempotente; para cargarlas en
otro volumen local:

```bash
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot' \
  < database/seeds/2026-10-simulated-readings.sql
```

La semilla no se ejecuta automáticamente al inicializar una base nueva; se carga solo cuando se
solicitan datos de demostración.
