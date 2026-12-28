<?php

// Base de las pruebas de las rutas de los catálogos: tablas y un dato de cada
// uno.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\CatalogTables;

/**
 * Como en UserApiTestCase, cada clase que la use debe correr sus pruebas en
 * procesos separados.
 */
abstract class CatalogApiTestCase extends UserApiTestCase
{
    protected static CatalogTables $catalogs;

    protected int $unitId;

    /** Activo, y usa la unidad de arriba. */
    protected int $productId;

    protected int $sectionId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$catalogs = new CatalogTables(self::$connection);
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::$catalogs->create();
        self::insertAdmin();
        $this->unitId = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->unitId);
        $this->sectionId = self::$catalogs->insertSection();
    }

    protected function tearDown(): void
    {
        self::$catalogs->drop();
        parent::tearDown();
    }

    /**
     * @return array<string, list<array<string, mixed>>> Las filas de cada tabla.
     */
    protected static function allCatalogs(): array
    {
        $rows = [];

        foreach (['units', 'products', 'sections'] as $table) {
            $rows[$table] = self::$connection->fetchAll("SELECT * FROM {$table} ORDER BY id");
        }

        return $rows;
    }
}
