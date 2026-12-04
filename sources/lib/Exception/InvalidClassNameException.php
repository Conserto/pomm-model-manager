<?php
/*
 * This file is part of Pomm's ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Exception;

/**
 * The class name of the generated code (the relation name in StudlyCaps, or the class_name parameter) is refused:
 * not a valid PHP class name, a word PHP reserves, or the name of a class the generated files import.
 * Giving another class_name fixes it.
 *
 * @see GeneratorException
 */
class InvalidClassNameException extends GeneratorException
{
}
