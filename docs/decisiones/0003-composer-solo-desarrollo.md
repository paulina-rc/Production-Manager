# 0003. Composer solo para desarrollo

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

La versión 1 instalaba con Composer tres librerías que debían estar en el servidor: PHPMailer para el correo, PhpSpreadsheet para el Excel y Dompdf para el PDF. Cada una trae otras dependencias y hay que actualizarlas cuando sale una corrección de seguridad.

El servidor del colegio todavía no se conoce y puede que no permita usar Composer. Aun así, la versión 2 necesita pruebas automáticas y revisión del formato del código PHP.

## Decisión

Composer se usa solo para herramientas de desarrollo:

- **PHPUnit:** corre las pruebas.
- **PHP-CS-Fixer:** revisa el formato del código.

En el servidor no se instala ninguna librería de PHP.

## Alternativas descartadas

- **PHPMailer:** el sistema no envía correos.
- **PhpSpreadsheet y Dompdf:** los archivos de Excel y PDF no se generan en PHP.

## Consecuencias

Buenas:

- Publicar no requiere Composer en el servidor.
- El servidor no tiene librerías de PHP que puedan quedar desactualizadas.
- El sistema trae menos código ajeno que revisar.

Malas:

- Lo que haría una librería hay que resolverlo de otra forma, con código propio o en el navegador.
- Las herramientas de desarrollo no deben llegar al servidor, y hay que cuidarlo en cada publicación.
- Si más adelante el servidor necesita una librería, habrá que revisar esta decisión.
