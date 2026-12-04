<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\Projection;

#[CoversClass(Projection::class)]
final class ProjectionTest extends TestCase
{
    private static function assertFieldDoesNotExist(callable $callable): void
    {
        try {
            $callable();
            self::fail('Expected ModelException was not thrown.');
        } catch (ModelException $e) {
            self::assertStringContainsString('does not exist', $e->getMessage());
        }
    }

    public function testConstructorEmpty(): void
    {
        self::assertSame([], new Projection('whatever')->getFieldNames());
    }

    public function testConstructorWithParameter(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertSame(['pika'], $projection->getFieldNames());
        self::assertSame('int4', $projection->getFieldType('pika'));
    }

    public function testSetField(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertSame(['pika', 'chu'], $projection->setField('chu', '%:chu:%', 'bool')->getFieldNames());
        self::assertSame('bool', $projection->getFieldType('chu'));
        self::assertSame(['pika', 'chu'], $projection->setField('chu', '%:chu:%', 'char')->getFieldNames());
        self::assertSame('char', $projection->getFieldType('chu'));
        self::assertSame(['pika', 'chu'], $projection->setField('chu', '%:chu:%', null)->getFieldNames());
        self::assertNull($projection->getFieldType('chu'));
    }

    public function testSetFieldType(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertSame('bool', $projection->setFieldType('pika', 'bool')->getFieldType('pika'));
        self::assertNull($projection->setFieldType('pika', null)->getFieldType('pika'));
        self::assertFieldDoesNotExist(fn(): Projection => $projection->setFieldType('whatever', 'whatever'));
    }

    public function testUnsetField(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertSame([], $projection->unsetField('pika')->getFieldNames());
        self::assertFieldDoesNotExist(fn(): ?string => $projection->getFieldType('pika'));
        self::assertFieldDoesNotExist(fn(): Projection => $projection->unsetField('pika'));
    }

    public function testUnsetFields(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4', 'pok' => 'int4']);
        self::assertSame([], $projection->unsetFields(['pika', 'pok'])->getFieldNames());
        self::assertFieldDoesNotExist(fn(): ?string => $projection->getFieldType('pika'));
        self::assertFieldDoesNotExist(fn(): Projection => $projection->unsetField('pok'));
    }

    public function testHasField(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertTrue($projection->hasField('pika'));
        self::assertFalse($projection->hasField('chu'));
    }

    public function testGetFieldType(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertSame('int4', $projection->getFieldType('pika'));
        self::assertFieldDoesNotExist(fn(): ?string => $projection->getFieldType('chu'));
    }

    public function testIsArray(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertFalse($projection->isArray('pika'));
        self::assertTrue($projection->setField('chu', '%:chu:%', 'int4[]')->isArray('chu'));
        self::assertFieldDoesNotExist(fn(): bool => $projection->isArray('whatever'));
    }

    public function testGetFieldNames(): void
    {
        $projection = new Projection('whatever');
        self::assertSame([], $projection->getFieldNames());
        self::assertSame(['pika'], $projection->setField('pika', '%:chu:%', 'int4')->getFieldNames());
        self::assertSame(['pika', 'chu'], $projection->setField('chu', '%:chu:%', 'char')->getFieldNames());
    }

    public function testGetFieldTypes(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4'])
            ->setField('chu', 'expression(chu)')
            ->setField('plop', 'plop', 'string')
            ;

        self::assertSame(['pika' => 'int4', 'chu' => null, 'plop' => 'string'], $projection->getFieldTypes());
    }

    public function testGetFieldWithTableAlias(): void
    {
        $projection = new Projection('whatever', ['pika' => 'int4']);
        self::assertSame('"pika"', $projection->getFieldWithTableAlias('pika'));
        self::assertSame('my_table."pika"', $projection->getFieldWithTableAlias('pika', 'my_table'));
        self::assertSame(
            'my_table."pika" / 2',
            $projection->setField('chu', '%:pika:% / 2', 'int4')->getFieldWithTableAlias('chu', 'my_table')
        );
        self::assertFieldDoesNotExist(fn(): string => $projection->getFieldWithTableAlias('whatever'));
    }

