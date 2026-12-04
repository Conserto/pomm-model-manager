<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Unit\Converter;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PommProject\Foundation\Converter\PgHstore;
use PommProject\Foundation\Exception\ConverterException;
use PommProject\Foundation\Session\Session;
use PommProject\ModelManager\Converter\PgEntity;
use PommProject\ModelManager\Model\RowStructure;
use PommProject\ModelManager\Tests\Fixture\ComplexFixture;
use PommProject\ModelManager\Tests\Fixture\ComplexFixtureModel;
use PommProject\ModelManager\Tests\Fixture\ComplexFixtureStructure;
use PommProject\ModelManager\Tests\Fixture\ComplexNumber;
use PommProject\ModelManager\Tests\Fixture\ComplexNumberStructure;
use PommProject\ModelManager\Tests\Unit\BaseTestCase;

#[CoversClass(PgEntity::class)]
final class PgEntityTest extends BaseTestCase
{
    protected function initializeSession(Session $session): void
    {
        parent::initializeSession($session);
        $session
            ->getPoolerForType('converter')
            ->getConverterHolder()
            ->registerConverter('HStore', new PgHstore(), ['hstore'])
            ;
    }

    private function getComplexNumberConverter(): PgEntity
    {
        return new PgEntity(ComplexNumber::class, new ComplexNumberStructure());
    }

    private function getComplexFixtureConverter(): PgEntity
    {
        return new PgEntity(ComplexFixture::class, new ComplexFixtureStructure());
    }

    public function testFromPg(): void
    {
        // Row types are converted into entities.
        $entity = $this->getComplexNumberConverter()->fromPg(
            '(1.233,2.344)',
            'complex_number',
            $this->setUpSession($this->buildSession())
        );
        self::assertInstanceOf(ComplexNumber::class, $entity);
        self::assertSame(1.233, $entity['real']);
        self::assertSame(2.344, $entity['imaginary']);

        // Null values return null.
        self::assertNull(
            $this->getComplexNumberConverter()->fromPg(null, 'complex_number', $this->setUpSession($this->buildSession()))
        );
    }

    public function testComplexFromPg(): void
    {
        $converter = $this->getComplexFixtureConverter();
        $session = $this->setUpSession($this->buildSession());
        $entity = $converter->fromPg(
                '(1,,"(1.233,2.344)","{""(3.455,4.566)"",""(5.677,6.788)"",NULL}","2014-10-24 12:44:40.021324+00","{""1982-04-21 23:12:43+00""}")',
                'complex_fixture',
                $session
            );

        self::assertInstanceOf(ComplexFixture::class, $entity);
        self::assertSame(1, $entity['id']);
        self::assertInstanceOf(ComplexNumber::class, $entity['complex_number']);
        self::assertCount(3, $entity['complex_numbers']);
        self::assertNull($entity['version_id']);
        self::assertNull($converter->fromPg('', 'complex_fixture', $session));

        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())
            ->setRelation('some_type')
            ->addField('a_field', 'int4')
            ->addField('a_null_field', 'bool')
            ->addField('some_fields', 'int4[]')
            ->addField('a_hstore', 'hstore')
        );
        // As PostgreSQL writes row(34, null::bool, '{4,3}'::int4[], hstore('pika', '\"chu, rechu')).
        $line = <<<'ROW'
(34,,"{4,3}","""pika""=>""\\\\\\""chu, rechu""")
ROW;
        $entity = $converter->fromPg($line, 'some_type', $session);
        self::assertInstanceOf(ComplexFixture::class, $entity);
        self::assertSame(34, $entity['a_field']);
        self::assertNull($entity['a_null_field']);
        self::assertSame([4, 3], $entity['some_fields']);
        self::assertSame(['pika' => '\\"chu, rechu'], $entity['a_hstore']);
    }

    public function testFromPgWithJson(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())
            ->setRelation('some_type')
            ->addField('a_field', 'int4')
            ->addField('a_null_field', 'bool')
            ->addField('a_json', 'jsonb')
        );
        $line = <<<"ROW"
