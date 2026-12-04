# PoliAsesor (AsesoríaBot UP) — v1.0

Proyecto integrador de la Universidad Politécnica de San Luis Potosí.

PoliAsesor es un sistema que facilita la organización de asesorías académicas mediante una plataforma web y un bot de Telegram. Su objetivo es mejorar la comunicación entre alumnos y asesores, facilitar la reserva de citas y mantener un control de los horarios disponibles.

## Acceso al sistema

- Portal web: https://poliasesor.alwaysdata.net
- Bot de Telegram: https://t.me/PoliAsesor_bot
- Documentación: [Entregables E1–E12](./docs/)
- Base de datos: [Script SQL](./database/Script.sql)

El sistema está alojado en Alwaysdata, por lo que no es necesario instalar programas para utilizar la versión publicada.

## Funcionalidades

### Alumno

- Registro e inicio de sesión.
- Consulta de materias, asesores y horarios disponibles.
- Reserva y cancelación de asesorías.
- Consulta de citas.
- Vinculación de cuenta con Telegram.
- Recepción de avisos y recordatorios.

### Asesor

- Inicio de sesión.
- Publicación y edición de horarios.
- Administración de disponibilidad y cupos.
- Consulta de agenda diaria y semanal.
- Cancelación de horarios.
- Registro de asistencia.

### Administrador

- Administración de usuarios y asesores.
- Gestión de materias.
- Asignación de materias a asesores.
- Consulta de reportes y seguimiento de asesorías.

## Bot de Telegram

El bot comparte la misma base de datos que la plataforma web, permitiendo consultar y gestionar asesorías desde Telegram.

| Comando | Función |
|---|---|
| /start | Iniciar el bot. |
| /ayuda | Consultar los comandos disponibles. |
| /vincular CÓDIGO | Vincular la cuenta del portal. |
| /materias | Consultar materias disponibles. |
| /horarios | Consultar horarios. |
| /reservar | Reservar una asesoría. |
| /miscitas | Consultar citas o agenda. |
| /cancelar | Cancelar una cita. |

También cuenta con avisos y recordatorios automáticos mediante una tarea programada en el servidor.

## Tecnologías utilizadas

- HTML5 y CSS3.
- PHP 8.x.
- MariaDB y SQL.
- PDO.
- Telegram Bot API.
- Alwaysdata.
- Figma.
- Git y GitHub.
- Visual Studio Code.

## Estructura del repositorio

- `backend/`: lógica del sistema, conexión a la base de datos y seguridad.
- `frontend/`: interfaces web y acceso a las funcionalidades.
- `bot/`: comandos, webhook y funciones de Telegram.
- `database/`: script SQL y datos de prueba.
- `docs/`: documentación y evidencias del proyecto.
- `config.example.php`: plantilla de configuración.
- `.gitignore`: exclusión de archivos privados.
- `README.md`: información general del proyecto.

## Instalación local

Para ejecutar una copia independiente del sistema se necesita PHP 8.x, MariaDB o MySQL y la extensión PDO MySQL. Se puede utilizar XAMPP.

1. Clonar el repositorio:

   `git clone https://github.com/MarcoVini13/AsesoriaBotGit.git`

2. Entrar a la carpeta del proyecto:

   `cd AsesoriaBotGit`

3. Crear una base de datos local e importar el archivo `database/Script.sql`. Revisar el nombre de la base de datos y los permisos antes de importar.

4. Copiar el archivo `config.example.php` y renombrar la copia como `config.php`.

5. Configurar los datos de conexión:

   - db_host
   - db_port
   - db_name
   - db_user
   - db_password

6. Para pruebas locales mediante HTTP, establecer `cookie_secure` en `false`.

7. Desde la raíz del proyecto, ejecutar:

   `php -S 127.0.0.1:8080 -t frontend`

8. Abrir http://127.0.0.1:8080 desde el navegador.

Para configurar una instancia independiente del bot se necesita un token generado mediante BotFather, un secreto de webhook y una dirección HTTPS pública. También se debe configurar el webhook y la tarea programada de recordatorios.

No es necesario realizar estos pasos para utilizar la versión alojada en Alwaysdata.

## Cuentas de prueba

El sistema cuenta con usuarios de demostración para los tres roles.

| Rol | Correo | Matrícula |
|---|---|---|
| Administrador | admin@example.com | ADM001 |
| Asesor | asesor1@example.com | DOC101 |
| Alumno | alumno1@example.com | ALU001 |

Las contraseñas de acceso se proporcionan por separado y no se publican en el repositorio.

## Pruebas del sistema

Durante el desarrollo se realizaron pruebas funcionales del portal web, el bot de Telegram y la integración con la base de datos.

El informe E10 reporta los siguientes resultados:

| Módulo | Casos aprobados |
|---|---|
| Registro e inicio de sesión | 5/5 |
| Administrador | 4/4 |
| Asesor | 6/6 |
| Alumno | 7/7 |
| Telegram e integración | 9/9 |
| Total | 31/31 |

La documentación incluye también una evaluación preliminar de usabilidad mediante escenarios simulados. Queda pendiente su validación con usuarios reales externos al equipo.

## Seguridad

El sistema utiliza contraseñas almacenadas mediante hash, consultas preparadas y validación de roles.

Por seguridad, el archivo `config.php`, las credenciales de la base de datos y el token de Telegram no deben publicarse en el repositorio.

## Uso de inteligencia artificial

Durante el desarrollo del proyecto se utilizaron herramientas de inteligencia artificial como apoyo para la generación y revisión de código, solución de errores, elaboración de documentación, diseño de interfaces y preparación de pruebas.

## Integrantes

- Almendarez Briones Marco Vinicio 188865
- Flores Gloria David Alejandro 188882
- Vargas Moreno Jared Sebastian 188436
- Sanchez Flores Oscar Paul 189051

## Versión

v1.0 — Entrega final del proyecto integrador.

4 de diciembre de 2026.

Universidad Politécnica de San Luis Potosí.
