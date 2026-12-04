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
use PHPUnit\Framework\TestCase;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\FlexibleEntity as PommFlexibleEntity;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleEntityInterface;

#[CoversClass(PommFlexibleEntity::class)]
final class FlexibleEntityTest extends TestCase
{
    private static function assertModelException(callable $callable, string $message): void
    {
        try {
            $callable();
            self::fail('Expected ModelException was not thrown.');
        } catch (ModelException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testConstructorEmpty(): void
    {
        $entity = new PikaEntity();
        self::assertInstanceOf(PommFlexibleEntity::class, $entity);
        self::assertSame([], $entity->fields());
    }

    public function testConstructorWithParameters(): void
    {
        self::assertSame(['chu' => true, 'pika' => 'whatever'], new ChuEntity(['pika' => 'whatever'])->fields());
        self::assertSame(
            ['chu' => false, 'pika' => 'whatever'],
            new ChuEntity(['pika' => 'whatever', 'chu' => false])->fields()
        );
    }

    public function testGet(): void
    {
        $entity = new PikaEntity(['pika' => 'whatever', 'an_array' => [1, 2]]);
        self::assertSame('whatever', $entity->get('pika'));
        self::assertSame([1, 2], $entity->get('an_array'));
        self::assertModelException(fn(): mixed => $entity->get('no_such_key'), 'No such key');

        PommFlexibleEntity::$strict = false;
        try {
            self::assertNull($entity->get('no_such_key'));
        } finally {
            PommFlexibleEntity::$strict = true;
        }
    }

    public function testHas(): void
    {
        $entity = new ChuEntity(['pika' => 'whatever']);
        self::assertTrue($entity->has('pika'));
        self::assertTrue($entity->has('chu'));
        self::assertFalse($entity->has('no_such_key'));
    }

    public function testSet(): void
    {
        $entity = new PikaEntity([]);
        self::assertSame('whatever', $entity->set('chu', 'whatever')->get('chu'));
        self::assertSame(FlexibleEntityInterface::STATUS_MODIFIED, $entity->status());
        self::assertSame('pika', $entity->set('chu', 'pika')->get('chu'));
        self::assertSame([1, 2], $entity->set('an_array', [1, 2])->get('an_array'));
    }

    public function testAdd(): void
    {
        $entity = new PikaEntity(['pika' => 'whatever', 'an_array' => []]);
        self::assertSame([1], $entity->add('an_array', 1)->get('an_array'));
        self::assertSame(FlexibleEntityInterface::STATUS_MODIFIED, $entity->status());
        self::assertSame([1, 2], $entity->add('an_array', 2)->get('an_array'));
        self::assertModelException(fn(): PikaEntity => $entity->add('pika', 3), 'is not an array');
        self::assertSame([1], $entity->add('whatever', 1)->get('whatever'));
    }

    public function testClear(): void
    {
        $entity = new ChuEntity(['pika' => 'whatever']);
        self::assertFalse($entity->clear('pika')->has('pika'));
        self::assertTrue($entity->has('chu'));
        self::assertFalse($entity->clear('chu')->has('chu'));
    }

    public function testUnderscoreCall(): void
    {
        $entity = new PikaEntity();
        self::assertModelException(fn() => $entity->eDqSdgeDsTfd(), 'No such method');
        self::assertModelException(fn() => $entity->sefPika(), 'No such method');
    }

    public function testUnderscoreCallGet(): void
    {
        $entity = new PikaEntity(['pika' => 'whatever', 'chu' => [1, 2]]);
        self::assertSame('WHATEVER', $entity->getPika());
        self::assertSame([1, 2], $entity->getChu());
        self::assertModelException(fn() => $entity->getNoSuchKey(), 'No such key');
    }

    public function testUnderscoreCallSet(): void
    {
        self::assertSame('a value', new PikaEntity()->setChu('a value')->get('chu'));
    }

    public function testUnderscoreCallAdd(): void
    {
        $entity = new PikaEntity(['pika' => 'whatever', 'chu' => [1, 2]]);
        self::assertSame([1, 2, 3], $entity->addChu(3)->get('chu'));
    }

    /** setX() and addX() without a value raise an exception instead of storing null with a warning. */
    public function testUnderscoreCallSetAndAddNeedAValue(): void
    {
        foreach (['setPika', 'addPika'] as $method) {
            $entity = new PikaEntity();

            try {
                $entity->$method();
                self::fail(sprintf('%s() without a value did not raise an exception.', $method));
            } catch (ModelException $e) {
                self::assertStringContainsString(sprintf('Missing value for method "%s:%s()"', PikaEntity::class, $method), $e->getMessage());
            }

            self::assertFalse($entity->has('pika'));
            self::assertSame([], $entity->getModifiedColumns());
        }
    }

    public function testUnderscoreCallHas(): void
    {
        $entity = new PikaEntity(['chu' => [1, 2]]);
        self::assertFalse($entity->hasPika());
        self::assertTrue($entity->hasChu());
    }

    public function testUnderscoreCallClear(): void
    {
        $entity = new PikaEntity(['pika' => 'whatever']);
        self::assertFalse($entity->clearPika()->hasPika());
    }

    public function testHydrate(): void
    {
        $entity = new ChuEntity(['pika' => 'whatever']);
        self::assertSame(
            ['chu' => null, 'pika' => 'whatever', 'an_array' => [1, 2]],
            $entity->hydrate(['chu' => null, 'an_array' => [1, 2]])->fields()
        );
        self::assertSame(['chu' => null, 'pika' => 'whatever', 'an_array' => [1, 2]], $entity->hydrate([])->fields());
    }

    public function testConvert(): void
    {
        $entity = new PikaEntity();
        self::assertSame(['whatever' => 'WoW', 'pika' => ''], $entity->convert(['WhAtEveR' => 'WoW', 'PikA' => ''])->fields());
    }

    public function testExtract(): void
    {
        $entity = new PikaEntity();
        self::assertSame([], $entity->extract());
        self::assertSame(
            ['pika' => 2, 'pika_hash' => 'c81e728d9d4c2f636f067f89cc14862c'],
            $entity->set('pika', 2)->extract()
        );
        self::assertSame(
            ['pika' => 2, 'an_entity' => ['chu' => true], 'pika_hash' => 'c81e728d9d4c2f636f067f89cc14862c'],
            $entity->set('an_entity', new ChuEntity())->extract()
        );
        self::assertSame(
            [
                'pika' => 2,
                'an_entity' => ['chu' => true],
                'an_array' => [1, 'whatever'],
                'pika_hash' => 'c81e728d9d4c2f636f067f89cc14862c',
            ],
            $entity->set('an_array', [1, 'whatever'])->extract()
        );
        self::assertSame(
            [
                'pika' => 2,
                'an_entity' => ['chu' => true],
                'an_array' => [1, 'whatever'],
                'entity_array' => [['chu' => true], ['chu' => true, 'pika' => 1]],
                'pika_hash' => 'c81e728d9d4c2f636f067f89cc14862c',
            ],
            $entity->set('entity_array', [new ChuEntity(), new ChuEntity(['pika' => 1])])->extract()
        );
    }

    public function testUnderscoreSet(): void
    {
        $entity = new PikaEntity();
        $entity->chu = 'WoW';
        $entity->pika = 'WoW';
        self::assertSame(['chu' => 'wow', 'pika' => 'WoW'], $entity->get(['pika', 'chu']));
    }

    public function testUnderscoreGet(): void
    {
        $entity = new PikaEntity(['pika' => 'WoW', 'chu' => 'WoW']);
        self::assertSame('WOW', $entity->pika);
        self::assertSame('WoW', $entity->chu);
        self::assertModelException(fn() => $entity->whatever, 'No such key');
    }

    public function testStatus(): void
    {
        $entity = new PikaEntity();
        self::assertSame(FlexibleEntityInterface::STATUS_NONE, $entity->status());
        self::assertSame(
            FlexibleEntityInterface::STATUS_MODIFIED,
            $entity->status(FlexibleEntityInterface::STATUS_MODIFIED)->status()
        );
    }

    public function testArrayAccess(): void
    {
        $entity = new PikaEntity();
        $entity['pika'] = 'wow';
        $entity['chu'] = 'WOW';
        self::assertSame(['pika' => 'wow', 'chu' => 'wow'], $entity->fields());
        self::assertSame('WOW', $entity['pika']);
        self::assertSame('wow', $entity['chu']);
        self::assertModelException(fn(): mixed => $entity['no_such_key'], 'No such key');
        self::assertTrue(isset($entity['chu']));
        self::assertFalse(isset($entity['no_such_key']));

        unset($entity['pika']);
        self::assertFalse($entity->has('pika'));
        self::assertFalse($entity->has('pika_hash'));
    }

    public function testGetIterator(): void
    {
        $entity = new PikaEntity();
        self::assertInstanceOf(\ArrayIterator::class, $entity->getIterator());
        self::assertSame([], $entity->getIterator()->getArrayCopy());
        self::assertSame(
            ['pika' => 'chu', 'pika_hash' => 'cbcefaf71b4677cb8bcc006e0aeaa34a'],
            $entity->setPika('chu')->getIterator()->getArrayCopy()
        );
        self::assertInstanceOf(
            PommFlexibleEntity::class,
            $entity->set('an_entity', new ChuEntity())->getIterator()->getArrayCopy()['an_entity']
        );
        self::assertSame([1, 2], $entity->set('an_array', [1, 2])->getIterator()->getArrayCopy()['an_array']);
    }

    public function testCustomFieldsArePerClass(): void
    {
        // The "has" methods are cached per class: the first class read must not hide the custom fields of others.
        self::assertSame(['chu' => true], new ChuEntity()->extract());
        self::assertSame(
            ['pika' => 'chu', 'pika_hash' => 'cbcefaf71b4677cb8bcc006e0aeaa34a'],
            new PikaEntity(['pika' => 'chu'])->extract()
        );
    }

    public function testIsset(): void
    {
        $entity = new ChuEntity(['pika' => 'whatever']);
        self::assertTrue(isset($entity->pika));
        self::assertFalse(isset($entity->no_such_key));
    }

    public function testUnset(): void
    {
        $entity = new ChuEntity(['pika' => 'whatever']);
        self::assertTrue(isset($entity->pika));
        unset($entity->pika);
        self::assertFalse(isset($entity->pika));
    }

    public function testModifiedColumn(): void
    {
        $entity = new PikaEntity();
        self::assertSame([], $entity->getModifiedColumns());
        self::assertSame(['chu'], $entity->setChu('foo')->getModifiedColumns());
        self::assertSame([], $entity->clearChu()->getModifiedColumns());
    }
}

class PikaEntity extends PommFlexibleEntity
{
    public function getPika(): string
    {
        return strtoupper((string) $this->get('pika'));
    }

    public function setChu($val): static
    {
        $this->set('chu', strtolower((string) $val));

        return $this;
    }

    public function getPikaHash(): string
    {
        return md5((string) $this->get('pika'));
    }

    public function hasPikaHash(): bool
    {
        return $this->has('pika');
    }
}

class ChuEntity extends PommFlexibleEntity
{
    public function __construct(array $values = [])
    {
        $this->set('chu', true);
        parent::__construct($values);
    }
}