(34,,"{""a"": {""b"": ""c\\\\""pika\\\\""""}}")
ROW;
        $entity = $converter->fromPg($line, 'some_type', $session);
        self::assertSame(['a' => ['b' => 'c"pika"']], $entity['a_json']);
    }

    /** @return array<string, array{ComplexFixture}> */
    public static function complexFixtureProvider(): array
    {
        return [
            'complex fixture' => [
                new ComplexFixture([
                    'id' => 1,
                    'version_id' => null,
                    'complex_number' => new ComplexNumber(['real' => 1.233, 'imaginary' => 2.344]),
                    'complex_numbers' =>
                        [
                            new ComplexNumber(['real' => 3.455, 'imaginary' => 4.566]),
                            new ComplexNumber(['real' => 5.677, 'imaginary' => 6.788]),
                            null,
                        ],
                    'created_at' => new \DateTime('2014-10-24 12:44:40.021324+00'),
                    'updated_at' => [new \DateTime('1982-04-21 23:12:43+00')]
                ]),
            ],
        ];
    }

    #[DataProvider('complexFixtureProvider')]
    public function testToPg(ComplexFixture $complexFixture): void
    {
        $converter = $this->getComplexFixtureConverter();
        $session = $this->setUpSession($this->buildSession());

        self::assertSame(
            "row(int4 '1',NULL::int4,row(float8 '1.233',float8 '2.344')::pomm_test.complex_number,ARRAY[row(float8 '3.455',float8 '4.566')::pomm_test.complex_number,row(float8 '5.677',float8 '6.788')::pomm_test.complex_number,NULL::pomm_test.complex_number]::pomm_test.complex_number[],timestamptz '2014-10-24 12:44:40.021324+00:00',ARRAY[timestamptz '1982-04-21 23:12:43.000000+00:00']::timestamptz[])::complex_fixture",
            $converter->toPg($complexFixture, 'complex_fixture', $session)
        );
        self::assertSame('NULL::complex_fixture', $converter->toPg(null, 'complex_fixture', $session));
    }

    public function testInvalidDataToPg(): void
    {
        $converter = $this->getComplexFixtureConverter();
        $session = $this->setUpSession($this->buildSession());

        $this->expectException(\TypeError::class);
        $converter->toPg(new \stdClass(), 'complex_fixture', $session);
    }

    #[DataProvider('complexFixtureProvider')]
    public function testToPgStandardFormat(ComplexFixture $complexFixture): void
    {
        $converter          = $this->getComplexFixtureConverter();
        $session            = $this->setUpSession($this->buildSession());
        $row                = '(1,,"(1.233,2.344)","{\\"(3.455,4.566)\\",\\"(5.677,6.788)\\",NULL}","2014-10-24 12:44:40.021324+00:00","{\\"1982-04-21 23:12:43.000000+00:00\\"}")';
        $session->getModel(ComplexFixtureModel::class);

        self::assertNull($converter->toPgStandardFormat(null, 'complex_fixture', $session));
        self::assertSame($row, $converter->toPgStandardFormat($complexFixture, 'complex_fixture', $session));
        self::assertInstanceOf(
            ComplexFixture::class,
            $this->sendAsPostgresParameter($complexFixture, 'complex_fixture', $session)
        );
    }

    private function sendAsPostgresParameter(mixed $value, string $type, Session $session): mixed
    {
        $result = $session
            ->getQueryManager()
            ->query(
                sprintf("select $*::%s as my_test", $type),
                [$value]
            )
            ->current()
            ;

        return $result['my_test'];
    }
    private function getTextEntityConverter(): PgEntity
    {
        return new PgEntity(
            ComplexFixture::class,
            (new RowStructure())
                ->setRelation('pomm_test.text_entity')
                ->addField('a', 'text')
                ->addField('b', 'text')
                ->addField('n', 'int4')
        );
    }

    /** A session knowing pomm_test.text_entity (a text, b text, n int4). */
    private function buildTextEntitySession(): Session
    {
        $session = $this->setUpSession($this->buildSession());
        $session
            ->getConnection()
            ->executeAnonymousQuery('create type pomm_test.text_entity as (a text, b text, n int4)');
        $session
            ->getPoolerForType('converter')
            ->getConverterHolder()
            ->registerConverter('TextEntity', $this->getTextEntityConverter(), ['pomm_test.text_entity', 'text_entity']);

        return $session;
    }

    /** @return array<string, array{?string, ?string}> */
    public static function textValueProvider(): array
    {
        return [
            'plain' => ['plain', 'x'],
            'quote and space' => ['with "quote', 'x'],
            'lone quote' => ['a"b', 'x'],
            'quote at start' => ['"ab', 'x'],
            'comma' => ['with,comma', 'x'],
            'backslash' => ['back\\slash', 'x'],
            'trailing backslash' => ['end\\', 'x'],
            'parentheses' => ['(paren)', 'x'],
            'unbalanced parenthesis' => ['a)b', 'x'],
            'empty string and null' => ['', null],
            'null and empty string' => [null, ''],
            'braces' => ['{brace}', 'x'],
            'NULL as text' => ['NULL', 'x'],
            'tab, backslash and quote' => ["tab\t\\n\"", 'x'],
            'newline' => ["line\nbreak", 'x'],
            'unicode' => ['été ✓', 'x'],
        ];
    }

    /** Written as a $*::type parameter (toPgStandardFormat()), then read back from PostgreSQL (fromPg()). */
    #[DataProvider('textValueProvider')]
    public function testParameterRoundTrip(?string $a, ?string $b): void
    {
        $session = $this->buildTextEntitySession();
        $entity = $this->sendAsPostgresParameter(
            new ComplexFixture(['a' => $a, 'b' => $b, 'n' => 3]),
            'pomm_test.text_entity',
            $session
        );

        self::assertInstanceOf(ComplexFixture::class, $entity);
        self::assertSame($a, $entity['a']);
        self::assertSame($b, $entity['b']);
        self::assertSame(3, $entity['n']);
    }

    /** Written as SQL (toPg()), then read back from PostgreSQL (fromPg()). */
    #[DataProvider('textValueProvider')]
    public function testSqlRoundTrip(?string $a, ?string $b): void
    {
        $session = $this->buildTextEntitySession();
        $sql = $this->getTextEntityConverter()->toPg(
            new ComplexFixture(['a' => $a, 'b' => $b, 'n' => 3]),
            'pomm_test.text_entity',
            $session
        );
        $entity = $session->getQueryManager()->query(sprintf('select %s as v', $sql))->current()['v'];

        self::assertInstanceOf(ComplexFixture::class, $entity);
        self::assertSame($a, $entity['a']);
        self::assertSame($b, $entity['b']);
        self::assertSame(3, $entity['n']);
    }

    public function testFieldsAreWrittenInStructureOrder(): void
    {
        $session = $this->buildTextEntitySession();
        $converter = $this->getTextEntityConverter();
        $data = ['n' => 3, 'b' => null, 'a' => 'x'];

        self::assertSame('(x,,3)', $converter->toPgStandardFormat($data, 'pomm_test.text_entity', $session));
        self::assertSame(
            "row(text 'x',NULL::text,int4 '3')::pomm_test.text_entity",
            $converter->toPg($data, 'pomm_test.text_entity', $session)
        );

        $entity = $this->sendAsPostgresParameter($data, 'pomm_test.text_entity', $session);
        self::assertSame(['a' => 'x', 'b' => null, 'n' => 3], $entity->fields());
    }

    /** An entity's field outside the structure, such as a computed field, is left out; a missing one is NULL. */
    public function testEntityFieldOutsideTheStructureIsLeftOut(): void
    {
        $session = $this->buildTextEntitySession();
        $entity = new ComplexFixture(['n' => 3, 'computed' => 'left out', 'a' => 'x']);

        self::assertSame(
            "row(text 'x',NULL::text,int4 '3')::pomm_test.text_entity",
            $this->getTextEntityConverter()->toPg($entity, 'pomm_test.text_entity', $session)
        );
    }

    /** @return array<string, array{array<array-key, mixed>, string}> */
    public static function invalidArrayProvider(): array
    {
        return [
            'typo' => [['a' => 'x', 'b' => null, 'nn' => 3], "Unknown field(s) 'nn' for 'pomm_test.text_entity', whose fields are a, b, n."],
            'numeric key' => [['a' => 'x', 'b' => null, 'n' => 3, 1 => 'y'], "Unknown field(s) '1' for 'pomm_test.text_entity'"],
            'extra key' => [['a' => 'x', 'b' => null, 'n' => 3, 'extra' => 'y'], "Unknown field(s) 'extra' for 'pomm_test.text_entity'"],
            'missing field' => [['a' => 'x', 'n' => 3], "Missing field(s) 'b' for 'pomm_test.text_entity': give every field, null for a NULL one."],
            'empty' => [[], "Missing field(s) 'a', 'b', 'n' for 'pomm_test.text_entity'"],
            'int keys, not a list' => [[2 => 3, 0 => 'x', 1 => null], "Unknown field(s) '2', '0', '1' for 'pomm_test.text_entity'"],
            'short list' => [['x', 3], "2 values given for 'pomm_test.text_entity', which has 3 fields (a, b, n)."],
            'long list' => [['x', 'y', 3, 4], "4 values given for 'pomm_test.text_entity', which has 3 fields"],
        ];
    }

    /**
     * An array that does not match the structure is refused: its values would be written NULL, or in the wrong column,
     * without notice.
     *
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('invalidArrayProvider')]
    public function testArrayNotMatchingTheStructureIsRefused(array $data, string $message): void
    {
        $session = $this->buildTextEntitySession();
        $converter = $this->getTextEntityConverter();

        foreach (['toPg', 'toPgStandardFormat'] as $method) {
            try {
                $converter->$method($data, 'pomm_test.text_entity', $session);
                self::fail(sprintf('%s() accepted an array that does not match the structure.', $method));
            } catch (ConverterException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    /** A list holds the structure's fields in order. */
    public function testListIsWrittenInStructureOrder(): void
    {
        $session = $this->buildTextEntitySession();
        $converter = $this->getTextEntityConverter();
        $data = ['x', null, 3];

        self::assertSame('(x,,3)', $converter->toPgStandardFormat($data, 'pomm_test.text_entity', $session));
        self::assertSame(
            "row(text 'x',NULL::text,int4 '3')::pomm_test.text_entity",
            $converter->toPg($data, 'pomm_test.text_entity', $session)
        );

        $entity = $this->sendAsPostgresParameter($data, 'pomm_test.text_entity', $session);
        self::assertSame(['a' => 'x', 'b' => null, 'n' => 3], $entity->fields());
    }

    /**
     * In an array of entities, a PHP array is an entity's fields, not a sub-array: PgEntity is an
     * ArrayValueConverterInterface.
     */
    public function testArrayOfEntitiesGivenAsPhpArrays(): void
    {
        $session = $this->buildTextEntitySession();
        $values = [['a' => 'x', 'b' => null, 'n' => 1], ['a' => 'y', 'b' => 'z', 'n' => 2]];

        $entities = $this->sendAsPostgresParameter($values, 'pomm_test.text_entity[]', $session);

        self::assertIsArray($entities);
        self::assertCount(2, $entities);
        self::assertInstanceOf(ComplexFixture::class, $entities[0]);
        self::assertSame(['a' => 'x', 'b' => null, 'n' => 1], $entities[0]->fields());
        self::assertSame(['a' => 'y', 'b' => 'z', 'n' => 2], $entities[1]->fields());
    }

    /** In an array of entities, an entity's fields can be given as a list too. */
    public function testArrayOfEntitiesGivenAsLists(): void
    {
        $session = $this->buildTextEntitySession();

        $entities = $this->sendAsPostgresParameter([['x', null, 1], ['y', 'z', 2]], 'pomm_test.text_entity[]', $session);

        self::assertIsArray($entities);
        self::assertSame(['a' => 'x', 'b' => null, 'n' => 1], $entities[0]->fields());
        self::assertSame(['a' => 'y', 'b' => 'z', 'n' => 2], $entities[1]->fields());
    }

    /** An array of entities is refused when one of its PHP arrays does not match the structure. */
    public function testArrayOfEntitiesWithAnInvalidElementIsRefused(): void
    {
        $session = $this->buildTextEntitySession();

        $this->expectException(ConverterException::class);
        $this->expectExceptionMessage("Missing field(s) 'b' for 'pomm_test.text_entity'");
        $this->sendAsPostgresParameter([['a' => 'x', 'b' => null, 'n' => 1], ['a' => 'y', 'n' => 2]], 'pomm_test.text_entity[]', $session);
    }

    /** Another type the converter is registered for is cast to that type, quoted when it mixes upper and lower case. */
    public function testMixedCaseTypeNameIsQuoted(): void
    {
        $session = $this->buildTextEntitySession();
        $session
            ->getConnection()
            ->executeAnonymousQuery('create type pomm_test."TextEntity" as (a text, b text, n int4)');
        $converter = $this->getTextEntityConverter();

        self::assertSame('NULL::pomm_test."TextEntity"', $converter->toPg(null, 'pomm_test.TextEntity', $session));

        $sql = $converter->toPg(['a' => 'x', 'b' => null, 'n' => 3], 'pomm_test.TextEntity', $session);
        self::assertStringEndsWith('::pomm_test."TextEntity"', $sql);

        $text = $session->getQueryManager()->query(sprintf('select (%s)::text as v', $sql))->current()['v'];
        $entity = $converter->fromPg($text, 'pomm_test.TextEntity', $session);
        self::assertSame(['a' => 'x', 'b' => null, 'n' => 3], $entity->fields());
    }

    /**
     * A relation written without quotes in mixed case is folded by PostgreSQL: its reported name and the entity class
     * are cast to it. The relation as written is, as a type name, another type: mixed case, it is quoted.
     */
    public function testUnquotedMixedCaseRelation(): void
    {
        $session = $this->buildTextEntitySession();
        $session->getConnection()->executeAnonymousQuery('create type pomm_test.textentity as (a text, b text, n int4)');
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())->setRelation('pomm_test.TextEntity')->addField('a', 'text')->addField('b', 'text')->addField('n', 'int4')
        );

        self::assertSame('NULL::pomm_test.TextEntity', $converter->toPg(null, 'pomm_test.textentity', $session));
        self::assertSame('NULL::pomm_test.TextEntity', $converter->toPg(null, ComplexFixture::class, $session));
        self::assertSame('NULL::pomm_test."TextEntity"', $converter->toPg(null, 'pomm_test.TextEntity', $session));

        $sql = $converter->toPg(['a' => 'x', 'b' => null, 'n' => 3], 'pomm_test.textentity', $session);
        $text = $session->getQueryManager()->query(sprintf('select (%s)::text as v', $sql))->current()['v'];
        self::assertSame(['a' => 'x', 'b' => null, 'n' => 3], $converter->fromPg($text, 'pomm_test.textentity', $session)->fields());
    }

    /** A relation without schema: a type given with its schema is another name, kept so as not to depend on search_path. */
    public function testRelationWithoutSchemaKeepsTheQualifiedType(): void
    {
        $session = $this->buildTextEntitySession();
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())->setRelation('text_entity')->addField('a', 'text')->addField('b', 'text')->addField('n', 'int4')
        );

        self::assertSame('NULL::pomm_test.text_entity', $converter->toPg(null, 'pomm_test.text_entity', $session));
        self::assertSame('NULL::text_entity', $converter->toPg(null, 'text_entity', $session));
    }

    /** @return array<string, array{string, string}> */
    public static function quotedRelationProvider(): array
    {
        return [
            'mixed case' => ['pomm_test."TextEntity"', 'pomm_test.TextEntity'],
            'upper case keyword' => ['pomm_test."ORDER"', 'pomm_test.ORDER'],
            'dash' => ['pomm_test."text-entity"', 'pomm_test.text-entity'],
            'reserved schema' => ['"user".text_entity', 'user.text_entity'],
            'unquoted capitals' => ['Pomm_Test."TextEntity"', 'pomm_test.TextEntity'],
        ];
    }

    /**
     * A field type names a quoted relation without its quotes, as PostgreSQL reports it: a nested entity is cast to the
     * relation, which is quoted.
     */
    #[DataProvider('quotedRelationProvider')]
    public function testNestedEntityOfAQuotedRelation(string $relation, string $reportedName): void
    {
        $session = $this->setUpSession($this->buildSession());
        $connection = $session->getConnection();
        // Only the reserved schema case needs a schema outside pomm_test.
        $userSchema = str_starts_with($relation, '"user".');

        try {
            $connection->executeAnonymousQuery(sprintf(
                '%s create type %s as (a text, b text, n int4); create type pomm_test.parent as (child %2$s)',
                $userSchema ? 'drop schema if exists "user" cascade; create schema "user";' : '',
                $relation
            ));
            $child = new PgEntity(
                ComplexFixture::class,
                (new RowStructure())->setRelation($relation)->addField('a', 'text')->addField('b', 'text')->addField('n', 'int4')
            );
            $session
                ->getPoolerForType('converter')
                ->getConverterHolder()
                ->registerConverter('Child', $child, [$relation, $reportedName]);
            $parent = new PgEntity(
                ComplexFixture::class,
                (new RowStructure())->setRelation('pomm_test.parent')->addField('child', $reportedName)
            );

            self::assertSame(sprintf('NULL::%s', $relation), $child->toPg(null, $reportedName, $session));

            $sql = $parent->toPg(['child' => ['a' => 'x', 'b' => null, 'n' => 3]], 'pomm_test.parent', $session);
            $text = $session->getQueryManager()->query(sprintf('select (%s)::text as v', $sql))->current()['v'];
            $entity = $parent->fromPg($text, 'pomm_test.parent', $session);

            self::assertInstanceOf(ComplexFixture::class, $entity['child']);
            self::assertSame(['a' => 'x', 'b' => null, 'n' => 3], $entity['child']->fields());
        } finally {
            if ($userSchema) {
                $connection->executeAnonymousQuery('drop schema if exists "user" cascade');
            }
        }
    }

    public function testSingleFieldComposite(): void
    {
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())->setRelation('some_type')->addField('a_field', 'int4')
        );
        $entity = $converter->fromPg('(1)', 'some_type', $this->setUpSession($this->buildSession()));

        self::assertSame(['a_field' => 1], $entity->fields());
    }

    public function testFromPgWithJsonObject(): void
    {
        $session = $this->buildTextEntitySession();
        $text = $session
            ->getQueryManager()
            ->query("select json_build_object('a', 'x\"y', 'b', null, 'n', 3)::text as v")
            ->current()['v'];
        $entity = $this->getTextEntityConverter()->fromPg($text, 'pomm_test.text_entity', $session);

        self::assertSame(['a' => 'x"y', 'b' => null, 'n' => 3], $entity->fields());
    }

    /** Nested entities, arrays and dates are converted when a row comes as JSON, as they are from a composite literal. */
    public function testFromPgWithNestedJson(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $text = $session->getQueryManager()->query(<<<'SQL'
            select json_build_object(
                'id', 1, 'version_id', null,
                'complex_number', row(1.5, 2.5)::pomm_test.complex_number,
                'complex_numbers', array[row(3.5, 4.5)::pomm_test.complex_number, null],
                'created_at', '2014-10-24 12:44:40+00'::timestamptz,
                'updated_at', array['1982-04-21 23:12:43+00'::timestamptz]
            )::text as v
            SQL)->current()['v'];
        $entity = $this->getComplexFixtureConverter()->fromPg($text, 'complex_fixture', $session);

        self::assertInstanceOf(ComplexFixture::class, $entity);
        self::assertSame(1, $entity['id']);
        self::assertNull($entity['version_id']);
        self::assertInstanceOf(ComplexNumber::class, $entity['complex_number']);
        self::assertSame(2.5, $entity['complex_number']['imaginary']);
        self::assertCount(2, $entity['complex_numbers']);
        self::assertInstanceOf(ComplexNumber::class, $entity['complex_numbers'][0]);
        self::assertSame(3.5, $entity['complex_numbers'][0]['real']);
        self::assertNull($entity['complex_numbers'][1]);
        self::assertEquals(new \DateTimeImmutable('2014-10-24 12:44:40+00'), $entity['created_at']);
        self::assertEquals([new \DateTimeImmutable('1982-04-21 23:12:43+00')], $entity['updated_at']);
    }

    /** JSON booleans and json values are kept, numbers keep every digit. */
    public function testFromPgWithJsonScalars(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())
                ->setRelation('some_type')
                ->addField('a_bool', 'bool')
                ->addField('a_json', 'jsonb')
                ->addField('ints', 'int4[]')
                ->addField('a_float', 'float8')
        );
        $text = $session->getQueryManager()->query(<<<'SQL'
            select json_build_object(
                'a_bool', false, 'a_json', '{"x": [1, 2]}'::jsonb, 'ints', array[1, 2], 'a_float', 0.1::float8 + 0.2::float8
            )::text as v
            SQL)->current()['v'];
        $entity = $converter->fromPg($text, 'some_type', $session);

        self::assertSame(
            ['a_bool' => false, 'a_json' => ['x' => [1, 2]], 'ints' => [1, 2], 'a_float' => 0.1 + 0.2],
            $entity->fields()
        );
    }

    /** Values JSON cannot convert by their type are kept as JSON gives them, as before. */
    public function testFromPgWithJsonKeptValues(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())
                ->setRelation('some_type')
                ->addField('statuses', 'pomm_test.unknown_status[]')
                ->addField('tags', 'text[]')
        );
        $entity = $converter->fromPg('{"statuses": ["new", "paid"], "tags": "{a,b}"}', 'some_type', $session);

        self::assertSame(['statuses' => ['new', 'paid'], 'tags' => '{a,b}'], $entity->fields());
    }

    /** PostgreSQL does not record dimensions in the type: a sub-array keeps the array type. */
    public function testFromPgWithJsonMultidimensionalArray(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())->setRelation('some_type')->addField('cn', 'pomm_test.complex_number[]')
        );
        $text = $session->getQueryManager()->query(
            "select json_build_object('cn', array[[row(1, 2)::pomm_test.complex_number], [row(3, 4)::pomm_test.complex_number]])::text as v"
        )->current()['v'];
        $cn = $converter->fromPg($text, 'some_type', $session)['cn'];

        self::assertCount(2, $cn);
        self::assertInstanceOf(ComplexNumber::class, $cn[1][0]);
        self::assertSame(3.0, $cn[1][0]['real']);
    }

    /** An empty JSON object in an array of entities is an empty entity, as it is for a single one, not an empty array. */
    public function testFromPgWithJsonEmptyObjectInArray(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())
                ->setRelation('some_type')
                ->addField('cn', 'pomm_test.complex_number')
                ->addField('cns', 'pomm_test.complex_number[]')
        );
        $entity = $converter->fromPg('{"cn": {}, "cns": [{}, {"real": 1}, null]}', 'some_type', $session);

        self::assertInstanceOf(ComplexNumber::class, $entity['cn']);
        self::assertCount(3, $entity['cns']);
        self::assertInstanceOf(ComplexNumber::class, $entity['cns'][0]);
        self::assertSame([], $entity['cns'][0]->fields());
        self::assertInstanceOf(ComplexNumber::class, $entity['cns'][1]);
        self::assertNull($entity['cns'][2]);
    }

    /**
     * A JSON object without the whole primary key is not identified: an empty or partial one is an entity of its own,
     * a complete one goes through the identity mapper.
     */
    public function testFromPgWithJsonPartialObjectOfAKeyedStructure(): void
    {
        $session = $this->setUpSession($this->buildSession());
        $session
            ->getPoolerForType('converter')
            ->getConverterHolder()
            ->registerConverter(
                'Keyed',
                new PgEntity(
                    ComplexNumber::class,
                    (new RowStructure())->setRelation('pomm_test.keyed')->setPrimaryKey(['id'])->addField('id', 'int4')->addField('n', 'int4')
                ),
                ['pomm_test.keyed']
            );
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())->setRelation('some_type')->addField('k', 'pomm_test.keyed')->addField('ks', 'pomm_test.keyed[]')
        );
        $entity = $converter->fromPg(
            '{"k": {}, "ks": [{}, {"n": 1}, {"id": 1, "n": 2}, {"id": 1, "n": 3}]}',
            'some_type',
            $session
        );

        self::assertInstanceOf(ComplexNumber::class, $entity['k']);
        self::assertSame([], $entity['k']->fields());
        self::assertSame([], $entity['ks'][0]->fields());
        self::assertSame(['n' => 1], $entity['ks'][1]->fields());
        self::assertSame($entity['ks'][2], $entity['ks'][3]);
        self::assertSame(['id' => 1, 'n' => 3], $entity['ks'][3]->fields());
    }

    public function testFromPgWithJsonNumberOutOfRange(): void
    {
        $converter = new PgEntity(
            ComplexFixture::class,
            (new RowStructure())->setRelation('some_type')->addField('amount', 'float8')
        );

        $this->expectException(ConverterException::class);
        $this->expectExceptionMessage('out of range');
        $converter->fromPg('{"amount": 1e400}', 'some_type', $this->setUpSession($this->buildSession()));
    }

    /** @return array<string, array{string}> */
    public static function invalidDataProvider(): array
    {
        return [
            'too few fields' => ['(x,3)'],
            'too many fields' => ['(x,y,3,4)'],
            'unterminated quote' => ['("x,y,3)'],
            'not a composite nor JSON' => ['nope'],
            'JSON list' => ['[1,2,3]'],
            'JSON scalar' => ['3'],
            'JSON numeric key' => ['{"1": "x"}'],
        ];
    }

    #[DataProvider('invalidDataProvider')]
    public function testFromPgInvalidData(string $text): void
    {
        $this->expectException(ConverterException::class);
        $this->getTextEntityConverter()->fromPg($text, 'pomm_test.text_entity', $this->buildTextEntitySession());
    }
}
