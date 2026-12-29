# Gestor de incidencias y equipos

Programa para una empresa pequeña de informática que lleva el mantenimiento de varios clientes. Cada cliente abre sus incidencias y sigue cómo van. Los técnicos se las reparten sin pisarse. Y se sabe qué ordenador tiene cada persona, desde cuándo y cuántas veces ha fallado.

Está hecho con PHP y MySQL, sin framework ni librerías.

![Lista de incidencias](docs/incidencias.webp)

El color sale de los partes de trabajo en papel, que llevan una copia amarilla y otra rosa. Rosa es fuera de plazo y amarillo es esperando al cliente. No hay más colores de estado, para que esos dos se vean de lejos.

| Un parte | Informes |
| --- | --- |
| ![Una incidencia que espera al cliente](docs/parte.webp) | ![Informes por mes, técnico y equipo](docs/informes.webp) |

## Qué hace

- **Incidencias** con prioridad, plazo, técnico, comentarios y notas internas que el cliente no ve.
- **Plazos en horas de oficina.** Una avería de cuatro horas que entra el viernes a las 17:00 vence el lunes a las 12:00. Se saltan los festivos, y mientras se espera una respuesta del cliente el reloj se para.
- **Equipos** con su ficha, su garantía y la lista de quién los ha tenido.
- **Inventario automático.** Un script de PowerShell lee la marca, el número de serie, la memoria y el disco de cada Windows y los manda solo.
- **Clientes desde ERPNext**, con su API, para no darlos de alta dos veces.
- **Informes**: entradas y salidas por mes, cumplimiento de plazos, el equipo que más falla de cada cliente y las garantías que se acaban. Las incidencias se descargan en un CSV que Excel abre bien.
- Tres papeles: responsable, técnico y cliente.

## Probarlo

Con Docker:

```bash
docker compose up --build
```

Se abre en <http://localhost:8080> con un año de datos inventados. En la pantalla de entrada hay un botón para cada papel.

Sin Docker hacen falta PHP 8.3 con `pdo_mysql` y MySQL 8. La conexión se configura con las variables `DB_DSN`, `DB_USER` y `DB_PASSWORD`:

```bash
php bin/instalar.php --demo
APP_DEMO=1 php -S localhost:8080 -t public public/index.php
```

Los tests usan una base de datos aparte, `gestor_test`:

```bash
phpunit
phpstan analyse
```

## Cómo está organizado

```
public/       lo único que se publica: index.php y los estilos
src/Domain/   las reglas: incidencias, equipos, horario de oficina, informes, ERPNext
src/Web/      las páginas y la API del inventario
src/Http/     petición, respuesta y sesión
templates/    el HTML
database/     el esquema
scripts/      el inventario para Windows
```

Todas las peticiones entran por [`Kernel.php`](src/Kernel.php). Ahí está la lista de páginas, con quién puede entrar en cada una, y se comprueban la sesión y los formularios antes de hacer nada.

## Lo que tiene más miga

**Dos técnicos que cogen la misma incidencia.** Si primero se mira si está libre y luego se asigna, entre medias puede colarse otro. Se hace en una sola orden y se mira si ha cambiado algo ([`Tickets::take`](src/Domain/Tickets.php)):

```sql
UPDATE tickets SET assigned_to = ? WHERE id = ? AND assigned_to IS NULL
```

**Un equipo, una persona.** El historial guarda muchas entregas, pero solo puede haber una abierta. MySQL no tiene índices parciales, así que hay una columna calculada que vale el id del equipo mientras la entrega está abierta y `NULL` cuando se cierra. Con un índice único encima, la base de datos impide que haya dos ([`schema.sql`](database/schema.sql)).

**Parar el reloj.** Al volver de «Esperando al cliente» se cuentan las horas de oficina que ha durado la espera y se suman al plazo. Si luego cambia la prioridad, las pausas se conservan ([`BusinessHours.php`](src/Domain/BusinessHours.php)).

**El CSV y Excel.** Va separado por punto y coma y con la marca de UTF-8, que es como lo abre bien un Excel en español. Y si un texto empieza por `=`, se le pone una comilla delante: si no, Excel lo ejecutaría como una fórmula.

## Seguridad

- Contraseñas con bcrypt, sesión nueva al entrar y bloqueo tras cinco intentos.
- Consultas preparadas siempre. Lo que escribe un usuario se escapa al enseñarlo, y la política de contenido no deja ejecutar código incrustado.
- Cada formulario lleva una clave, para que otra web no pueda enviarlo en nombre del usuario.
- Un cliente no llega a lo de otro cambiando el número de la dirección. Hay tests que lo intentan.
- De las claves del inventario solo se guarda la huella.

## Inventario de Windows

El responsable crea una clave en la pantalla de clientes. En cada ordenador:

```powershell
.\Inventario.ps1 -SoloMostrar                                   # enseña lo que mandaría
.\Inventario.ps1 -Servidor https://tu-gestor.es -Clave 0123...  # lo manda
```

Funciona con el PowerShell que trae Windows. Cada cambio se prueba en un Windows de GitHub Actions.

## Qué falta

- Avisos por correo.
- Adjuntar fotos a una incidencia.
- Dar de alta usuarios desde la web. Ahora el primero se crea con `php bin/instalar.php --usuario=correo` y el resto a mano.
