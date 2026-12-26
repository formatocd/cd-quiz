# CD Quiz

Aplicación web *open source* de **quizzes interactivos en tiempo real** diseñada para funcionar tanto en **hosting compartido tradicional (PHP)** como en **VPS o despliegues locales portátiles**.

Los jugadores se unen desde sus teléfonos móviles sin registro previo mediante un **PIN numérico de 6 dígitos** o **código QR** en `/join`.

---

## Características principales (v1.0)

* **Tres mecánicas de prueba combinables:**
  1. *Pregunta/respuestas* (2 a 4 opciones A–D, una o varias correctas, evaluación estricta *todo o nada*).
  2. *Adivina la respuesta* (texto libre con autoevaluación normalizada y evaluación manual agrupada).
  3. *Adivina en pasos* (pistas progresivas con texto y/o 1 elemento multimedia por pista; Modo 1 bloqueo tras envío o Modo 2 respuesta modificable).
* **Soporte multimedia completo:** imágenes, audio local, vídeo local (con streaming autorizado `HTTP Range` e inicio/fin) y enlaces de YouTube (con inicio/fin).
* **Modo 2 pantallas y Modo 1 pantalla:** vista de proyección 16:9 + panel privado de control del host, o ventana única con protección anti-spoiler.
* **Modo Sin conexión:** omite automáticamente las preguntas dependientes de YouTube.
* **Motor de puntuación proporcional con suelo mínimo (500–1000 pts) y bonificación por rachas.**
* **Tiempo real configurable (`REALTIME_DRIVER`):** `polling` (con *snapshots* cacheados, versionado dual y respuestas `204 No Content`), `reverb` o `pusher`/`ably`.
* **Agnóstico de base de datos:** compatible con **MariaDB**, **MySQL**, **PostgreSQL** y **SQLite**.
* **Asistente web de instalación (`/install`):** puesta en marcha completa sin necesidad de acceso SSH.
* **Multiidioma:** Español (`es`), Inglés (`en`), Italiano (`it`), Francés (`fr`) y Alemán (`de`).
* **Historial inmutable, estadísticas por pregunta y exportación a CSV / Excel (`.xlsx`).**
* **Importación y exportación de quizzes (`.zip` con multimedia / `.json`), duplicación, directorio público y moderación por Superadministrador.**

---

## Stack tecnológico

* **Backend:** Laravel 13 (PHP 8.3 / 8.4 / 8.5)
* **Frontend:** Inertia.js v2 + React 19 (TypeScript) + Tailwind CSS v4 + Vite
* **Exportación:** `openspout/openspout`
* **OAuth opcional:** `laravel/socialite` (Google y GitHub)

---

## Guía de instalación en Hosting Compartido (sin SSH)

1. Compila los *assets* en tu equipo local:
   ```bash
   composer install --no-dev --optimize-autoloader
   pnpm install
   pnpm run build
   ```
2. Sube el proyecto al servidor (apuntando el *DocumentRoot* a la carpeta `public/`).
3. Asegúrate de que las carpetas `storage/`, `bootstrap/cache/` y el archivo `.env` tengan permisos de escritura.
4. Abre tu dominio en el navegador: se iniciará automáticamente el **Asistente de Instalación (`/install`)** donde podrás:
   * Verificar requisitos PHP y permisos.
   * Configurar y probar la conexión a MariaDB / MySQL / PostgreSQL / SQLite.
   * Ejecutar migraciones y valores por defecto automáticamente.
   * Crear la cuenta inicial de **Superadministrador** y configurar (opcionalmente) SMTP.
5. Al finalizar, se creará `storage/app/.installed` y el asistente quedará bloqueado (`404`).

---

## Arranque rápido en local (desarrollo o portátil)

```bash
composer install
pnpm install
pnpm run build
php artisan serve
```

Abre `http://127.0.0.1:8000` para completar el asistente `/install` (puedes elegir SQLite para uso portátil sin servidor de BD externo).

Para desarrollo con recarga en caliente:
```bash
composer run dev
```

---

## Variables de entorno opcionales

| Variable | Valor por defecto | Descripción |
| :--- | :--- | :--- |
| `REALTIME_DRIVER` | `polling` | Transporte en directo: `polling`, `reverb` o `pusher`. |
| `POLLING_INTERVAL_MS` | `1200` | Intervalo de sondeo en milisegundos. |
| `GRACE_MARGIN_MS` | `500` | Margen de gracia de red para el cálculo de puntuación. |
| `CDQUIZ_SMTP_ENABLED` | `false` | Activa/desactiva recuperación por correo; si es `false`, el Superadmin gestiona contraseñas. |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | — | Activa el inicio de sesión con Google. |
| `GITHUB_CLIENT_ID` / `GITHUB_CLIENT_SECRET` | — | Activa el inicio de sesión con GitHub. |

---

## Tests

```bash
php artisan test
```

## Licencia

Distribuido bajo licencia **MIT**. Consulta [LICENSE](LICENSE) para más detalles.
