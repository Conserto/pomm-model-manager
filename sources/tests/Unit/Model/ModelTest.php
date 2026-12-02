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
use PommProject\ModelManager\Tests\Fixture\QuotedRelationModel;
use PommProject\ModelManager\Tests\Fixture\QuotedRelation;
use PHPUnit\Framework\Attributes\DataProvider;
use PommProject\Foundation\Exception\FoundationException;
use PommProject\Foundation\Pager;
use PommProject\Foundation\Session\Session;
use PommProject\Foundation\Where;
use PommProject\ModelManager\Converter\PgEntity;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\CollectionIterator;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleEntityInterface;
use PommProject\ModelManager\Model\Model as PommModel;
use PommProject\ModelManager\Model\Projection;
use PommProject\ModelManager\Model\RowStructure;
use PommProject\ModelManager\Session as ModelManagerSession;
use PommProject\ModelManager\Tests\Fixture\ComplexFixture;
use PommProject\ModelManager\Tests\Fixture\ComplexFixtureModel;
use PommProject\ModelManager\Tests\Fixture\ComplexNumber;
use PommProject\ModelManager\Tests\Fixture\ComplexNumberStructure;
use PommProject\ModelManager\Tests\Fixture\ReadFixtureModel;
use PommProject\ModelManager\Tests\Fixture\SimpleFixture;
use PommProject\ModelManager\Tests\Fixture\SimpleFixtureModel;
use PommProject\ModelManager\Tests\Fixture\WeirdFixture;
use PommProject\ModelManager\Tests\Fixture\WeirdFixtureModel;
use PommProject\ModelManager\Tests\Fixture\WithoutPKFixtureModel;
use PommProject\ModelManager\Tests\Fixture\WriteFixtureModel;
use PommProject\ModelManager\Tests\Unit\BaseTestCase;

#[CoversClass(PommModel::class)]
final class ModelTest extends BaseTestCase
{
    /**
     * @throws FoundationException
     */
    protected function initializeSession(Session $session): void
    {
        $session
            ->getPoolerForType('converter')
            ->getConverterHolder()
            ->registerConverter(
                'ComplexNumber',
                new PgEntity(ComplexNumber::class, new ComplexNumberStructure()),
                ['pomm_test.complex_number']
            )
            ;
    }

    private static function assertModelException(callable $callable, ?string $message = null): void
    {
        try {
            $callable();
            self::fail('Expected ModelException was not thrown.');
        } catch (ModelException $e) {
            self::assertStringContainsString($message ?? '', $e->getMessage());
        }
    }

    private function getSimpleFixtureModel(ModelManagerSession $session): SimpleFixtureModel
    {
        return $session->getModel(SimpleFixtureModel::class);
    }

    private function getReadFixtureModel(ModelManagerSession $session): ReadFixtureModel
    {
        return $session->getModel(ReadFixtureModel::class);
    }

    private function getWriteFixtureModel(ModelManagerSession $session): WriteFixtureModel
    {
        return $session->getModel(WriteFixtureModel::class);
    }

    private function getWithoutPKFixtureModel(ModelManagerSession $session): WithoutPKFixtureModel
    {
        return $session->getModel(WithoutPKFixtureModel::class);
    }

    private function getComplexFixtureModel(ModelManagerSession $session): ComplexFixtureModel
    {
        return $session->getModel(ComplexFixtureModel::class);
    }

    private function getWeirdFixtureModel(ModelManagerSession $session): WeirdFixtureModel
    {
        return $session->getModel(WeirdFixtureModel::class);
    }

    public function testGetClientType(): void
    {
        self::assertSame('model', $this->getSimpleFixtureModel($this->buildSession())->getClientType());
    }

    public function testGetClientIdentifier(): void
    {
        self::assertSame(
            SimpleFixtureModel::class,
            $this->getSimpleFixtureModel($this->buildSession())->getClientIdentifier()
        );
    }

