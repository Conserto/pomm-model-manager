<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Unit\Generator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PommProject\Foundation\ParameterHolder;
use PommProject\Foundation\Session\Session;
use PommProject\ModelManager\Exception\InvalidClassNameException;
use PommProject\ModelManager\Generator\BaseGenerator;
use PommProject\ModelManager\Generator\EntityGenerator;
use PommProject\ModelManager\Generator\ModelGenerator;
use PommProject\ModelManager\Generator\StructureGenerator;
use PommProject\ModelManager\Model\RowStructure;
use PommProject\ModelManager\Tests\Unit\BaseTestCase;

/**
 * Names and comments read from the database end up in generated PHP code: they must not be able to change it.
 */
#[CoversClass(StructureGenerator::class)]
#[CoversClass(ModelGenerator::class)]
#[CoversClass(EntityGenerator::class)]
#[CoversClass(BaseGenerator::class)]
final class StructureGeneratorTest extends BaseTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sprintf('%s/pomm-generator-%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        $this->buildSession()->getConnection()->executeAnonymousQuery(<<<'SQL'
create table pomm_test."we'ird" ("id'x" int4 primary key, "a'b\c" text, "d" int4[]);
comment on table pomm_test."we'ird" is 'table */ echo "table comment ran"; /* end';
comment on column pomm_test."we'ird"."d" is 'column */ echo "column comment ran"; /* end';
SQL);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function testNamesAndCommentsCannotChangeTheGeneratedCode(): void
    {
        $filename = $this->directory . '/WeirdStructure.php';
        $namespace = 'PommProject\ModelManager\Tests\Generated' . bin2hex(random_bytes(4));

        new StructureGenerator($this->buildSession(), 'pomm_test', "we'ird", $filename, $namespace)
            ->generate(new ParameterHolder(['class_name' => 'WeirdStructure']));

        exec(sprintf('%s -l %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($filename)), $lint, $status);
        self::assertSame(0, $status, implode("\n", $lint));

        ob_start();
        require $filename;
        self::assertSame('', ob_get_clean(), 'Loading the generated file ran code from a comment.');

        $class = $namespace . '\WeirdStructure';
        $structure = new $class();
        self::assertInstanceOf(RowStructure::class, $structure);
        self::assertSame('pomm_test."we\'ird"', $structure->getRelation());
        self::assertSame(["id'x"], $structure->getPrimaryKey());
        self::assertSame(["id'x" => 'int4', "a'b\\c" => 'text', 'd' => 'int4[]'], $structure->getDefinition());
        self::assertStringContainsString('table *\/ echo', (string) file_get_contents($filename));
    }

    /** The relation is written so that the queries of the model can use it as is. */
    public function testRelationIsQuotedWhenNeeded(): void
    {
        $session = $this->buildSession();
        $session->getConnection()->executeAnonymousQuery(
            'create table pomm_test."my-table" (id int4); create table pomm_test."Order" (id int4); create table pomm_test.plain_name (id int4)'
        );
        $namespace = 'PommProject\ModelManager\Tests\Generated' . bin2hex(random_bytes(4));

        foreach (['my-table' => 'pomm_test."my-table"', 'Order' => 'pomm_test."Order"', 'plain_name' => 'pomm_test.plain_name'] as $relation => $sql) {
            $class = 'S' . bin2hex(random_bytes(4));
            $filename = sprintf('%s/%s.php', $this->directory, $class);
            new StructureGenerator($session, 'pomm_test', $relation, $filename, $namespace)
                ->generate(new ParameterHolder(['class_name' => $class]));
            require $filename;

            $structure = new ($namespace . '\\' . $class)();
            self::assertInstanceOf(RowStructure::class, $structure);
            self::assertSame($sql, $structure->getRelation());
            $session->getConnection()->executeAnonymousQuery(sprintf('select count(*) from %s', $structure->getRelation()));
        }
    }

    /** @return array<string, array{string, string}> */
    public static function reservedWordProvider(): array
    {
        return [
            'keyword' => ['list', 'List'],
            'die' => ['die', 'Die'],
        ];
    }

    #[DataProvider('reservedWordProvider')]
    public function testReservedWordIsRefusedAsClassName(string $relation, string $className): void
    {
        $this->expectException(InvalidClassNameException::class);
        $this->expectExceptionMessage(sprintf("'%s' is not a valid PHP class name", $className));
        new EntityGenerator($this->buildSession(), 'pomm_test', $relation, $this->directory . '/E.php', 'App', 'App\Container')
            ->generate(new ParameterHolder());
    }

    /** @return array<string, array{string}> */
    public static function reservedClassNameParameterProvider(): array
    {
        return ['halt compiler' => ['__halt_compiler'], 'magic constant' => ['__CLASS__']];
    }

    /** A class name given by the class_name parameter is checked too. */
    #[DataProvider('reservedClassNameParameterProvider')]
    public function testReservedClassNameParameterIsRefused(string $className): void
    {
        $this->expectException(InvalidClassNameException::class);
        $this->expectExceptionMessage(sprintf("'%s' is not a valid PHP class name", $className));
        new StructureGenerator($this->buildSession(), 'pomm_test', "we'ird", $this->directory . '/S.php', 'App')
            ->generate(new ParameterHolder(['class_name' => $className]));
    }

    /** A schema named with a reserved SQL word is quoted too. */
    public function testReservedSchemaNameIsQuoted(): void
    {
        $session = $this->buildSession();
        $session->getConnection()->executeAnonymousQuery('drop schema if exists "user" cascade; create schema "user"; create table "user".account (id int4)');

        try {
            $filename = $this->directory . '/Account.php';
            new StructureGenerator($session, 'user', 'account', $filename, 'App')->generate(new ParameterHolder());

            self::assertStringContainsString("->setRelation('\"user\".account')", (string) file_get_contents($filename));
            $session->getConnection()->executeAnonymousQuery('select count(*) from "user".account');
        } finally {
            $session->getConnection()->executeAnonymousQuery('drop schema if exists "user" cascade');
        }
    }

    public function testInvalidClassNameIsRefused(): void
    {
        $session = $this->buildSession();
        $generators = [
            new StructureGenerator($session, 'pomm_test', "we'ird", $this->directory . '/S.php', 'App'),
            new ModelGenerator($session, 'pomm_test', "we'ird", $this->directory . '/M.php', 'App'),
            new EntityGenerator($session, 'pomm_test', "we'ird", $this->directory . '/E.php', 'App', 'App\Container'),
        ];

        foreach ($generators as $generator) {
            try {
                $generator->generate(new ParameterHolder());
                self::fail(sprintf('%s accepted an invalid class name.', $generator::class));
            } catch (InvalidClassNameException $e) {
                self::assertStringContainsString("'We'ird' is not a valid PHP class name", $e->getMessage());
            }
        }

        self::assertDirectoryDoesNotExist($this->directory);
    }

    public function testTableWithoutColumn(): void
    {
        $session = $this->buildSession();
        $session->getConnection()->executeAnonymousQuery('create table pomm_test.empty_table ()');
        $filename = $this->directory . '/EmptyTable.php';

        new StructureGenerator($session, 'pomm_test', 'empty_table', $filename, 'App')->generate(new ParameterHolder());

        self::assertStringContainsString("->setRelation('pomm_test.empty_table')", (string) file_get_contents($filename));
    }
}
