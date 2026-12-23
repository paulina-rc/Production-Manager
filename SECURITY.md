# Política de seguridad

Este documento dice qué versiones reciben correcciones de seguridad y cómo reportar una vulnerabilidad.

## Versiones con soporte

| Versión                         | Con soporte |
| ------------------------------- | ----------- |
| Última versión publicada de 2.x | Sí          |
| Versiones anteriores de 2.x     | No          |
| 1.x (`v1.0.0`)                  | No          |

## Cómo reportar

**Nunca en un issue público:** cualquiera podría aprovechar la falla antes de que se corrija.

El único medio es el reporte privado de GitHub. En el repositorio, entra a **Security → Report a vulnerability** o abre directamente el [formulario privado](https://github.com/paulina-rc/Production-Manager/security/advisories/new).

## Qué incluir

- Qué encontraste y dónde: archivo, pantalla o ruta de la API.
- Los pasos para reproducirlo.
- El impacto estimado: qué podría ver, cambiar o dañar alguien que lo aproveche.

**No adjuntes contraseñas ni datos personales reales**, tampoco en las capturas de pantalla. Usa datos inventados.

## Qué pasa después

1. Se confirma que el reporte se recibió.
2. Se evalúa la falla y su impacto.
3. Si se confirma, se corrige en una rama privada.
4. Se te avisa cuando la corrección esté publicada.

## Alcance

Esta política cubre las fallas en el código de este repositorio. La configuración del servidor del colegio queda fuera.
