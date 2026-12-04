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
use PommProject\Foundation\Converter\ConverterClient;
use PommProject\Foundation\Converter\ConverterInterface;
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

    /** @var array{string, string}|null The relation and the type name PostgreSQL reports for it. */
    private ?array $reportedTypeName = null;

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

        if (!str_starts_with($data, '(')) {
            $entity = $this->fromJson($data, $type, $session);

            // A JSON object may hold only some fields: without its whole primary key, it is not identified.
            return array_diff($this->rowStructure->getPrimaryKey(), array_keys($entity->fields())) === []
                ? $this->cacheEntity($entity)
                : $entity;
        }

        $projection = new Projection(
            $this->flexibleEntityClass,
            $this->rowStructure->getDefinition()
        );

        /** @var HydrationPlan<T> $hydrationPlan */
        $hydrationPlan = new HydrationPlan($projection, $session);

        $entity = $hydrationPlan->hydrate($this->transformData($data, $type, $projection));

        return $this->cacheEntity($entity);
    }

    /**
     * Split a composite literal into an array prefixed with field names.
     *
     * @param Projection<T> $projection
     * @return array<string, ?string>
     * @throws ConverterException
     */
    private function transformData(string $data, string $type, Projection $projection): array
    {
        $fieldNames = $projection->getFieldNames();
        $values = CompositeLiteral::parse($data);

        if (count($values) !== count($fieldNames)) {
            throw new ConverterException(
                sprintf('Composite type "%s": %d fields read, %d expected.', $type, count($values), count($fieldNames))
            );
        }

        return array_combine($fieldNames, $values);
    }

    /**
     * An entity from a JSON object keyed by field name (json_build_object(), to_json()). JSON already gives booleans,
     * numbers, arrays and nested objects: each field is converted according to its type in the structure, see
     * fromJsonValue(). A key outside the structure is kept as JSON gives it.
     *
     * @return T
     * @throws ConverterException
     * @throws FoundationException
     */
    private function fromJson(string $data, string $type, Session $session): FlexibleEntityInterface
    {
        $values = json_decode($data, true);

        if (!is_array($values) || array_is_list($values) && $values !== []) {
            throw new ConverterException(
                sprintf('Type "%s": the data is neither a composite literal nor a JSON object.', $type)
            );
        }

        $fields = [];

        foreach ($values as $name => $value) {
            // PHP turns a numeric key into an integer: no entity field can have such a name.
            if (!is_string($name)) {
                throw new ConverterException(sprintf('Type "%s": the JSON object has a numeric key "%d".', $type, $name));
            }

            $fields[$name] = $this->rowStructure->hasField($name)
                ? $this->fromJsonValue($value, $this->rowStructure->getTypeFor($name), $session)
                : $value;
        }

        return (new $this->flexibleEntityClass())->hydrate($fields);
    }

    /**
     * A JSON value converted as a value of the given type:
     * - null, a boolean and a json / jsonb value are kept as JSON gives them;
     * - an array type takes a JSON array, whose elements are converted one by one (a sub-array of a multidimensional
     *   array too); another value, or elements of a type without converter, are kept as JSON gives them;
     * - a nested object is converted by the entity converter of its type (read as JSON again), or kept as JSON gives it
     *   for another converter (hstore);
     * - a string, or a number written back as JSON writes it, goes to the type's converter as the text PostgreSQL would
     *   have sent. JSON decoding gives a decimal number as a PHP float, with its precision: cast the field to text in
     *   SQL to keep more digits.
     *
     * @throws ConverterException
     * @throws FoundationException
     */
    private function fromJsonValue(mixed $value, string $type, Session $session): mixed
    {
        if ($value === null || is_bool($value)) {
            return $value;
        }

        if (str_ends_with($type, '[]')) {
            $elementType = substr($type, 0, -2);

            if (!is_array($value) || !array_is_list($value)
                || !str_ends_with($elementType, '[]') && !$this->hasConverter($elementType, $session)
            ) {
                return $value;
            }

            // PostgreSQL does not record dimensions in the type: a sub-array of a multidimensional array keeps the type.
            // A sub-array is never empty (an empty array has no dimension): [] is an element, an empty JSON object.
            return array_map(
                fn (mixed $element): mixed => is_array($element) && $element !== [] && array_is_list($element)
                    ? $this->fromJsonValue($element, $type, $session)
                    : $this->fromJsonValue($element, $elementType, $session),
                $value
            );
        }

        $converter = $this->getConverter($type, $session);

        if (is_float($value) && !is_finite($value)) {
            throw new ConverterException(sprintf('Type "%s": the JSON number is out of range.', $type));
        }

        return match (true) {
            $converter instanceof PgJson => $value,
            is_array($value) => $converter instanceof self
                ? $converter->fromPg(json_encode($value, JSON_THROW_ON_ERROR), $type, $session)
                : $value,
            is_string($value) => $converter->fromPg($value, $type, $session),
            default => $converter->fromPg(json_encode($value, JSON_THROW_ON_ERROR), $type, $session),
        };
    }

    /**
     * The converter of a type, from the session's converter pooler.
     *
     * @throws ConverterException when no converter is registered for the type
     * @throws FoundationException
     */
    private function getConverter(string $type, Session $session): ConverterInterface
    {
        $client = $session->getClientUsingPooler('converter', $type);

        if (!$client instanceof ConverterClient) {
            throw new ConverterException(sprintf('No converter client for type "%s".', $type));
        }

        return $client->getConverter();
    }

    /** @throws FoundationException */
    private function hasConverter(string $type, Session $session): bool
    {
        try {
            $this->getConverter($type, $session);

            return true;
        } catch (ConverterException) {
            return false;
        }
    }

    /**
     * Check entity against the cache
     * @param T $entity
     * @return T
     */
    public function cacheEntity(FlexibleEntityInterface $entity): FlexibleEntityInterface
    {
        return $this
            ->identityMapper
            ->fetch($entity, $this->rowStructure->getPrimaryKey());
    }

    /**
     * A value of the structure's relation is cast to the relation, which is SQL already quoted where needed: a field
     * type names it as PostgreSQL reports it, without quotes (public.my-table, user.account), which cannot always be
     * quoted back. A value of another type the converter is registered for is cast to that type.
     *
     * @throws ConverterException
     * @throws FoundationException
     * @throws ModelException
     * @see ConverterInterface
     * @param T|array<array-key, mixed>|null $data
     */
    public function toPg(mixed $data, string $type, Session $session): string
    {
        if ($data === null) {
            return sprintf("NULL::%s", $this->castType($type));
        }

        return sprintf(
            "row(%s)::%s",
            implode(',', $this->written($this->createHydrationPlan($session)->dry($this->getFields($data)), false)),
            $this->castType($type)
        );
    }

    /**
     * The relation for its own type, named as PostgreSQL reports it or by the entity class; another type, quoted. A
     * type name is not compared with the relation as written: as a type, public.MyType names public."MyType"
     * (Foundation quotes mixed case type names), while the relation public.MyType is public.mytype.
     */
    private function castType(string $type): string
    {
        $relation = $this->rowStructure->getRelation();

        // The reported name is computed once per relation, not for each value written.
        if ($this->reportedTypeName === null || $this->reportedTypeName[0] !== $relation) {
            $this->reportedTypeName = [$relation, $this->rowStructure->getReportedTypeName()];
        }

        return in_array($type, [$this->reportedTypeName[1], $this->flexibleEntityClass], true)
            ? $relation
            : PgTypeName::quote($type);
    }

    /**
     * Create a new hydration plan.
     * @param Session $session
     * @return HydrationPlan<T>
     * @throws FoundationException
     * @throws ModelException
     */
    protected function createHydrationPlan(Session $session): HydrationPlan
    {
        /** @var HydrationPlan<T> $hydrationPlan */
        $hydrationPlan = new HydrationPlan(
            new Projection($this->flexibleEntityClass, $this->rowStructure->getDefinition()),
            $session
        );
        return $hydrationPlan;
    }

    /**
     * Return the structure's fields, in the structure's order. They are written as a row, where each value is placed
     * by its position.
     *
     * - An entity: a missing field is null, a field outside the structure (a computed field) is left out.
     * - An array with keys: it must hold every field of the structure (null for a NULL one) and no other key: a typo
     *   or a forgotten field would write NULL without notice.
     * - A list: the values are the structure's fields in order, and there must be one per field.
     *
     * @param array<array-key, mixed>|T $data
     * @return array<string, mixed>
     * @throws ConverterException when an array misses a field or holds another key, or a list the wrong number of values
     */
    protected function getFields(array|FlexibleEntityInterface $data): array
    {
        $names = array_keys($this->rowStructure->getDefinition());

        if (!is_array($data)) {
            $this->checkData($data);
            $data = $data->fields();
        } elseif ($data !== [] && array_is_list($data)) {
            if (count($data) !== count($names)) {
                throw new ConverterException(sprintf(
                    "%d values given for '%s', which has %d fields (%s).",
                    count($data),
                    $this->rowStructure->getRelation(),
                    count($names),
                    implode(', ', $names)
                ));
            }

            $data = array_combine($names, $data);
        } else {
            $quote = static fn(int|string $key): string => sprintf("'%s'", $key);
            $unknown = array_diff(array_keys($data), $names);
            $missing = array_diff($names, array_keys($data));

            if ($unknown !== []) {
                throw new ConverterException(sprintf(
                    "Unknown field(s) %s for '%s', whose fields are %s.",
                    implode(', ', array_map($quote, $unknown)),
                    $this->rowStructure->getRelation(),
                    implode(', ', $names)
                ));
            }

            if ($missing !== []) {
                throw new ConverterException(sprintf(
                    "Missing field(s) %s for '%s': give every field, null for a NULL one.",
                    implode(', ', array_map($quote, $missing)),
                    $this->rowStructure->getRelation()
                ));
            }
        }

        $fields = [];

        foreach ($names as $name) {
            $fields[$name] = $data[$name] ?? null;
        }

        return $fields;
    }

    /**
     * Check if the given data is the right entity.
     *
     * @param T $data
     * @return $this
     * @throws ConverterException
     */
    protected function checkData(FlexibleEntityInterface $data): static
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
     * @param T|array<array-key, mixed>|null $data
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

        return CompositeLiteral::write(
            $this->written($this->createHydrationPlan($session)->freeze($this->getFields($data)), true)
        );
    }

    /**
     * The fields as their converters wrote them. Every field of the structure has a converter, which writes a string
     * (or null for a standard format value), so another value means a converter breaking its contract.
     *
     * @param array<string, mixed> $values
     * @return ($nullable is true ? array<string, ?string> : array<string, string>)
     * @throws ConverterException
     */
    private function written(array $values, bool $nullable): array
    {
        $written = [];

        foreach ($values as $name => $value) {
            if (!is_string($value) && !($nullable && $value === null)) {
                throw new ConverterException(
                    sprintf('Field "%s" was written as %s instead of a string.', $name, get_debug_type($value))
                );
            }

            $written[$name] = $value;
        }

        return $written;
    }
}
