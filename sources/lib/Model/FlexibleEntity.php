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

use PommProject\Foundation\Inflector;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleContainer;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleEntityInterface;

/**
 * Parent for entity classes.
 *
 * @copyright 2014 - 2015 Grégoire HUBERT
 * @author    Grégoire HUBERT <hubert.greg@gmail.com>
 * @license   MIT/X11 {@link http://opensource.org/licenses/mit-license.php}
 * @implements \ArrayAccess<string, mixed>
 */
abstract class FlexibleEntity extends FlexibleContainer implements \ArrayAccess
{
    public static bool $strict = true;
    /**
     * Names of the custom "has" methods, per entity class.
     *
     * @var array<class-string<FlexibleEntity>, list<string>>
     */
    private static array $hasMethods = [];

    /**
     * Instantiate the entity and hydrate it with the given values.
     *
     * @param array<string, mixed>|null $values Optional starting values.
     */
    public function __construct(?array $values = null)
    {
        if ($values !== null) {
            $this->hydrate($values);
        }
    }

    /**
     * Returns the $var value
     *
     * @param string|string[] $var Key(s) you want to retrieve value from.
     * @return mixed
     * @throws  ModelException if strict and the attribute does not exist.
     */
    final public function get(string|array $var): mixed
    {
        if (is_array($var)) {
            return array_intersect_key($this->container, array_flip($var));
        } elseif ($this->has($var)) {
            return $this->container[$var];
        } elseif (static::$strict === true) {
            throw new ModelException(sprintf("No such key '%s'.", $var));
        }

        return null;
    }

    /** Returns true if the given key exists. */
    final public function has(string $var): bool
    {
        return isset($this->container[$var]) || array_key_exists($var, $this->container);
    }

    /**
     * Set a value in the var holder.
     *
     * @param string $var Attribute name.
     * @param mixed $value Attribute value.
     */
    final public function set(string $var, mixed $value): static
    {
        $this->container[$var] = $value;
        $this->touch();
        $this->addModifiedColumn($var);

        return $this;
    }

    /**
     * When the corresponding attribute is an array, call this method to set values.
     *
     * @throws ModelException
     */
    public function add(string $var, mixed $value): static
    {
        if ($this->has($var)) {
            if (is_array($this->container[$var])) {
                $this->container[$var][] = $value;
            } else {
                throw new ModelException(sprintf("Field '%s' exists and is not an array.", $var));
            }
        } else {
            $this->container[$var] = [$value];
        }
        $this->touch();
        $this->addModifiedColumn($var);

        return $this;
    }

    /**
     * Drop an attribute from the var holder.
     *
     * @param string $offset Attribute name.
     */
    final public function clear(string $offset): static
    {
        if ($this->has($offset)) {
            unset($this->container[$offset]);
            $this->touch();
            $this->removeModifiedColumn($offset);
        }

        return $this;
    }

    /**
     * Allows dynamic methods getXxx, setXxx, hasXxx, addXxx or clearXxx.
     *
     * @throws  ModelException if method does not exist.
     */
    public function __call(string $method, array $arguments): mixed
    {
        [$operation, $attribute] = $this->extractMethodName($method);

        if (in_array($operation, ['set', 'add'], true) && !array_key_exists(0, $arguments)) {
            throw new ModelException(sprintf('Missing value for method "%s:%s()"', static::class, $method));
        }

        return match ($operation) {
            'set' => $this->set($attribute, $arguments[0]),
            'get' => $this->get($attribute),
            'add' => $this->add($attribute, $arguments[0]),
            'has' => $this->has($attribute),
            'clear' => $this->clear($attribute),
            default => throw new ModelException(sprintf('No such method "%s:%s()"', static::class, $method)),
        };
    }

    /**
     * Make all keys lowercase and hydrate the object.
     * @param array<array-key, mixed> $values
     * @return FlexibleEntityInterface
     */
    public function convert(array $values): FlexibleEntityInterface
    {
        $tmp = [];

        foreach ($values as $key => $value) {
            $tmp[strtolower((string)$key)] = $value;
        }

        return $this->hydrate($tmp);
    }

