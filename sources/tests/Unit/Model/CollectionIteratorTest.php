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

use PommProject\Foundation\Session\Session;
use PHPUnit\Framework\Attributes\CoversClass;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\CollectionIterator;
use PommProject\ModelManager\Model\Projection;
use PommProject\ModelManager\Session as ModelManagerSession;
use PommProject\ModelManager\Tester\ModelSessionTestCase;
use PommProject\ModelManager\Tests\Fixture\SimpleFixture;
use PommProject\ModelManager\Tests\Fixture\SimpleFixtureModel;

#[CoversClass(CollectionIterator::class)]
final class CollectionIteratorTest extends ModelSessionTestCase
{
    private ?ModelManagerSession $session = null;

    private function getSession(): ModelManagerSession
    {
        return $this->session ??= $this->buildSession();
    }

    protected function initializeSession(Session $session): void
    {
        $session
            ->registerClient(new SimpleFixtureModel)
            ;
    }

    private function getCollection(): CollectionIterator
    {
        $sql = <<<SQL
select
    id, some_data
from
    (values (1, 'one'), (2, 'two'), (3, 'three'), (4, 'four'))
        pika (id, some_data)
SQL;

        return new CollectionIterator(
            $this->getSession()->getConnection()->sendQueryWithParameters($sql),
            $this->getSession(),
            new Projection(SimpleFixture::class, ['id' => 'int4', 'some_data' => 'varchar'])
        );
    }

    public function testGetWithoutFilters(): void
    {
        $collection = $this->getCollection();

        self::assertInstanceOf(SimpleFixture::class, $collection->get(0));
        self::assertSame(['Id' => 1, 'SomeData' => 'one'], $collection->get(0)->extract());
        self::assertSame(['Id' => 4, 'SomeData' => 'four'], $collection->get(3)->extract());
    }

    public function testGetWithFilters(): void
    {
        $collection = $this->getCollection();
        $collection->registerFilter(
            function (array $values): array { $values['id'] *= 2; return $values; }
        )
            ->registerFilter(
                function (array $values): array {
                    $values['some_data'] =
                        strlen((string) $values['some_data']) > 3
                        ? null
                        : $values['some_data'];
                    ++$values['id'];
                    $values['new_value'] = 'love pomm';

                    return $values;
                }
        );

        self::assertSame(['Id' => 3, 'SomeData' => 'one', 'NewValue' => 'love pomm'], $collection->get(0)->extract());
        self::assertSame(['Id' => 9, 'SomeData' => null, 'NewValue' => 'love pomm'], $collection->get(3)->extract());
    }

    public function testGetWithWrongFilter(): void
    {
        $collection = $this->getCollection();
        $collection->registerFilter(fn($values): mixed => $values['id']);

        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('Filters MUST return an array');
        $collection->get(2);
    }

    public function testExtract(): void
    {
        self::assertSame(
            [
                ['Id' => 1, 'SomeData' => 'one'],
                ['Id' => 2, 'SomeData' => 'two'],
                ['Id' => 3, 'SomeData' => 'three'],
                ['Id' => 4, 'SomeData' => 'four'],
            ],
            $this->getCollection()->extract()
        );
    }

    public function testSlice(): void
    {
        self::assertSame(['one', 'two', 'three', 'four'], $this->getCollection()->slice('some_data'));
    }
}