    /** PostgreSQL reads a double quote inside a quoted identifier written twice, not after a backslash. */
    public function testIdentifiersAreQuotedAsPostgresqlReadsThem(): void
    {
        $projection = new Projection('whatever')
            ->setField('a"b\\c', "'v'", 'text')
            ->setField('d', '%:e"f:% + 1', 'int4');

        self::assertSame(
            '\'v\' as "a""b\\c", t."e""f" + 1 as "d"',
            $projection->formatFieldsWithFieldAlias('t')
        );
    }

    /** The table alias is a SQL prefix written as is: it can be an expression, to read the fields of a composite. */
    public function testTableAliasCanBeAnExpression(): void
    {
        $projection = new Projection('whatever')->setField('pika', '%:pika:%', 'int4');

        self::assertSame('(result)."pika" as "pika"', $projection->formatFieldsWithFieldAlias('(result)'));
    }

    public function testGetFieldsWithTableAlias(): void
    {
        $projection = new Projection('whatever');
        self::assertSame([], $projection->getFieldsWithTableAlias());
        self::assertSame([], $projection->getFieldsWithTableAlias('my_table'));
        self::assertSame([], $projection->getFieldsWithTableAlias(null));
        self::assertSame(['pika' => '"pika"'], $projection->setField('pika', '%:pika:%', 'int4')->getFieldsWithTableAlias());
        self::assertSame(['pika' => 'my_table."pika"'], $projection->getFieldsWithTableAlias('my_table'));
        self::assertSame(
            ['pika' => '"pika"', 'chu' => '"chu"'],
            $projection->setField('chu', '%:chu:%', 'int4')->getFieldsWithTableAlias()
        );
        self::assertSame(['pika' => 'my_table."pika"', 'chu' => 'my_table."chu"'], $projection->getFieldsWithTableAlias('my_table'));
    }

    public function testFormatFields(): void
    {
        $projection = new Projection('whatever');
        self::assertSame('', $projection->formatFields());
        self::assertSame('', $projection->formatFields('my_table'));
        self::assertSame('', $projection->formatFields(null));
        self::assertSame('"pika"', $projection->setField('pika', '%:pika:%', 'int4')->formatFields());
        self::assertSame('my_table."pika"', $projection->formatFields('my_table'));
        self::assertSame('"pika"', $projection->formatFields(null));
        self::assertSame('"pika", "pika" / 2', $projection->setField('chu', '%:pika:% / 2', 'int4')->formatFields());
        self::assertSame('my_table."pika", my_table."pika" / 2', $projection->formatFields('my_table'));
    }

    public function testFormatFieldsWithTableAlias(): void
    {
        $projection = new Projection('whatever');
        self::assertSame('', $projection->formatFieldsWithFieldAlias());
        self::assertSame('', $projection->formatFieldsWithFieldAlias('my_table'));
        self::assertSame('', $projection->formatFieldsWithFieldAlias(null));
        self::assertSame('"pika" as "pika"', $projection->setField('pika', '%:pika:%', 'int4')->formatFieldsWithFieldAlias());
        self::assertSame('my_table."pika" as "pika"', $projection->formatFieldsWithFieldAlias('my_table'));
        self::assertSame('"pika" as "pika"', $projection->formatFieldsWithFieldAlias(null));
        self::assertSame(
            '"pika" as "pika", "pika" / 2 as "chu"',
            $projection->setField('chu', '%:pika:% / 2', 'int4')->formatFieldsWithFieldAlias()
        );
        self::assertSame(
            'my_table."pika" as "pika", my_table."pika" / 2 as "chu"',
            $projection->formatFieldsWithFieldAlias('my_table')
        );
    }
}