    /**
     * Returns the fields flatten as arrays.
     *
     * The complex stuff in here is when there is an array, since all elements
     * in arrays are the same type, we check only its first value to know if we need
     * to traverse it or not.
     *
     * @see FlexibleEntityInterface
     */
    public function extract(): array
    {
        $arrayRecurse = function (mixed $val) use (&$arrayRecurse) {
            if (is_scalar($val)) {
                return $val;
            }

            if (is_array($val)) {
                if (is_array(current($val)) || (current($val) instanceof FlexibleEntityInterface)) {
                    return array_map($arrayRecurse, $val);
                } else {
                    return $val;
                }
            }

            if ($val instanceof FlexibleEntityInterface) {
                return $val->extract();
            }

            return $val;
        };


        return array_map($arrayRecurse, array_merge($this->container, $this->getCustomFields()));
    }

    /**
     * getCustomFields
     *
     * Return a list of custom methods with has() accessor.
     *
     * @access  private
     * @return  array<string, mixed>
     */
    private function getCustomFields(): array
    {
        $customFields = [];

        foreach (self::$hasMethods[static::class] ??= static::getHasMethods($this) as $method) {
            $hasMethod = sprintf('has%s', $method);
            if ($this->{$hasMethod}() === true) {
                $getMethod = sprintf('get%s', $method);
                $customFields[Inflector::underscore(lcfirst((string) $method))] = $this->{$getMethod}();
            }
        }

        return $customFields;
    }

    /** @see FlexibleEntityInterface */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator(array_merge($this->container, $this->getCustomFields()));
    }

    /**
     * PHP magic to set attributes.
     *
     * @param string $var Attribute name.
     * @param mixed $value Attribute value.
     * @return void
     */
    public function __set(string $var, mixed $value): void
    {
        $methodName = "set" . Inflector::studlyCaps($var);
        $this->$methodName($value);
    }

    /**
     * PHP magic to get attributes.
     *
     * @param string $var Attribute name.
     * @return mixed Attribute value.
     */
    public function __get(string $var): mixed
    {
        $methodName = "get" . Inflector::studlyCaps($var);

        return $this->$methodName();
    }

    /**
     * Easy value check.
     *
     * @param string $var
     * @return  bool
     */
    public function __isset(string $var): bool
    {
        $methodName = "has" . Inflector::studlyCaps($var);

        return (bool) $this->$methodName();
    }

    /**
     * Clear an attribute.
     *
     * @param string $var
     * @return void
     */
    public function __unset(string $var): void
    {
        $methodName = "clear" . Inflector::studlyCaps($var);
        $this->$methodName();
    }

    /**
     * {@inheritdoc}
     */
    public function offsetExists(mixed $offset): bool
    {
        if (!is_string($offset)) {
            return false;
        }

        $methodName = "has" . Inflector::studlyCaps($offset);

        return (bool) $this->$methodName();
    }

    /**
     * {@inheritdoc}
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (!is_string($offset)) {
            throw new \InvalidArgumentException('Offset must be a string.');
        }

        $this->__set($offset, $value);
    }

    /**
     * {@inheritdoc}
     */
    public function offsetGet(mixed $offset): mixed
    {
        if (!is_string($offset)) {
            throw new \InvalidArgumentException('Offset must be a string.');
        }

        return $this->__get($offset);
    }

    /**
     * {@inheritdoc}
     */
    public function offsetUnset(mixed $offset): void
    {
        if (!is_string($offset)) {
            throw new \InvalidArgumentException('Offset must be a string.');
        }

        $this->clear($offset);
    }

    /**
     * Return the custom "has" methods of the entity's class. The list is computed once per class, when getIterator()
     * or extract() is first called, and cached to boost performances.
     *
     * @return list<string>
     */
    protected static function getHasMethods(FlexibleEntity $entity): array
    {
        $hasMethods = [];

        foreach (get_class_methods($entity) as $method) {
            if (preg_match('/^has([A-Z].*)$/', (string)$method, $matches)) {
                $hasMethods[] = $matches[1];
            }
        }

        return $hasMethods;
    }
}
