# Dylan Starter Kit — Laravel 13 + React (Inertia v3)

Aplicación full-stack construida con **Laravel 13**, **React 19**, **Inertia.js v3**, **Tailwind CSS v4**, **Laravel Fortify**, **Laravel Sanctum** y **Spatie Laravel Permission**. Incluye interfaz web en español, API REST autenticada con tokens Bearer, gestión de control de acceso (usuarios, roles y permisos) y módulo operativo de comedor.

## Características principales

- **Autenticación Web y API (Fortify + Sanctum)**
    - Registro, inicio de sesión con rate limiting, recuperación/restablecimiento de contraseña, verificación de correo electrónico, actualización de perfil y contraseña, y gestión de tokens API (crear, listar y revocar).
    - Tokens Sanctum con expiración configurable (`SANCTUM_EXPIRATION`) y prefijo (`SANCTUM_TOKEN_PREFIX`) para detección temprana de secretos.
- **Control de acceso (Web + API)**
    - CRUD completo de usuarios, roles y permisos con `UserPolicy`, `RolePolicy` y `PermissionPolicy`.
    - Protección contra eliminación del último `super-admin`, escalación de privilegios y auto-revocación de accesos.
- **Módulo de Comedor (Web + API)**
    - Panel operativo con métricas por periodo, padrón y fichas de pensionistas, buscador rápido `Ctrl + K` con `Command` + `Sheet` para registrar atenciones, gestión de Caja (apertura, arqueos, cierre y movimientos), reportes diarios y configuración de tarifas.
    - Documentación detallada de endpoints del comedor en [docs/api-comedor.md](docs/api-comedor.md).

## Requisitos

- PHP `^8.4` (probado en CI con PHP 8.4 y 8.5)
- Composer `2.x`
- Node.js `22.x` y `pnpm` `12.x`

## Instalación rápida

```bash
composer setup
```

El comando instala dependencias PHP y JS, copia `.env.example` a `.env`, genera `APP_KEY`, ejecuta las migraciones y compila los assets de producción.

Para cargar los roles y permisos iniciales:

```bash
php artisan db:seed
```

## Variables de entorno relevantes

| Variable               | Valor por defecto | Descripción                                      |
| :--------------------- | :---------------- | :----------------------------------------------- |
| `APP_LOCALE`           | `es`              | Idioma predeterminado de la aplicación           |
| `SANCTUM_EXPIRATION`   | `10080`           | Expiración en minutos de los tokens API (7 días) |
| `SANCTUM_TOKEN_PREFIX` | `dsk_`            | Prefijo de los tokens personales de Sanctum      |

## Desarrollo y verificación

```bash
# Levantar entorno de desarrollo (Laravel + Vite)
composer dev

# Verificación de backend (Pint + PHPStan nivel 7 + Pest)
composer test

# Verificación completa de CI (formato/lint JS + TypeScript + backend)
composer ci:check
```