    /**
     * @throws FoundationException
     */
    public function testCreateProjection(): void
    {
        $model = $this->getSimpleFixtureModel($this->buildSession());

        self::assertInstanceOf(Projection::class, $model->createProjection());
        self::assertSame(
            ['id' => 'int4', 'a_varchar' => 'varchar', 'a_boolean' => 'bool'],
            $model->createProjection()->getFieldTypes()
        );
    }

    /**
     * @throws FoundationException
     */
    public function testGetStructure(): void
    {
        $model = $this->getSimpleFixtureModel($this->buildSession());

        self::assertInstanceOf(RowStructure::class, $model->getStructure());
        self::assertSame(
            ['id' => 'int4', 'a_varchar' => 'varchar', 'a_boolean' => 'bool'],
            $model->getStructure()->getDefinition()
        );
    }

    /**
     * @throws FoundationException
     */
    public function testInitialize(): void
    {
        $session = $this->buildSession();

        self::assertModelException(fn() => new NoStructureNoFlexibleEntityModel()->initialize($session));
        self::assertModelException(fn() => new NoFlexibleEntityModel()->initialize($session));
        self::assertModelException(fn() => new NoStructureModel()->initialize($session));
    }

    public function testQuery(): void
    {
        $model = $this->getSimpleFixtureModel($this->buildSession());
        $where = new Where('id % $* = 0', [2]);

        self::assertInstanceOf(CollectionIterator::class, $model->doSimpleQuery());
        self::assertSame(4, $model->doSimpleQuery()->count());
        self::assertSame(4, $model->doSimpleQuery()->count());
        self::assertSame(2, $model->doSimpleQuery($where)->count());
    }

    /** A projection field whose name holds a double quote is written, read back, converted and sliced. */
    public function testQueryWithAFieldNameHoldingADoubleQuote(): void
    {
        $model = $this->getSimpleFixtureModel($this->buildSession());
        $projection = $model->createProjection()->setField('a"b', '%:id:% * 10', 'int4');

        $collection = $model->doSimpleQuery(new Where('id < $*', [3]), $projection);

        self::assertSame(10, $collection->current()['a"b']);
        self::assertSame([10, 20], $collection->slice('a"b'));
    }

    public function testFindAll(): void
    {
        $session = $this->buildSession();
        $model = $this->getReadFixtureModel($session);

        self::assertInstanceOf(CollectionIterator::class, $model->findAll());
        self::assertSame([1, 2, 3, 4], $model->findAll()->slice('id'));
        self::assertSame([4, 3, 2, 1], $model->findAll('order by id desc')->slice('id'));
        self::assertSame([1, 2, 3], $model->findAll('limit 3')->slice('id'));

        $entity = $this->getComplexFixtureModel($session)->findAll('order by id asc limit 1')->current();
        self::assertInstanceOf(ComplexFixture::class, $entity);
    }

    public function testFindWhere(): void
    {
        $model = $this->getReadFixtureModel($this->buildSession());
        $condition = 'id % $* = 0';
        $where = new Where($condition, [2]);

        self::assertInstanceOf(CollectionIterator::class, $model->findWhere('true'));
        self::assertSame($model->findWhere($where)->slice('id'), $model->findWhere($condition, [2])->slice('id'));
        self::assertSame(2, $model->findWhere($where)->count());
        self::assertSame([4, 3, 2], $model->findWhere($condition, [1], 'order by id desc limit 3')->slice('id'));
    }

