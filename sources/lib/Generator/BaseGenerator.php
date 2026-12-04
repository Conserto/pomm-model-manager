<?php
/*
 * This file is part of Pomm's ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Generator;

use PommProject\Foundation\Exception\FoundationException;
use PommProject\Foundation\Inflector;
use PommProject\Foundation\Inspector\Inspector;
use PommProject\Foundation\ParameterHolder;
use PommProject\ModelManager\Exception\GeneratorException;
use PommProject\ModelManager\Exception\InvalidClassNameException;
use PommProject\ModelManager\Session;

/**
 * Base class for Generator
 *
 * @copyright 2014 - 2015 Grégoire HUBERT
 * @author    Grégoire HUBERT
 * @license   X11 {@link http://opensource.org/licenses/mit-license.php}
 * @abstract
 * @phpstan-type Output = array<int, array{status: string, operation: string, file: string}>
 */
abstract class BaseGenerator
{
    /** Short names of the classes the generated structure and model files import. */
    private const array IMPORTED_CLASSES = ['Model', 'ReadQueries', 'WriteQueries', 'RowStructure'];

    public function __construct(
        private Session $session,
        protected string $schema,
        protected string $relation,
        protected string $filename,
        protected string $namespace,
        protected ?string $flexibleContainer = null
    )
    {
    }

    /**
     * Output what the generator will do.
     * @param Output $output
     * @return $this
     */
    protected function outputFileCreation(array &$output): BaseGenerator
    {
        $output[] = [
            'status' => 'ok',
            'operation' => file_exists($this->filename) ? 'overwriting' : 'creating',
            'file' => $this->filename
        ];

        return $this;
    }

    /** Set the session. */
    protected function setSession(Session $session): BaseGenerator
    {
        $this->session = $session;

        return $this;
    }

    /** Return the session is set. Throw an exception otherwise. */
    protected function getSession(): Session
    {
        return $this->session;
    }

    /**
     * Shortcut to session's inspector client.
     *
     * @throws FoundationException
     */
    protected function getInspector(): Inspector
    {
        /** @var Inspector $inspector */
        $inspector = $this->getSession()->getClientUsingPooler('inspector', null);
        return $inspector;
    }

    /**
     * Called to generate the file.
     * Possible options are:
     * - force: true if files can be overwritten, false otherwise
     * @param ParameterHolder $input
     * @param Output $output
     * @return Output
     */
    abstract public function generate(ParameterHolder $input, array $output = []): array;

    /** Return the code template for files to be generated. */
    abstract protected function getCodeTemplate(): string;

    /**
     * Merge templates with given values.
     * @param array<string, ?string> $variables
     * @return string
     */
    protected function mergeTemplate(array $variables): string
    {
        $preparedVariables = [];
        foreach ($variables as $name => $value) {
            $preparedVariables[sprintf("{:%s:}", $name)] = $value;
        }

        return strtr(
            $this->getCodeTemplate(),
            $preparedVariables
        );
    }

    /**
     * A PHP single quoted string literal holding the given value. Names read from the database go through it, so that
     * a quote or a backslash in them cannot end the string in the generated code.
     */
    protected function phpString(string $value): string
    {
        return sprintf("'%s'", addcslashes($value, "'\\"));
    }

    /**
     * The given text, made safe for a PHPDoc block: a '*' followed by '/' would end the comment in the generated code.
     */
    protected function phpDocText(string $text): string
    {
        return str_replace('*/', '*\\/', $text);
    }

    /**
     * Return the class name of the generated code: the class_name parameter when given and not empty, the relation
     * name in StudlyCaps otherwise. Give the same class_name to the structure, model and entity generators of a
     * relation: the generated model refers to the entity and structure classes by this name. Name the generated files
     * after it too, so that an autoloader finds the classes.
     *
     * The class cannot take the short name of a class the generated files import. The three generators refuse the
     * same names (Model, ReadQueries, WriteQueries, RowStructure), so that they all accept or all refuse a relation,
     * except the short name of the flexible container: only the entity generator knows it. A caller that generates
     * the three files checks that one before running them, or the structure and model are written and the entity
     * refused.
     *
     * @param list<string> $importedClasses Other short names the generated file imports.
     * @throws InvalidClassNameException when the class name is refused: another class_name fixes it
     * @throws GeneratorException when the class_name parameter is not a string
     */
    protected function getClassName(ParameterHolder $input, array $importedClasses = []): string
    {
        $className = $input->getParameter('class_name');

        if ($className === null || $className === '') {
            $className = Inflector::studlyCaps($this->relation);
        }

        if (!is_string($className)) {
            throw new GeneratorException(sprintf(
                "The class_name parameter must be a string, %s given (relation '%s.%s').",
                get_debug_type($className),
                $this->schema,
                $this->relation
            ));
        }

        $this->checkClassName($className);

        foreach ([...self::IMPORTED_CLASSES, ...$importedClasses] as $importedClass) {
            if (strcasecmp($className, $importedClass) === 0) {
                throw new InvalidClassNameException(sprintf(
                    "'%s' is the name of a class the generated files import (relation '%s.%s'): give another class_name.",
                    $className,
                    $this->schema,
                    $this->relation
                ));
            }
        }

        return $className;
    }

    /**
     * Check that a class name is a valid PHP class name, which the generated code declares and uses as is: the right
     * characters, and not a word PHP reserves.
     *
     * @throws InvalidClassNameException
     */
    protected function checkClassName(string $className): string
    {
        // Words PHP refuses as a class name (keywords, magic constants, and reserved type names).
        $reserved = [
            '__class__', '__dir__', '__file__', '__function__', '__halt_compiler', '__line__', '__method__',
            '__namespace__', '__property__', '__trait__', 'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
            'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor',
            'endforeach', 'endif', 'endswitch', 'endwhile', 'eval', 'exit', 'extends', 'false', 'final', 'finally',
            'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include',
            'include_once', 'instanceof', 'insteadof', 'int', 'interface', 'isset', 'iterable', 'list', 'match',
            'mixed', 'namespace', 'never', 'new', 'null', 'object', 'or', 'parent', 'print', 'private', 'protected',
            'public', 'readonly', 'require', 'require_once', 'return', 'self', 'static', 'string', 'switch', 'throw',
            'trait', 'true', 'try', 'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
        ];

        if (preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*\z/', $className) !== 1
            || in_array(strtolower($className), $reserved, true)
        ) {
            throw new InvalidClassNameException(sprintf(
                "'%s' is not a valid PHP class name (relation '%s.%s').",
                $className,
                $this->schema,
                $this->relation
            ));
        }

        return $className;
    }

    /**
     * Write the generated content to a file.
     *
     * @throws GeneratorException
     */
    protected function saveFile(string $filename, string $content): BaseGenerator
    {
        if (!file_exists(dirname($filename))
            && mkdir(dirname($filename), 0777, true) === false
        ) {
            throw new GeneratorException(
                sprintf("Could not create directory '%s'.", dirname($filename))
            );
        }

        if (file_put_contents($filename, $content) === false) {
            throw new GeneratorException(
                sprintf("Could not open '%s' for writing.", $filename)
            );
        }

        return $this;
    }

    /**
     * Check if the file exists and if the write is forced.
     *
     * @throws GeneratorException
     */
    protected function checkOverwrite(ParameterHolder $input): BaseGenerator
    {
        if (file_exists($this->filename) && $input->getParameter('force') !== true) {
            throw new GeneratorException(
                sprintf("Cannot overwrite file '%s' without --force option.", $this->filename)
            );
        }

        return $this;
    }
}
