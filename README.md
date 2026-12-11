<p align="center">
  <img src="public/logo.svg" alt="MemberFit" width="280">
</p>

# MemberFit

Sistema de gestión de membresías y asistencia para pequeños y medianos gimnasios.

> Todos los datos de demostración son ficticios. El proyecto es un MVP: un gimnasio por instalación, sin despliegue en línea.

## Descripción

MemberFit centraliza socios, planes, pagos y asistencia. Permite validar en segundos, en la puerta, si un socio tiene la membresía vigente, avisar de los vencimientos próximos y obtener reportes mensuales de asistencia e ingresos.

Funciones principales:

- Registro de socios con contacto de emergencia y entrenador asignado (opcional).
- Estado de membresía calculado automáticamente: **Vigente**, **Por vencer**, **Vencida** o **Sin membresía**.
- Registro de membresía y pago en un solo paso, con las fechas calculadas por el sistema.
- Check-in por documento o búsqueda, con validación de vigencia y registro de la asistencia (una por socio y día).
- Alertas de socios por vencer, con teléfono y acceso directo a la renovación.
- Panel con indicadores y gráficos, según el rol.
- Reportes de asistencia e ingresos en PDF y Excel.
- Tres roles fijos (Administrador, Recepcionista, Entrenador) con autorización en el backend.
- Verificación en dos pasos (2FA) por código enviado al correo.

## El problema que resuelve

Los pequeños y medianos gimnasios suelen no tener un sistema que gestione las membresías de sus socios ni controle su asistencia. Eso implica:

- No saber con certeza quién tiene la membresía vigente al momento de ingresar.
- No anticipar los vencimientos, lo que reduce las renovaciones oportunas.
- Cobros y renovaciones sin registro ordenado, sin poder conocer los ingresos reales de cada mes.
- Ausencia de datos de asistencia para evaluar la ocupación y la fidelidad de los socios.

## Capturas de pantalla

Capturas tomadas en escritorio con los datos ficticios de `PopulatedDemoSeeder` (500 socios). No se incluyen capturas de los reportes, del 2FA, del modo oscuro ni de la vista de teléfono.

### Panel del administrador

Indicadores, socios por vencer y gráficos de asistencias e ingresos.

![Panel del administrador](docs/screenshots/01-admin-dashboard.png)

### Check-in: acceso permitido

Validación de vigencia por documento, con nombre, plan y días restantes.

![Check-in con resultado Permitido](docs/screenshots/02-checkin-allowed.png)

### Ficha del socio

Datos del socio, estado con fecha de vencimiento e historial de membresías.

![Ficha del socio](docs/screenshots/03-member-profile.png)

### Listado de socios filtrado por estado

Búsqueda y filtro por estado de membresía.

![Listado de socios filtrado por estado](docs/screenshots/04-members-filtered.png)

## Arquitectura

Monolito moderno: una sola aplicación Laravel cuya interfaz es un panel de Filament sobre Livewire, sin API REST ni frontend separado. El panel provee la autenticación y la interfaz, por lo que el proyecto se creó sin Starter Kit.

Las reglas de negocio viven fuera de la interfaz, para que no dependan de Filament:

| Capa              | Ubicación                                         | Responsabilidad                                                                                |
| ----------------- | ------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Panel             | `app/Providers/Filament`                          | Login, perfil y 2FA por correo; sin registro público; solo usuarios activos.                   |
| Interfaz          | `app/Filament` (Resources, Pages, Widgets)        | Solo configura la interfaz y delega.                                                           |
| Autorización      | `app/Policies`                                    | Una Policy por modelo, basada en el enum `Role`. Lo no permitido responde 403.                 |
| Dominio           | `app/Models`, `app/Enums`                         | Modelos, enums y scopes (el estado del socio se calcula, no se almacena).                      |
| Reglas de negocio | `app/Actions`                                     | Actions de un solo propósito (`RenewMembership`, `CancelMembership`, `RegisterCheckIn`, etc.). |
| Reportes          | `app/Filament/Exports`, `resources/views/reports` | Excel con la exportación nativa de Filament (en cola) y PDF desde vistas Blade.                |
| Estilos           | `resources/css`                                   | Tema del panel con Tailwind CSS 4.                                                             |

Más detalle (roles, requerimientos, reglas de negocio, modelo de datos y decisiones) en [`docs/DOCUMENTACION.md`](docs/DOCUMENTACION.md).

## Tecnologías

- **Backend:** PHP 8.5, Laravel 13.
- **Panel e interfaz:** Filament 5, Livewire 4.
- **Estilos:** Tailwind CSS 4, Vite.
- **Base de datos:** MySQL.
- **PDF:** `barryvdh/laravel-dompdf`
- **Excel:** exportación nativa de Filament (en cola).
- **Pruebas:** Pest.
- **Estilo de código:** Laravel Pint.
- **Traducciones (solo desarrollo):** `laravel-lang/lang`
- **Gestor de paquetes JavaScript:** pnpm.

## Instalación y ejecución (Windows)

### Requisitos

