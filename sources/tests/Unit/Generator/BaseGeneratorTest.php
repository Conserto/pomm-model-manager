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
use PommProject\ModelManager\Exception\GeneratorException;
use PommProject\ModelManager\Exception\InvalidClassNameException;
use PommProject\ModelManager\Generator\BaseGenerator;
use PommProject\ModelManager\Generator\EntityGenerator;
use PommProject\ModelManager\Generator\ModelGenerator;
use PommProject\ModelManager\Generator\StructureGenerator;
use PommProject\ModelManager\Model\FlexibleEntity;
use PommProject\ModelManager\Model\Model;
use PommProject\ModelManager\Tests\Unit\BaseTestCase;

/**
 * The class name of the generated code: the class_name parameter, or the relation name in StudlyCaps.
 */
#[CoversClass(BaseGenerator::class)]
#[CoversClass(StructureGenerator::class)]
#[CoversClass(ModelGenerator::class)]
#[CoversClass(EntityGenerator::class)]
final class BaseGeneratorTest extends BaseTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sprintf('%s/pomm-generator-%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        $this->buildSession()->getConnection()->executeAnonymousQuery(
            "create table pomm_test.list (id int4 primary key, label text); insert into pomm_test.list values (1, 'one')"
        );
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

    /**
     * A relation whose name is not a valid PHP class name (here a reserved word) is generated under the class name
     * given by the class_name parameter: the structure, model and entity work together.
     */
    public function testClassNameParameterNamesTheGeneratedClasses(): void
    {
        $session = $this->buildSession();
        $namespace = 'PommProject\ModelManager\Tests\Generated' . bin2hex(random_bytes(4));
        $parameters = new ParameterHolder(['class_name' => 'ItemList']);

        new StructureGenerator($session, 'pomm_test', 'list', $this->directory . '/ItemListStructure.php', $namespace . '\AutoStructure')
            ->generate($parameters);
        new ModelGenerator($session, 'pomm_test', 'list', $this->directory . '/ItemListModel.php', $namespace)
            ->generate($parameters);
        new EntityGenerator($session, 'pomm_test', 'list', $this->directory . '/ItemList.php', $namespace, FlexibleEntity::class)
            ->generate($parameters);

        foreach (['ItemListStructure', 'ItemListModel', 'ItemList'] as $file) {
            require $this->directory . '/' . $file . '.php';
        }

        /** @var class-string<Model<FlexibleEntity>> $modelClass */
        $modelClass = $namespace . '\ItemListModel';
        $entity = $session->getModel($modelClass)->findAll()->current();

        self::assertInstanceOf($namespace . '\ItemList', $entity);
        self::assertSame(['id' => 1, 'label' => 'one'], $entity->extract());
    }

    /** An empty class_name is not given: the relation name is used, as with no parameter. */
    public function testEmptyClassNameParameterUsesTheRelationName(): void
    {
        $this->expectException(InvalidClassNameException::class);
        $this->expectExceptionMessage("'List' is not a valid PHP class name");
        new StructureGenerator($this->buildSession(), 'pomm_test', 'list', $this->directory . '/S.php', 'App')
            ->generate(new ParameterHolder(['class_name' => '']));
    }

    /** A class_name that is not a string is a programming error, not a class name to change. */
    public function testClassNameParameterMustBeAString(): void
    {
        try {
            new ModelGenerator($this->buildSession(), 'pomm_test', 'list', $this->directory . '/M.php', 'App')
                ->generate(new ParameterHolder(['class_name' => ['ItemList']]));
            self::fail('A class_name that is not a string was accepted.');
        } catch (GeneratorException $e) {
            self::assertNotInstanceOf(InvalidClassNameException::class, $e);
            self::assertStringContainsString('The class_name parameter must be a string, array given', $e->getMessage());
        }
    }

    /** @return array<string, array{class-string<BaseGenerator>, string}> */
    public static function importedClassProvider(): array
    {
        return [
            'model: Model' => [ModelGenerator::class, 'model'],
            'model: trait' => [ModelGenerator::class, 'WriteQueries'],
            'entity: flexible container' => [EntityGenerator::class, 'FlexibleEntity'],
            'structure: RowStructure' => [StructureGenerator::class, 'RowStructure'],
            // The three generators refuse the same names, except the flexible container's: only the entity knows it.
            'structure: Model' => [StructureGenerator::class, 'Model'],
            'entity: ReadQueries' => [EntityGenerator::class, 'ReadQueries'],
            'model: RowStructure' => [ModelGenerator::class, 'RowStructure'],
        ];
    }

    /**
     * A class named as a class the generated files import would declare a class twice, or point at the imported one.
     *
     * @param class-string<BaseGenerator> $generatorClass
     */
    #[DataProvider('importedClassProvider')]
    public function testClassNameOfAnImportedClassIsRefused(string $generatorClass, string $className): void
    {
        $arguments = [$this->buildSession(), 'pomm_test', 'list', $this->directory . '/G.php', 'App'];

        if ($generatorClass === EntityGenerator::class) {
            $arguments[] = FlexibleEntity::class;
        }

        $this->expectException(InvalidClassNameException::class);
        $this->expectExceptionMessage(sprintf("'%s' is the name of a class the generated files import", $className));
        new $generatorClass(...$arguments)->generate(new ParameterHolder(['class_name' => $className]));
    }

    /** @return array<string, array{?string}> */
    public static function invalidFlexibleContainerProvider(): array
    {
        return ['none' => [null], 'empty' => [''], 'code' => ['App\\Container; echo 1']];
    }

    /** Without a valid flexible container, the generated entity would not parse. */
    #[DataProvider('invalidFlexibleContainerProvider')]
    public function testEntityNeedsAFlexibleContainerClass(?string $flexibleContainer): void
    {
        try {
            new EntityGenerator($this->buildSession(), 'pomm_test', 'list', $this->directory . '/E.php', 'App', $flexibleContainer)
                ->generate(new ParameterHolder(['class_name' => 'ItemList']));
            self::fail('An invalid flexible container was accepted.');
        } catch (GeneratorException $e) {
            // The flexible container is not the class name of the relation: another class_name would not fix it.
            self::assertNotInstanceOf(InvalidClassNameException::class, $e);
            self::assertStringContainsString('is not a class name', $e->getMessage());
        }
    }

    /** The class name is checked before the existing file: a bad name is reported first. */
    public function testClassNameIsCheckedBeforeTheExistingFile(): void
    {
        mkdir($this->directory);
        $file = $this->directory . '/E.php';
        touch($file);

        $this->expectException(InvalidClassNameException::class);
        $this->expectExceptionMessage("'List' is not a valid PHP class name");
        new EntityGenerator($this->buildSession(), 'pomm_test', 'list', $file, 'App', FlexibleEntity::class)
            ->generate(new ParameterHolder());
    }
}
