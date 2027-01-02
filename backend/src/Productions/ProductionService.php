<?php

// Producciones: las lista, lee su historial, y las registra, edita y anula si cumplen las reglas.

declare(strict_types=1);

namespace App\Productions;

use App\Auth\User;
use App\Catalogs\ProductRepository;
use App\Catalogs\Section;
use App\Catalogs\SectionRepository;
use App\Catalogs\UnitRepository;
use App\Database\Connection;
use App\Http\ApiError;
use App\Http\ListFilters;
use App\People\Person;
use App\People\PersonRepository;
use Closure;

/**
 * Las reglas y los mensajes están en docs/api/producciones.md. No revisa si hay
 * una sesión: eso le toca a la guardia, antes de llegar aquí. Quién puede editar
 * o anular cada producción lo dice ProductionPolicy.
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
     * Sirve para rechazar el pedido antes de leer sus datos, al editar y al
     * anular. update() y void() lo revisan otra vez, con la producción ya
     * bloqueada.
     *
     * @throws ApiError 404 si no existe; 403 si $actor no la puede editar ni
     *     anular; 409 si está anulada.
     */
    public function findEditable(int $id, User $actor): Production
    {
        $production = $this->find($id);
        self::assertCanChange($actor, $production->registeredBy['id'], $production->isVoided());

        return $production;
    }

    /**
     * También sirve para una producción anulada. Recibe la página como viene en
     * la dirección.
     *
     * @return array{changes: list<Change>, page: int, per_page: int, total: int}
     * @throws ApiError 404 si la producción no existe; 422 si la página no sirve.
     */
    public function history(int $id, ?string $page = null, ?string $perPage = null): array
    {
        $this->find($id);
        $valid = ListFilters::fromQuery([], $page, $perPage, []);

        return [...$this->changeLog->list($id, $valid), 'page' => $valid->page, 'per_page' => $valid->perPage];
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
            // Todo es nuevo: lo que cambia es también lo que va a quedar.
            $locked = $this->lock($data->values, $data->values, $actor);
            self::check($data, $data->values, $data->values, $locked);

            $id = $this->productions->create($data->values, $locked['unit_id'], $actor->id, $now);
            $production = $this->find($id);
            $this->changeLog->record($id, $actor, 'create', ProductionChanges::between(null, $production), $now);

            return $production;
        });
    }

    /**
     * @param array<string, mixed> $input Los campos de ProductionInput que
     *     cambian; al menos uno.
     * @param User $actor Quien la edita.
     * @return Production La producción ya cambiada, o igual si nada cambió.
     * @throws ApiError 404 si no existe; 403 si $actor no la puede editar; 409 si
     *     está anulada; 400 si no llegó ningún campo; 422 si algún dato no sirve.
     */
    public function update(int $id, array $input, User $actor): Production
    {
        return $this->connection->transaction(function () use ($id, $input, $actor): Production {
            // Va primero para que otra edición de la misma producción espere aquí
            // y parta de lo que esta guarde. No se traba con create(), que nunca
            // espera por una producción que ya existe.
            $current = $this->productions->lock($id) ?? throw ApiError::notFound();
            self::assertCanChange($actor, $current['registered_by'], $current['voided_at'] !== null);

            $now = ($this->clock)();
            $data = ProductionInput::forUpdate($input, $now);
            // Mandar el mismo valor no es un cambio. Los dos lados tienen la misma
            // forma: ProductionInput deja la cantidad como la guarda la base.
            $changes = array_diff_assoc($data->values, $current);
            $final = self::finalValues($data, $current);

            $locked = $this->lock($changes, $final, $actor);
            self::check($data, $changes, $final, $locked);

            if ($changes === []) {
                return $this->find($id);
            }

            if ($locked['unit_id'] !== $current['unit_id']) {
                $changes['unit_id'] = $locked['unit_id'];
            }

            $before = $this->find($id);
            $this->productions->update($id, $changes, $now);
            $differences = ProductionChanges::between($before, $this->find($id));
            $this->changeLog->record($id, $actor, 'update', $differences, $now);

            // Se lee otra vez porque el estado sale del historial.
            return $this->find($id);
        });
    }

    /**
     * No revisa si el producto, la sección o las personas están activos: anular
     * no los cambia.
     *
     * @param array<string, mixed> $input Solo usa reason.
     * @param User $actor Quien la anula.
     * @throws ApiError 404 si no existe; 403 si $actor no la puede anular; 409 si
     *     ya está anulada; 422 si el motivo no sirve.
     */
    public function void(int $id, array $input, User $actor): Production
    {
        return $this->connection->transaction(function () use ($id, $input, $actor): Production {
            // Va primero para que, de dos pedidos simultáneos, el segundo espere
            // aquí y encuentre la producción ya anulada.
            $current = $this->productions->lock($id) ?? throw ApiError::notFound();
            // Va antes que el motivo: ninguno permitiría anularla otra vez.
            self::assertCanChange($actor, $current['registered_by'], $current['voided_at'] !== null);

            $reason = ChangeReason::fromInput($input);
            $now = ($this->clock)();
            $this->productions->void($id, $actor->id, $reason, $now);
            $this->changeLog->record($id, $actor, 'void', [], $now, $reason);

            return $this->find($id);
        });
    }

    /**
     * Lo que deben cumplir editar y anular, en el orden que dice
     * docs/api/producciones.md.
     *
     * @throws ApiError 403 si $actor no puede cambiar lo que registró esa persona;
     *     409 si la producción está anulada.
     */
    private static function assertCanChange(User $actor, int $registeredBy, bool $isVoided): void
    {
        if (!ProductionPolicy::canEdit($actor, $registeredBy)) {
            throw ApiError::forbidden();
        }

        if ($isVoided) {
            throw ApiError::custom(
                409,
                'production_voided',
                'Esta producción está anulada y ya no se puede cambiar.',
            );
        }
    }

    /**
     * Los valores con que va a quedar la producción, para las reglas que
     * comparan dos datos aunque llegue uno solo. Falta el que tiene un error,
     * porque no se sabe cuál va a ser.
     *
     * @param array<string, int|string|null> $current La fila bloqueada.
     * @return array<string, int|string|null> unit_id es la unidad que ya tenía.
     */
    private static function finalValues(ProductionInput $data, array $current): array
    {
        $unknown = $data->errors;

        if (isset($unknown['product_id'])) {
            // La unidad depende del producto.
            $unknown['unit_id'] = $unknown['product_id'];
        }

        return array_diff_key([...$current, ...$data->values], $unknown);
    }

    /**
     * Bloquea lo que usa la producción, para que nadie lo desactive ni lo cambie
     * hasta que se guarde. De lo que ya tenía, solo la unidad: puede estar
     * inactivo, así que no importa si alguien lo desactiva.
     *
     * El orden es siempre producto, unidad, sección y personas. Si un pedido
     * bloqueara primero la sección y otro el producto, cada uno podría quedarse
     * esperando lo que el otro ya tiene, y la base cancelaría uno. ProductService
     * también va del producto a la unidad, y los demás servicios bloquean una
     * sola de estas tablas.
     *
     * Va antes que cualquier lectura sin bloqueo: la primera fija lo que ven las
     * siguientes, y no se vería lo que guardó el pedido al que este esperó.
     *
     * @param array<string, int|string> $changes Los valores nuevos.
     * @param array<string, int|string|null> $final Los que van a quedar, según
     *     finalValues(); al registrar, los mismos.
     * @return array{unit_id: int|null, allows_decimals: bool|null, section: Section|null, people: array<int, Person>}
     *     unit_id es la unidad que va a quedar, o null si no se sabe porque el
     *     producto no se puede usar.
     */
    private function lock(array $changes, array $final, User $actor): array
    {
        $unitId = isset($changes['product_id'])
            ? $this->lockProductUnit($changes['product_id'])
            : $final['unit_id'] ?? null;
        $allowsDecimals = $unitId === null ? null : $this->units->lockAllowsDecimals($unitId);
        $section = isset($changes['section_id']) ? $this->sections->lock($changes['section_id']) : null;
        // $actor va aunque ya se sepa quién es: al guardar, la clave foránea
        // también bloquea su fila, y así no queda fuera del orden.
        $people = $this->people->lock([
            ...(isset($changes['processed_by']) ? [$changes['processed_by']] : []),
            $actor->id,
        ]);

        if (!isset($changes['section_id']) && isset($final['section_id'])) {
            // La que ya tenía se lee sin bloquear: solo importa su año, que no
            // cambia.
            $section = $this->sections->find($final['section_id']);
        }

        return [
            'unit_id' => $unitId,
            'allows_decimals' => $allowsDecimals,
            'section' => $section,
            'people' => $people,
        ];
    }

    /**
     * @return int|null La unidad habitual del producto, o null si no existe o
     *     está inactivo.
     */
    private function lockProductUnit(int $productId): ?int
    {
        $product = $this->products->lock($productId);

        return $product !== null && $product['is_active'] ? $product['default_unit_id'] : null;
    }

    /**
     * Responde juntos los errores de forma y los que necesitan la base, para que
     * la persona los corrija todos de una vez.
     *
     * Solo lo nuevo debe estar activo. Las reglas que comparan dos datos usan los
     * que van a quedar.
     *
     * @param array<string, int|string> $changes Lo que recibió lock().
     * @param array<string, int|string|null> $final Lo que recibió lock().
     * @param array{unit_id: int|null, allows_decimals: bool|null, section: Section|null, people: array<int, Person>}
     *     $locked Lo que devuelve lock().
     * @throws ApiError 422 si hay algún error.
     */
    private static function check(ProductionInput $data, array $changes, array $final, array $locked): void
    {
        // Un campo que ya tiene error no está en $changes ni en $final, así que
        // aquí no se revisa y conserva el suyo.
        $errors = [
            ...array_filter([
                'product_id' => isset($changes['product_id']) && $locked['unit_id'] === null
                    ? 'Elija un producto activo.'
                    : null,
                'section_id' => self::sectionError($changes, $final, $locked['section']),
                'quantity' => self::quantityError($final, $locked['allows_decimals']),
                'processed_by' => self::processorError($changes, $locked['people']),
            ]),
            ...$data->errors,
        ];

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }
    }

    /**
     * @param array<string, int|string> $changes
     * @param array<string, int|string|null> $final
     */
    private static function sectionError(array $changes, array $final, ?Section $section): ?string
    {
        if (!isset($final['section_id'])) {
            return null;
        }

        if ($section === null || (isset($changes['section_id']) && !$section->isActive)) {
            return 'Elija una sección activa.';
        }

        // Con una fecha no válida no hay año con que comparar.
        $isOtherYear = isset($final['production_date'])
            && (int) substr($final['production_date'], 0, 4) !== $section->schoolYear;

        return $isOtherYear ? 'Elija una sección del mismo año que la fecha.' : null;
    }

    /**
     * @param array<string, int|string|null> $final
     * @param bool|null $allowsDecimals null si no se sabe la unidad.
     */
    private static function quantityError(array $final, ?bool $allowsDecimals): ?string
    {
        $isRejected = isset($final['quantity'])
            && $allowsDecimals === false
            && Quantity::hasDecimals($final['quantity']);

        return $isRejected ? 'Esta unidad no acepta decimales.' : null;
    }

    /**
     * @param array<string, int|string> $changes
     * @param array<int, Person> $people
     */
    private static function processorError(array $changes, array $people): ?string
    {
        if (!isset($changes['processed_by'])) {
            return null;
        }

        $person = $people[$changes['processed_by']] ?? null;

        return $person?->isActive === true ? null : 'Elija una persona con la cuenta activa.';
    }
}
