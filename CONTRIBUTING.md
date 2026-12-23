# Cómo trabajar en este repositorio

Esta guía explica cómo preparar el entorno y cómo llega un cambio a `main`.

## Preparar el entorno

Se necesita:

- Node, en la versión que indica [`.nvmrc`](.nvmrc)
- PHP 8.2 o más
- Composer

En la raíz:

```bash
npm ci
```

En `backend/`:

```bash
composer install
```

## Ramas

`main` siempre funciona y está protegida: todo cambio entra por una rama y un pull request. Se usa una rama por cada paso de la [ruta](docs/ruta-y-riesgos.md#ruta).

El nombre va en inglés, en minúscula y con guiones. Empieza con uno de estos prefijos: `feat/`, `fix/`, `docs/`, `refactor/`, `style/`, `test/`, `chore/` o `ci/`.

Para crear una rama desde `main` y subirla:

```bash
git switch main
git pull
git switch -c feat/api-core
git push -u origin feat/api-core
```

## Commits

Los mensajes siguen [Conventional Commits](https://www.conventionalcommits.org/es/v1.0.0/) y se escriben en inglés. Por ejemplo: `chore: add issue templates`.

| Prefijo    | Cuándo se usa                                          |
| ---------- | ------------------------------------------------------ |
| `feat`     | Agrega una función al sistema                          |
| `fix`      | Corrige un error                                       |
| `docs`     | Cambia solo documentación                              |
| `style`    | Cambia el formato del código, no lo que hace           |
| `refactor` | Reorganiza el código sin cambiar lo que hace           |
| `test`     | Agrega o corrige pruebas                               |
| `chore`    | Cambia configuración, dependencias o tareas de cuidado |
| `ci`       | Cambia las revisiones automáticas de los pull requests |

- Cada commit contiene un solo cambio con sentido.
- Cada corrección va en su propio commit `fix:`.
- Los archivos se agregan por nombre, nunca con `git add .`, para no subir algo por accidente.
- Los commits van firmados.

## Antes de subir

En la raíz:

```bash
npm run format:check
npm run lint
npm run build
```

En `backend/`:

```bash
composer cs:check
composer test
```

## Pull requests

1. El título usa el mismo formato que los commits.
2. Se llena la plantilla que aparece al abrirlo.
3. Los trabajos `frontend` y `backend` de la revisión automática deben estar en verde.
4. Se une con **Create a merge commit**.

## Dependencias

Antes de agregar una, se revisa que sea necesaria, que tenga mantenimiento y que su licencia sea libre. Se instala con la versión exacta, sin `^` ni `~`, y va en su propio commit `chore:`.

En el servidor no se instala ninguna librería de PHP: Composer se usa [solo para desarrollo](docs/decisiones/0003-composer-solo-desarrollo.md).

## Seguridad

Las vulnerabilidades no se reportan en un issue público. La [política de seguridad](SECURITY.md) explica cómo hacerlo.
