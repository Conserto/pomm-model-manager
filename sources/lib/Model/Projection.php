<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace PommProject\ModelManager\Model;

use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleEntityInterface;

/**
 * Define the content of SELECT or RETURNING (projection) statements.
 *
 * @copyright   2014 - 2015 Grégoire HUBERT
 * @author      Grégoire HUBERT
 * @license     X11 {@link http://opensource.org/licenses/mit-license.php}
 * @implements \IteratorAggregate<string, ?string>
 *
 * @template-covariant T of FlexibleEntityInterface = FlexibleEntityInterface
 */
class Projection implements \IteratorAggregate, \Stringable
{
    /** @var array<string, string> */
    protected array $fields = [];
    /** @var array<string, string|null> */
    protected array $types = [];

    /**
     * @param class-string<T> $flexibleEntityClass
     * @param array<string, ?string>|null $structure list of field names with types.
     */
    public function __construct(protected readonly string $flexibleEntityClass, ?array $structure = null)
    {
        if ($structure != null) {
            foreach ($structure as $field_name => $type) {
                $this->setField($field_name, sprintf("%%:%s:%%", $field_name), $type);
            }
        }
    }

    /**
     * This returns an ArrayIterator using the name => type association of the projection.

     * @see IteratorAggregate
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->types);
    }

    /**
     * Get the flexible entity class associated with this projection.
     * @return class-string<T>
     */
    public function getFlexibleEntityClass(): string
    {
        return $this->flexibleEntityClass;
    }

    /**
     * Set a field with a content. This override previous definition if exist.
     *
     * @throws \InvalidArgumentException if $name or $content is null
     */
    public function setField(string $name, string $content, ?string $type = null): static
    {
        $this->checkField($name)->fields[$name] = $content;
        $this->types[$name] = $type;

        return $this;
    }

    /**
     * Set or override a field type definition.
     * @throws ModelException if name is null or does not exist.
     */
    public function setFieldType(string $name, ?string $type): static
    {
        $this->checkFieldExist($name)->types[$name] = $type;

        return $this;
    }

    /**
     * Unset an existing field
     *
     * @throws ModelException if field $name does not exist.
     */
    public function unsetField(string $name): static
    {
        $this->checkFieldExist($name);
        unset($this->fields[$name], $this->types[$name]);

        return $this;
    }

    /**
     * Unset multiple existing fields
     * @param string[] $fields
     * @return $this
     * @throws ModelException if one field of $fields does not exist.
     */
    public function unsetFields(array $fields): static
    {
        foreach ($fields as $field) {
            $this->unsetField($field);
        }

        return $this;
    }

    /** Return if the given field exist. */
    public function hasField(string $name): bool
    {
        return isset($this->checkField($name)->fields[$name]);
    }

    /**
     * Return the type associated with the given field.
     *
     * @param string $name
     * @return string|null null if type is not set
     * @throws ModelException if $name is null or field does not exist
     */
    public function getFieldType(string $name): ?string
    {
        return $this->checkFieldExist($name)->types[$name] != null
            ? rtrim((string) $this->types[$name], '[]')
            : null;
    }

    /**
     * Tel if a field is an array.
     *
     * @throws \InvalidArgumentException if $name is null
     * @throws ModelException if $name does not exist.
     */
    public function isArray(string $name): bool
    {
        return (bool)preg_match('/\[\]$/', (string)$this->checkFieldExist($name)->types[$name]);
    }

    /**
     * Return fields names list.
     * @return string[] fields list
     */
    public function getFieldNames(): array
    {
        return array_keys($this->fields);
    }

    /**
     * Return an array with the known types.
     * @return array<string, string|null>
     */
    public function getFieldTypes(): array
    {
        $fields = [];
        foreach ($this->fields as $name => $value) {
            $fields[$name] = $this->types[$name] ?? null;
        }

        return $fields;
    }

    /**
     * Prepend the field name with alias if given.
     *
     * @throws \InvalidArgumentException if $name is null
     * @throws ModelException if $name does not exist.
     */
    public function getFieldWithTableAlias(string $name, ?string $tableAlias = null): string
    {
        return $this->replaceToken($this->checkFieldExist($name)->fields[$name], self::aliasPrefix($tableAlias));
    }

    /**
     * Return the array of fields with table aliases expanded.
     * @param string|null $tableAlias
     * @return array<string, string>
     */
    public function getFieldsWithTableAlias(?string $tableAlias = null): array
    {
        $vals = [];
        $replace = self::aliasPrefix($tableAlias);

        foreach ($this->fields as $name => $definition) {
            $vals[$name] = $this->replaceToken($this->fields[$name], $replace);
        }

        return $vals;
    }

    /** Return a formatted string with fields like a.field1, a.field2, ..., a.fieldN */
    public function formatFields(?string $tableAlias = null): string
    {
        return implode(', ', $this->getFieldsWithTableAlias($tableAlias));
    }

    /** Return a formatted string with fields like a.field1 AS field1, a.field2 AS fields2, ... */
    public function formatFieldsWithFieldAlias(?string $tableAlias = null): string
    {
        $fields = $this->getFieldsWithTableAlias($tableAlias);

        return implode(
            ', ',
            array_map(
                fn($fieldAlias, $fieldDefinition): string => sprintf(
                    '%s as %s',
                    $fieldDefinition,
                    self::quoteIdentifier((string) $fieldAlias)
                ),
                array_keys($fields),
                $fields
            )
        );
    }

    /** String representation = formatFieldsWithFieldAlias(). */
    public function __toString(): string
    {
        return $this->formatFieldsWithFieldAlias();
    }

    /** Check if $name is not null */
    private function checkField(?string $name): static
    {
        if ($name === null) {
            throw new \InvalidArgumentException("Field name cannot be null.");
        }

        return $this;
    }

    /**
     * Check if a field exist.
     * @throws ModelException if field does not exist
     */
    private function checkFieldExist(string $name): static
    {
        if (!$this->checkField($name)->hasField($name)) {
            throw new ModelException(sprintf(
                "Field '%s' does not exist. Available fields are {%s}.",
                $name,
                implode(', ', $this->getFieldNames()
                )
            ));
        }

        return $this;
    }

    /**
     * The prefix written before the fields for a table alias: the alias is SQL written as is (an alias, a qualified
     * name or an expression such as "(result)"), never a value coming from a user.
     */
    private static function aliasPrefix(?string $tableAlias): string
    {
        return $tableAlias === null ? '' : $tableAlias . '.';
    }

    /** A quoted SQL identifier: double quotes around it, and each double quote inside doubled, as PostgreSQL reads it. */
    private static function quoteIdentifier(string $name): string
    {
        return sprintf('"%s"', str_replace('"', '""', $name));
    }

    /**
     * Replace placeholders with their quoted names.
     *
     * @param string $string field definition
     * @param string $prefix optional unquoted prefix
     * @return string
     */
    protected function replaceToken(string $string, string $prefix = ''): string
    {
        $result = preg_replace_callback(
            '/%:(\w.*):%/U',
            fn(array $matches): string => $prefix . self::quoteIdentifier($matches[1]),
            $string
        );

        // preg_replace_callback() may return null on error; fall back to the original string to honor the return type
        return $result ?? $string;
    }
}
