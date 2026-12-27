<?php

// Formato del código PHP: PSR-12 más unas pocas reglas propias.
// Revisar: composer cs:check · Corregir: composer cs:fix

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude('vendor')
    // Es el archivo local de cada quien y Git lo ignora. Con ^ y $ se excluye
    // solo ese, no config.example.php.
    ->notPath('/^config\.php$/')
    ->ignoreDotFiles(false);

return (new PhpCsFixer\Config())
    // declare_strict_types cambia cómo se ejecuta el código; por eso la
    // herramienta la llama "riesgosa" y hay que permitirla aquí.
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => true,
        'single_quote' => true,
        'trailing_comma_in_multiline' => true,
    ])
    ->setFinder($finder);