- [Laravel Herd](https://herd.laravel.com/) (PHP 8.5 y Composer).
- [DBngin](https://dbngin.com/) con un servidor MySQL en el puerto 3306.
- [Node.js](https://nodejs.org/) y [pnpm](https://pnpm.io/).
- Git.
- Opcional: un cliente SQL (DBeaver) para crear las bases de datos.

Puedes utilizar los programas y recursos de tu preferencia para ejecutar el proyecto.

### Pasos

1. **Clonar el repositorio dentro de la carpeta de sitios de Herd** (así queda disponible en `http://member-fit.test`):

    ```
    git clone https://github.com/smartinezhe/member-fit.git
    cd member-fit
    ```

2. **Instalar las dependencias:**

    ```
    composer install
    pnpm install
    pnpm run build
    ```

3. **Crear el archivo de entorno y la clave de la aplicación:**

    ```
    copy .env.example .env
    php artisan key:generate
    ```

    `.env.example` ya trae la conexión a MySQL local (`127.0.0.1`, puerto `3306`, base `member_fit`, usuario `root`, sin contraseña). Ajusta esos valores si tu servidor es distinto.

4. **Encender MySQL en DBngin y crear dos bases de datos vacías:** `member_fit` (aplicación) y `member_fit_testing` (pruebas).

5. **Migrar y cargar los datos de demostración:**

    ```
    php artisan migrate --seed
    ```

6. **Encender el worker de colas** en una terminal aparte y dejarlo abierto. Lo necesitan el envío del código 2FA por correo y las exportaciones a Excel:

    ```
    php artisan queue:work
    ```

    Si cambias archivos de traducción, reinícialo.

7. **Abrir la aplicación** en `http://member-fit.test`. La raíz redirige al inicio de sesión del panel (`http://member-fit.test/admin/login`).

### Usuarios de demostración

Contraseña de todos los usuarios: `password`.

| Rol           | Correo                                                     |
| ------------- | ---------------------------------------------------------- |
| Administrador | `admin@memberfit.test`                                     |
| Recepcionista | `recepcion@memberfit.test`                                 |
| Entrenador    | `entrenador1@memberfit.test`, `entrenador2@memberfit.test` |

El panel obliga a configurar el 2FA antes de usar cualquier módulo. El administrador entra sin 2FA configurado y el panel se lo exige en el primer acceso. Los demás usuarios de demostración ya lo tienen activo.

### Verificación en dos pasos (2FA)

El código llega al correo del usuario.

- **Desarrollo diario:** con `MAIL_MAILER=log`, el código se lee en `storage/logs/laravel.log`.
- **Sin cola ni correo (atajo para probar):** agrega `MEMBERFIT_TWO_FACTOR_ENABLED=false` al `.env` y reinicia el servidor. No lo uses fuera de demostraciones locales.
- **Mailtrap (opcional):** `.env.example` incluye un bloque comentado con la configuración SMTP de Mailtrap Email Sandbox. Antes de usarlo, confirma el host y el puerto en Mailtrap (Integrations > SMTP).

### Probar el check-in

Documentos de demostración:

| Documento                       | Resultado esperado                  |
| ------------------------------- | ----------------------------------- |
| `1020300101`                    | Permitido                           |
| `1020300115`                    | Permitido con aviso (vence hoy)     |
| `1020300122`                    | Denegado (su membresía fue anulada) |
| `1020300126` y `1020300129`     | Denegado (sin membresía)            |
| Cualquier documento inexistente | No encontrado                       |

### Ejecutar las pruebas y el estilo de código

```
php artisan test
vendor\bin\pint --test
```

Las pruebas usan la base `member_fit_testing`. Con DBngin encendido, la última ejecución registrada (10/12/2026) fue de 327 pruebas pasando.

### Demostración ampliada: 500 socios (opcional)

Los datos de demostración básicos traen 30 socios. Para ver listados, panel, gráficos y reportes más poblados, hay un seeder adicional con **500 socios ficticios** con sus membresías, pagos y asistencias. Se ejecuta a mano, después de `migrate --seed` (usa los planes y entrenadores de la demostración):

```
php artisan db:seed --class=PopulatedDemoSeeder
```

Qué crea:

- 500 socios con cédula (documentos `3100000001` a `3100000500`), con correo y contacto de emergencia en la mitad de ellos, y entrenador asignado a cerca de la mitad.
- Estados de membresía repartidos: cerca de 60 % Vigente, 15 % Por vencer, 15 % Vencida y 10 % Sin membresía.
- Hasta cuatro membresías continuas por socio, con los planes Mensual, Trimestral y Anual, cada una con su pago (efectivo, transferencia o tarjeta).
- Asistencias de los últimos 120 días, solo en días cubiertos por una membresía y nunca hoy, para que el check-in de hoy siga dando «Permitido».
- Los tres primeros socios tienen un estado fijo para probar el check-in: `3100000001` Permitido, `3100000002` Denegado (vencida) y `3100000003` Denegado (sin membresía).

Al terminar, el comando muestra cuántas membresías, pagos y asistencias creó. Si ya existen estos socios, no hace nada. No corre con `php artisan migrate --seed`; para volver solo a la demostración básica:

```
php artisan migrate:fresh --seed
```

### Datos de carga (opcional)

Para probar el rendimiento con volumen (5.000 socios, unas 25.000 membresías y unas 100.000 asistencias; tarda cerca de un minuto), después de `migrate:fresh --seed`:

```
php artisan db:seed --class=PerformanceSeeder
```

No corre por defecto. Para volver solo a los datos de demostración:

```
php artisan migrate:fresh --seed
```

> `migrate:fresh` borra todos los datos de la base `member_fit`.

## Solución de problemas

- **El panel se ve sin estilos:** borra el archivo `public\hot` (lo crea Vite en modo desarrollo) con `del public\hot` y ejecuta `pnpm run build`.
- **Las exportaciones o el 2FA no responden:** comprueba que `php artisan queue:work` esté encendido.

## Alcance y límites

Fuera de alcance en este MVP: control de acceso físico, pasarela de pagos, clases y rutinas, congelamiento de membresías, notificaciones automáticas de vencimiento, abonos y descuentos, multi-sede, aplicación para socios, recuperación de contraseña por correo y auditoría de cambios. El check-in es manual, y el proyecto no declara cumplimiento de la Ley 1581 de 2012 ni almacena datos clínicos. Ver [`docs/DOCUMENTACION.md`](docs/DOCUMENTACION.md).
