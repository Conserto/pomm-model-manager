<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace PommProject\ModelManager\Converter;

use PommProject\Foundation\Converter\ArrayValueConverterInterface;
use PommProject\Foundation\Converter\CompositeLiteral;
use PommProject\Foundation\Converter\ConverterInterface;
use PommProject\Foundation\Converter\PgArray;
use PommProject\Foundation\Converter\PgBoolean;
use PommProject\Foundation\Converter\PgJson;
use PommProject\Foundation\Converter\PgTypeName;
use PommProject\Foundation\Exception\ConverterException;
use PommProject\Foundation\Exception\FoundationException;
use PommProject\Foundation\Session\Session;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleEntityInterface;
use PommProject\ModelManager\Model\HydrationPlan;
use PommProject\ModelManager\Model\IdentityMapper;
use PommProject\ModelManager\Model\Projection;
use PommProject\ModelManager\Model\RowStructure;

/**
 * Entity converter. It handles row types and composite types. Its values can be PHP arrays (the entity's fields): in
 * an array of entities, PgArray takes such an array as one entity, not as a sub-array.
 *
 * @copyright 2014 - 2015 Grégoire HUBERT
 * @author    Grégoire HUBERT
 * @license   X11 {@link http://opensource.org/licenses/mit-license.php}
 * @see       ArrayValueConverterInterface
 *
 * @template T of FlexibleEntityInterface
 */
class PgEntity implements ArrayValueConverterInterface
{
    protected IdentityMapper $identityMapper;

    /**
     * @param class-string<T> $flexibleEntityClass
     * @param RowStructure $rowStructure
     * @param IdentityMapper|null $identityMapper
     */
    public function __construct(
        protected string $flexibleEntityClass,
        protected RowStructure $rowStructure,
        ?IdentityMapper $identityMapper = null
    ) {
        $this->identityMapper = $identityMapper ?? new IdentityMapper();
    }

    /**
     * Embeddable entities are converted here.
     *
     * The data is either a composite literal, (field,field,...), as PostgreSQL writes a row or a composite value, or a
     * JSON object keyed by field name (the result of json_build_object() or to_json()).
     *
     * @throws ConverterException when the data is neither a composite literal with as many fields as the structure,
     *                            nor a JSON object
     * @throws FoundationException
     * @throws ModelException
     * @see ConverterInterface
     *
     * @return T|null
     */
    public function fromPg(?string $data, string $type, Session $session): ?FlexibleEntityInterface
    {
        // An empty text is not a composite literal, but it has always been read as null.
        if ($data === null || $data === '') {
            return null;
        }

        $projection = new Projection(
            $this->flexibleEntityClass,
            $this->rowStructure->getDefinition()
        );

        $hydrationPlan = new HydrationPlan(
            $projection,
            $session
        );

        $entity = $hydrationPlan->hydrate($this->transformData($data, $type, $projection, $hydrationPlan));

        return $this->cacheEntity($entity);
    }

    /**
     * Split data into an array prefixed with field names.
     *
     * @return array<string, mixed>
     * @throws ConverterException
     */
    private function transformData(string $data, string $type, Projection $projection, HydrationPlan $hydrationPlan): array
    {
        $fieldNames = $projection->getFieldNames();

        if (!str_starts_with($data, '(')) {
            return $this->transformJson($data, $type, $hydrationPlan);
        }

        $values = CompositeLiteral::parse($data);

        if (count($values) !== count($fieldNames)) {
            throw new ConverterException(
                sprintf('Composite type "%s": %d fields read, %d expected.', $type, count($values), count($fieldNames))
            );
        }

        return array_combine($fieldNames, $values);
    }

    /**
     * Data from json_build_object() or to_json(): booleans, arrays and JSON values are already converted.
     *
     * @return array<string, mixed>
     * @throws ConverterException
     */
    private function transformJson(string $data, string $type, HydrationPlan $hydrationPlan): array
    {
        $values = json_decode($data, true);

        if (!is_array($values) || array_is_list($values) && $values !== []) {
            throw new ConverterException(
                sprintf('Type "%s": the data is neither a composite literal nor a JSON object.', $type)
            );
        }

        $hydrationPlan->removeConverter(PgBoolean::class);
        $hydrationPlan->removeConverter(PgArray::class);
        $hydrationPlan->removeConverter(PgJson::class);

        return $values;
    }

    /**
     * Check entity against the cache
     * @return T
     */
    public function cacheEntity(FlexibleEntityInterface $entity): FlexibleEntityInterface
    {
        return $this
            ->identityMapper
            ->fetch($entity, $this->rowStructure->getPrimaryKey());
    }

    /**
     * @throws ConverterException
     * @throws FoundationException
     * @throws ModelException
     * @see ConverterInterface
     * @param T|array|null $data
     */
    public function toPg(mixed $data, string $type, Session $session): string
    {
        if ($data === null) {
            return sprintf("NULL::%s", PgTypeName::quote($type));
        }

        return sprintf(
            "row(%s)::%s",
            implode(',', $this->createHydrationPlan($session)->dry($this->getFields($data))),
            PgTypeName::quote($type)
        );
    }

    /**
     * Create a new hydration plan.
     *
     * @throws FoundationException
     * @throws ModelException
     */
    protected function createHydrationPlan(Session $session): HydrationPlan
    {
        return new HydrationPlan(
            new Projection($this->flexibleEntityClass, $this->rowStructure->getDefinition()),
            $session
        );
    }

    /**
     * Return the structure's fields, in the structure's order: a missing field is null, a field outside the structure
     * is left out. They are written as a row, where each value is placed by its position.
     *
     * @throws ConverterException
     * @return array<string, mixed>
     */
    protected function getFields(array|FlexibleEntityInterface $data): array
    {
        if (!is_array($data)) {
            $this->checkData($data);
            $data = $data->fields();
        }

        $fields = [];

        foreach (array_keys($this->rowStructure->getDefinition()) as $name) {
            $fields[$name] = $data[$name] ?? null;
        }

        return $fields;
    }

    /**
     * Check if the given data is the right entity.
     *
     * @param T $data
     * @return PgEntity
     * @throws ConverterException
     */
    protected function checkData(FlexibleEntityInterface $data): PgEntity
    {
        if (!$data instanceof $this->flexibleEntityClass) {
            throw new ConverterException(
                sprintf(
                    "This converter only knows how to convert entities of type '%s' ('%s' given).",
                    $this->flexibleEntityClass,
                    $data::class
                )
            );
        }

        return $this;
    }

    /**
     * @see ConverterInterface
     *
     * @param T|array|null $data
     * @param string $type
     * @param Session $session
     * @return string|null
     *
     * @throws ConverterException
     * @throws FoundationException
     * @throws ModelException
     */
    public function toPgStandardFormat(mixed $data, string $type, Session $session): ?string
    {
        if ($data === null) {
            return null;
        }

        return CompositeLiteral::write($this->createHydrationPlan($session)->freeze($this->getFields($data)));
    }
}
