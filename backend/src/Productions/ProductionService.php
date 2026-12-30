<?php

// Producciones: las lista, y las registra con su historial si cumplen las reglas.

declare(strict_types=1);

namespace App\Productions;

use App\Auth\User;
use App\Catalogs\ProductRepository;
use App\Catalogs\Section;
use App\Catalogs\SectionRepository;
use App\Catalogs\UnitRepository;
use App\Database\Connection;
use App\Http\ApiError;
use App\People\Person;
use App\People\PersonRepository;
use Closure;

/**
 * Las reglas y los mensajes están en docs/api/producciones.md. No revisa si hay
 * una sesión: eso le toca a la guardia, antes de llegar aquí.
 */
final class ProductionService
{
    private readonly ProductionRepository $productions;
    private readonly ChangeLog $changeLog;
    private readonly ProductRepository $products;
    private readonly UnitRepository $units;
    private readonly SectionRepository $sections;
    private readonly PersonRepository $people;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no dependan de la hora real.
     */
    public function __construct(private readonly Connection $connection, ?Closure $clock = null)
    {
        $this->productions = new ProductionRepository($connection);
        $this->changeLog = new ChangeLog($connection);
        $this->products = new ProductRepository($connection);
        $this->units = new UnitRepository($connection);
        $this->sections = new SectionRepository($connection);
        $this->people = new PersonRepository($connection);
        $this->clock = $clock ?? time(...);
    }

    /**
     * Recibe los textos como vienen en la dirección.
     *
     * @param array<string, string|null> $filters date_from, date_to, product_id,
     *     section_id, status y person_id.
     * @return array{productions: list<Production>, page: int, per_page: int, total: int}
     * @throws ApiError 422 si algún valor no sirve.
     */
    public function list(array $filters = [], ?string $page = null, ?string $perPage = null): array
    {
        $valid = ProductionFilters::fromQuery($filters, $page, $perPage);

        return [...$this->productions->list($valid), 'page' => $valid->page, 'per_page' => $valid->perPage];
    }

    /**
     * @throws ApiError 404 si no existe.
     */
    public function find(int $id): Production
    {
        return $this->productions->find($id) ?? throw ApiError::notFound();
    }

    /**
     * @param array<string, mixed> $input Los seis campos de ProductionInput.
     * @param User $actor Quien la registra.
     * @throws ApiError 422 si algún dato no sirve.
     */
    public function create(array $input, User $actor): Production
    {
        return $this->connection->transaction(function () use ($input, $actor): Production {
            $now = ($this->clock)();
            $data = ProductionInput::forCreate($input, $now);
            $locked = $this->lock($data->values, $actor);
            self::check($data, $locked);

            $id = $this->productions->create($data->values, $locked['unit_id'], $actor->id, $now);
            $production = $this->find($id);
            $this->changeLog->record($id, $actor, 'create', ProductionChanges::between(null, $production), $now);

            return $production;
        });
    }

    /**
     * Bloquea lo que usa la producción, para que nadie lo desactive ni lo cambie
     * hasta que se guarde.
     *
     * El orden es siempre producto, unidad, sección y personas. Si un pedido
     * bloqueara primero la sección y otro el producto, cada uno podría quedarse
     * esperando lo que el otro ya tiene, y la base cancelaría uno. ProductService
     * también va del producto a la unidad, y los demás servicios bloquean una
     * sola de estas tablas.
     *
     * Va antes que cualquier otra lectura: la primera sin bloqueo fija lo que
     * las siguientes ven, y no se vería lo que guardó el pedido al que este
     * esperó.
     *
     * @param array<string, int|string> $values Los de ProductionInput; puede
     *     faltar alguno.
     * @return array{unit_id: int|null, allows_decimals: bool|null, section: Section|null, people: array<int, Person>}
     *     La unidad va en null si el producto no se puede usar.
     */
    private function lock(array $values, User $actor): array
    {
        $product = isset($values['product_id']) ? $this->products->lock($values['product_id']) : null;
        $unitId = $product !== null && $product['is_active'] ? $product['default_unit_id'] : null;

        return [
            'unit_id' => $unitId,
            'allows_decimals' => $unitId === null ? null : $this->units->lockAllowsDecimals($unitId),
            'section' => isset($values['section_id']) ? $this->sections->lock($values['section_id']) : null,
            // $actor va aunque ya se sepa quién es: al guardar, la clave foránea
            // también bloquea su fila, y así no queda fuera del orden.
            'people' => $this->people->lock([
                ...(isset($values['processed_by']) ? [$values['processed_by']] : []),
                $actor->id,
            ]),
        ];
    }

    /**
     * Responde juntos los errores de forma y los que necesitan la base, para que
     * la persona los corrija todos de una vez.
     *
     * @param array{unit_id: int|null, allows_decimals: bool|null, section: Section|null, people: array<int, Person>}
     *     $locked Lo que devuelve lock().
     * @throws ApiError 422 si hay algún error.
     */
    private static function check(ProductionInput $data, array $locked): void
    {
        $values = $data->values;
        // Un campo que ya tiene error no está en $values, así que aquí no se
        // revisa y conserva el suyo.
        $errors = [
            ...array_filter([
                'product_id' => isset($values['product_id']) && $locked['unit_id'] === null
                    ? 'Elija un producto activo.'
                    : null,
                'section_id' => self::sectionError($values, $locked['section']),
                'quantity' => self::quantityError($values, $locked['allows_decimals']),
                'processed_by' => self::processorError($values, $locked['people']),
            ]),
            ...$data->errors,
        ];

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }
    }

    /**
     * @param array<string, int|string> $values
     */
    private static function sectionError(array $values, ?Section $section): ?string
    {
        if (!isset($values['section_id'])) {
            return null;
        }

        if ($section === null || !$section->isActive) {
            return 'Elija una sección activa.';
        }

        // Con una fecha no válida no hay año con que comparar.
        $isOtherYear = isset($values['production_date'])
            && (int) substr($values['production_date'], 0, 4) !== $section->schoolYear;

        return $isOtherYear ? 'Elija una sección del mismo año que la fecha.' : null;
    }

    /**
     * @param array<string, int|string> $values
     * @param bool|null $allowsDecimals null si no se sabe la unidad.
     */
    private static function quantityError(array $values, ?bool $allowsDecimals): ?string
    {
        $isRejected = isset($values['quantity'])
            && $allowsDecimals === false
            && Quantity::hasDecimals($values['quantity']);

        return $isRejected ? 'Esta unidad no acepta decimales.' : null;
    }

    /**
     * @param array<string, int|string> $values
     * @param array<int, Person> $people
     */
    private static function processorError(array $values, array $people): ?string
    {
        if (!isset($values['processed_by'])) {
            return null;
        }

        $person = $people[$values['processed_by']] ?? null;

        return $person?->isActive === true ? null : 'Elija una persona con la cuenta activa.';
    }
}