    public function testFindByPK(): void
    {
        $model = $this->getReadFixtureModel($this->buildSession());
        $modelWithoutPk = $this->getWithoutPKFixtureModel($this->buildSession());
        $modelWeird = $this->getWeirdFixtureModel($this->buildSession());

        self::assertInstanceOf(SimpleFixture::class, $model->findByPK(['id' => 1]));
        self::assertSame(2, $model->findByPK(['id' => 2])['id']);
        self::assertNull($model->findByPK(['id' => 5]));
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $model->findByPK(['id' => 3])->status());
        self::assertModelException(fn(): ?FlexibleEntityInterface => $modelWithoutPk->findByPK(['id' => 1]), "has no primary key.");
        self::assertModelException(
            fn(): ?FlexibleEntityInterface => $model->findByPK(['a_varchar' => 'one']),
            "Key 'id' is missing to fully describes the primary key"
        );
        self::assertInstanceOf(WeirdFixture::class, $modelWeird->findByPK(['field_a' => 2, 'field_b' => false]));
    }

    public function testUseIdentityMapper(): void
    {
        $model = $this->getReadFixtureModel($this->buildSession());

        self::assertSame($model->findByPK(['id' => 1]), $model->findByPK(['id' => 1]));
    }

    public function testCountWhere(): void
    {
        $model = $this->getReadFixtureModel($this->buildSession());
        $condition = 'id % $* = 0';
        $where = new Where($condition, [2]);

        self::assertSame(4, $model->countWhere('true'));
        self::assertSame(2, $model->countWhere($condition, [2]));
        self::assertSame(2, $model->countWhere($where));
    }

    public function testExistWhere(): void
    {
        $model = $this->getReadFixtureModel($this->buildSession());
        $condition = 'a_varchar = $*';

        self::assertTrue($model->existWhere('true'));
        self::assertTrue($model->existWhere($condition, ['one']));
        self::assertFalse($model->existWhere($condition, ['aqwzxedc']));
        self::assertTrue($model->existWhere(new Where($condition, ['two'])));
    }

    public function testPaginateFindWhere(): void
    {
        $model = $this->getReadFixtureModel($this->buildSession());
        $pager = $model->paginateFindWhere(new Where, 2);

        self::assertInstanceOf(Pager::class, $pager);
        self::assertSame([1, 2], $pager->getIterator()->slice('id'));
        self::assertSame(
            [2, 1],
            $model->paginateFindWhere(new Where, 2, 2, 'order by id desc')->getIterator()->slice('id')
        );
    }

    public function testInsertOne(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $entity = new SimpleFixture(['a_varchar' => 'e', 'undefined_field' => null]);

        self::assertSame($model, $model->insertOne($entity));
        self::assertTrue($entity->hasId());
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $entity->status());
    }

    public function testUpdateOne(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $modelWithoutPk = $this->getWithoutPKFixtureModel($this->buildSession());
        $entity = $model->createAndSave(['a_varchar' => 'qwerty', 'a_boolean' => false]);
        $entityWithoutPk = $modelWithoutPk->createAndSave(['id' => 1, 'a_varchar' => 'qwerty', 'a_boolean' => false]);
        $entity->set('a_varchar', 'azerty')->set('a_boolean', true);
        $entityWithoutPk->set('a_varchar', 'azerty')->set('a_boolean', true);

        // Simple update
        self::assertSame($model, $model->updateOne($entity, ['a_varchar']));
        self::assertSame('azerty', $entity->get('a_varchar'));
        self::assertFalse($entity->get('a_boolean'));
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $entity->status());
        self::assertModelException(
            fn(): WithoutPKFixtureModel => $modelWithoutPk->updateOne($entityWithoutPk, ['a_varchar']),
            "has no primary key."
        );

        $entity->set('a_boolean', ! $entity->get('a_boolean'));
        $model->updateOne($entity, ['a_boolean']);
        self::assertTrue($entity->get('a_boolean'));

        $entity->set('a_boolean', false);
        $model->updateOne($entity);
        self::assertFalse($entity->get('a_boolean'));
    }

    /** An entity without change is fetched again: there is no column to set, and PostgreSQL refuses an empty SET. */
    public function testUpdateOneWithoutChange(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $entity = $model->createAndSave(['a_varchar' => 'qwerty', 'a_boolean' => false]);

        self::assertSame([], $entity->getModifiedColumns());
        self::assertSame($model, $model->updateOne($entity));
        self::assertInstanceOf(SimpleFixture::class, $entity);
        self::assertSame('qwerty', $entity->get('a_varchar'));
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $entity->status());

        // The record is gone: the entity becomes null, as with an update.
        $model->deleteOne($entity);
        self::assertInstanceOf(SimpleFixture::class, $entity);
        self::assertSame([], $entity->getModifiedColumns());
        $model->updateOne($entity);
        self::assertNull($entity);
    }

    public function testUpdateByPK(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $modelWithoutPk = $this->getWithoutPKFixtureModel($this->buildSession());
        $entity = $model->createAndSave(['a_varchar' => 'qwerty', 'a_boolean' => false]);
        $updatedEntity = $model->updateByPk(['id' => $entity['id']], ['a_boolean' => true]);

        self::assertInstanceOf(SimpleFixture::class, $updatedEntity);
        self::assertTrue($updatedEntity['a_boolean']);
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $updatedEntity->status());
        self::assertNull($model->updateByPk(['id' => 999999], ['a_varchar' => 'whatever']));
        self::assertSame($updatedEntity, $entity);
        self::assertModelException(
            fn(): ?FlexibleEntityInterface => $modelWithoutPk->updateByPk(['id' => 1], ['a_varchar' => 'whatever']),
            "has no primary key."
        );
    }

    /**
     * @throws FoundationException
     */
    public function testUpdateWhere(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        foreach (['one', 'two', 'three'] as $aValue) {
            $model->createAndSave(['a_varchar' => $aValue, 'a_boolean' => false])
                ->status(FlexibleEntityInterface::STATUS_NONE);
        }

        $updateEntities = $model->updateWhere(
            Where::createWhereIn('a_varchar', ['two', 'three']),
            ['a_boolean' => true]
        );

        self::assertInstanceOf(CollectionIterator::class, $updateEntities);
        self::assertSame(2, $updateEntities->count());

        foreach ($updateEntities as $updatedEntity) {
            self::assertInstanceOf(SimpleFixture::class, $updatedEntity);
            self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $updatedEntity->status());
            self::assertTrue($updatedEntity->get('a_boolean'));
        }
    }

    /**
     * Without change, the record is locked as an update locks it: the row's xmax holds the locking transaction. The
     * fixture table is temporary, so another session cannot try to lock it.
     */
    public function testUpdateOneWithoutChangeLocksTheRecord(): void
    {
        $session = $this->buildSession();
        $model = $this->getWriteFixtureModel($session);
        $entity = $model->createAndSave(['a_varchar' => 'qwerty', 'a_boolean' => false]);
        $sql = sprintf(
            'select xmax = (txid_current() %% 4294967296)::text::xid as locked from %s where id = $*',
            $model->getStructure()->getRelation()
        );

        $session->getConnection()->executeAnonymousQuery('begin');
        try {
            $model->updateOne($entity);
            $row = $session->getQueryManager()->query($sql, [$entity['id']])->current();
        } finally {
            $session->getConnection()->executeAnonymousQuery('rollback');
        }

        self::assertSame(['locked' => true], $row);
    }

    public function testUpdateWhereWithoutUpdate(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        foreach (['one', 'two', 'three'] as $aValue) {
            $model->createAndSave(['a_varchar' => $aValue, 'a_boolean' => false]);
        }

        $entities = $model->updateWhere(Where::createWhereIn('a_varchar', ['two', 'three']), [], 'wf');

        $values = $entities->slice('a_varchar');
        sort($values);
        self::assertSame(['three', 'two'], $values);
        foreach ($entities as $entity) {
            self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $entity->status());
            self::assertFalse($entity->get('a_boolean'));
        }
    }

    /**
     * @throws FoundationException
     */
    public function testUpdateWhereWithSubSelect(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        foreach (['one', 'two', 'three'] as $aValue) {
            $model->createAndSave(['a_varchar' => $aValue, 'a_boolean' => false])
                ->status(FlexibleEntityInterface::STATUS_NONE);
        }

        $updateEntities = $model->updateWhere(
            Where::create("
                wf.a_varchar =
                (SELECT sub.a_varchar FROM {$model->getStructure()->getRelation()} AS sub WHERE sub.a_varchar = 'one')
            "),
            ['a_boolean' => true],
            'wf'
        );

        self::assertInstanceOf(CollectionIterator::class, $updateEntities);
        self::assertSame(1, $updateEntities->count());

        $updatedEntity = $updateEntities->current();
        self::assertInstanceOf(SimpleFixture::class, $updatedEntity);
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $updatedEntity->status());
        self::assertTrue($updatedEntity->get('a_boolean'));
    }

    /**
     * A relation quoted in SQL is also registered under the name PostgreSQL reports, which other structures use as a
     * field type: nested rows of it are converted.
     */
    public function testConverterIsRegisteredUnderTheReportedTypeName(): void
    {
        $session = $this->buildSession();
        $session->getModel(QuotedRelationModel::class);
        $holder = $session->getPoolerForType('converter')->getConverterHolder();

        self::assertTrue($holder->hasType('pomm_test."Order"'));
        self::assertTrue($holder->hasType('pomm_test.Order'));

        $converter = new PgEntity(
            SimpleFixture::class,
            new RowStructure()->setRelation('some_type')->addField('order', 'pomm_test.Order')
        );
        $entity = $converter->fromPg('("(7)")', 'some_type', $session);

        self::assertInstanceOf(QuotedRelation::class, $entity['order']);
        self::assertSame(7, $entity['order']['id']);
    }

    /** A converter the user registered under that name is kept. */
    public function testReportedTypeNameDoesNotReplaceARegisteredConverter(): void
    {
        $session = $this->buildSession();
        $holder = $session->getPoolerForType('converter')->getConverterHolder();
        $holder->registerConverter('UserOrder', new PgEntity(SimpleFixture::class, new RowStructure()), ['pomm_test.Order']);
        $session->getModel(QuotedRelationModel::class);

        self::assertSame($holder->getConverter('UserOrder'), $holder->getConverterForType('pomm_test.Order'));
        self::assertTrue($holder->hasType('pomm_test."Order"'));
    }

    /** @return array<string, array{string}> */
    public static function invalidAliasProvider(): array
    {
        return [
            'SQL' => ['wf set a_boolean = true; --'],
            'quoted' => ['"wf"'],
            'empty' => [''],
            'starting with a digit' => ['1wf'],
        ];
    }

    #[DataProvider('invalidAliasProvider')]
    public function testUpdateWhereRefusesAnInvalidAlias(string $alias): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $model->createAndSave(['a_varchar' => 'one', 'a_boolean' => false]);

        try {
            $model->updateWhere(Where::create('true'), ['a_boolean' => true], $alias);
            self::fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('is not a plain SQL identifier', $e->getMessage());
        }

        self::assertSame(0, $model->countWhere('a_boolean'));
    }

    public function testDeleteOne(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $modelWithoutPk = $this->getWithoutPKFixtureModel($this->buildSession());
        $entityWithoutPk = $modelWithoutPk->createAndSave(['id' => 1, 'a_varchar' => 'qwerty', 'a_boolean' => false]);
        $entity = $model->createAndSave(['a_varchar' => 'mlkjhgf']);

        self::assertSame($model, $model->deleteOne($entity));
        self::assertNull($model->findByPK(['id' => $entity['id']]));
        self::assertSame(FlexibleEntityInterface::STATUS_NONE, $entity->status());
        self::assertModelException(fn(): WithoutPKFixtureModel => $modelWithoutPk->deleteOne($entityWithoutPk), "has no primary key.");
    }

    public function testDeleteByPK(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $modelWithoutPk = $this->getWithoutPKFixtureModel($this->buildSession());
        $entityWithoutPk = $modelWithoutPk->createAndSave(['id' => 1, 'a_varchar' => 'qwerty', 'a_boolean' => false]);
        $entity = $model->createAndSave(['a_varchar' => 'qwerty', 'a_boolean' => false]);
        $deletedEntity = $model->deleteByPK(['id' => $entity['id']]);

        self::assertInstanceOf(SimpleFixture::class, $deletedEntity);
        self::assertSame(FlexibleEntityInterface::STATUS_NONE, $deletedEntity->status());
        self::assertNull($model->deleteByPK(['id' => $entity['id']]));
        self::assertSame($deletedEntity, $entity);
        self::assertSame(FlexibleEntityInterface::STATUS_NONE, $entity->status());
        self::assertModelException(fn(): ?FlexibleEntityInterface => $modelWithoutPk->deleteByPK(['id' => 1]), "has no primary key.");
    }

    public function testDeleteWhere(): void
    {
        $model = $this->getWriteFixtureModel($this->buildSession());
        $entity1 = $model->createAndSave(['a_varchar' => 'qwerty', 'a_boolean' => false]);
        $entity2 = $model->createAndSave(['a_varchar' => 'qwertz', 'a_boolean' => true]);

        $deletedEntities = $model->deleteWhere('a_varchar = $*::varchar', ['qwertz']);
        self::assertInstanceOf(CollectionIterator::class, $deletedEntities);
        self::assertSame(1, $deletedEntities->count());
        self::assertInstanceOf(SimpleFixture::class, $deletedEntities->get(0));
        self::assertEquals($entity2, $deletedEntities->get(0));
        self::assertSame(FlexibleEntityInterface::STATUS_NONE, $deletedEntities->get(0)->status());

        $deletedEntities2 = $model->deleteWhere('a_varchar = $*::varchar', ['qwertz']);
        self::assertInstanceOf(CollectionIterator::class, $deletedEntities2);
        self::assertSame(0, $deletedEntities2->count());

        $deletedEntities3 = $model->deleteWhere(Where::create('a_boolean = $*::boolean', [false]));
        self::assertInstanceOf(CollectionIterator::class, $deletedEntities3);
        self::assertSame(1, $deletedEntities3->count());
        self::assertInstanceOf(SimpleFixture::class, $deletedEntities3->get(0));
        self::assertEquals($entity1, $deletedEntities3->get(0));
    }

    /**
     * @throws FoundationException
     */
    public function testCreateAndSave(): void
    {
        $model  = $this->getWriteFixtureModel($this->buildSession());
        $entity = $model->createAndSave(['a_varchar' => 'abcdef', 'a_boolean' => true]);

        self::assertTrue($entity->has('id'));
        self::assertSame('abcdef', $entity->get('a_varchar'));
        self::assertSame(FlexibleEntityInterface::STATUS_EXIST, $entity->status());
        self::assertSame($entity, $model->findWhere('id = $*', [$entity['id']])->current());
    }

    /**
     * @throws FoundationException
     */
    public function testCreateEntity(): void
    {
        self::assertInstanceOf(SimpleFixture::class, $this->getSimpleFixtureModel($this->buildSession())->createEntity());
    }

    /**
     * @throws FoundationException
     */
    public function testGetModel(): void
    {
        self::assertTrue($this->getSimpleFixtureModel($this->buildSession())->testGetModel());
    }
}

class NoStructureNoFlexibleEntityModel extends PommModel
{
}

class NoStructureModel extends PommModel
{
    public function __construct()
    {
        $this->flexibleEntityClass = 'something';
    }
}

class NoFlexibleEntityModel extends PommModel
{
    public function __construct()
    {
        $this->structure = new RowStructure();
    }
}
