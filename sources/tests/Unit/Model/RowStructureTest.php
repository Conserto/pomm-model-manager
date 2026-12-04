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
use PommProject\ModelManager\Model\RowStructure as PommRowStructure;

#[CoversClass(PommRowStructure::class)]
final class RowStructureTest extends TestCase
{
    public function testInherits(): void
    {
        $structure = new GoodStructure();
        self::assertSame($structure, $structure->inherits(new ChuStructure()));
        self::assertSame(['pika' => 'int4', 'chu' => 'bool'], $structure->getDefinition());
    }

    public function testAddField(): void
    {
        $structure = new GoodStructure();
        self::assertSame(['pika' => 'int4'], $structure->getDefinition());
        self::assertSame(['pika' => 'int4', 'chu' => 'bool'], $structure->addField('chu', 'bool')->getDefinition());
    }

    public function testGetFieldNames(): void
    {
        $structure = new GoodStructure();
        self::assertSame(['pika'], $structure->getFieldNames());
        self::assertSame(['pika', 'chu'], $structure->addField('chu', 'bool')->getFieldNames());
    }

    public function testHasField(): void
    {
        $structure = new GoodStructure();
        self::assertTrue($structure->hasField('pika'));
        self::assertFalse($structure->hasField('chu'));
        self::assertTrue($structure->addField('chu', 'bool')->hasField('chu'));
    }

    public function testGetTypeFor(): void
    {
        $structure = new GoodStructure();
        self::assertSame('int4', $structure->getTypeFor('pika'));

        try {
            $structure->getTypeFor('chu');
            self::fail('Expected ModelException was not thrown.');
        } catch (ModelException $e) {
            self::assertStringContainsString("Field 'chu' is not defined", $e->getMessage());
        }

        self::assertSame('bool', $structure->addField('chu', 'bool')->getTypeFor('chu'));
    }

    public function testGetDefinition(): void
    {
        $structure = new GoodStructure();
        self::assertSame(['pika' => 'int4'], $structure->getDefinition());
        self::assertSame(['pika' => 'int4', 'chu' => 'bool'], $structure->addField('chu', 'bool')->getDefinition());
    }

    public function testGetRelation(): void
    {
        self::assertSame('pika', (new GoodStructure())->getRelation());
    }

    /** @return array<string, array{string, string}> */
    public static function reportedTypeNameProvider(): array
    {
        return [
            'plain' => ['public.account', 'public.account'],
            'without schema' => ['account', 'account'],
            'quoted parts' => ['"user"."My-Table"', 'user.My-Table'],
            'doubled quote' => ['public."a""b"', 'public.a"b'],
            'unquoted capitals' => ['MySchema."Order"', 'myschema.Order'],
            'unquoted mixed case' => ['public.MyTable', 'public.mytable'],
            'inline relation' => ['(values (1)) as t (a)', '(values (1)) as t (a)'],
        ];
    }

    #[DataProvider('reportedTypeNameProvider')]
    public function testGetReportedTypeName(string $relation, string $reported): void
    {
        self::assertSame($reported, (new PommRowStructure())->setRelation($relation)->getReportedTypeName());
    }

    public function testGetPrimaryKey(): void
    {
        self::assertSame([], (new GoodStructure())->getPrimaryKey());
        self::assertSame(['chu'], (new ChuStructure())->getPrimaryKey());
    }

    public function testArrayAccess(): void
    {
        $structure = new GoodStructure();
        self::assertSame('int4', $structure['pika']);
        $structure['chu'] = 'bool';
        self::assertTrue(isset($structure['chu']));

        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('Cannot unset a structure field');
        unset($structure['chu']);
    }
}

class GoodStructure extends PommRowStructure
{
    public function __construct()
    {
        $this->relation                  = 'pika';
        $this->fieldDefinitions['pika'] = 'int4';
    }
}

class ChuStructure extends PommRowStructure
{
    public function __construct()
    {
        $this->relation                 = 'chu';
        $this->fieldDefinitions['chu'] = 'bool';
        $this->primaryKey              = ['chu'];
    }
}
