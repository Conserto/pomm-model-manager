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
use PommProject\ModelManager\Model\IdentityMapper;
use PommProject\ModelManager\Tests\Fixture\ComplexFixture;

#[CoversClass(IdentityMapper::class)]
final class IdentityMapperTest extends TestCase
{
    public function testFetch(): void
    {
        $fixture = new ComplexFixture(['created_at' => new \DateTime("2014-10-30 10:13:56.420342+00"), 'some_id' => 1, 'yes' => true ]);
        $mapper = new IdentityMapper();

        self::assertSame($fixture, $mapper->fetch($fixture, ['some_id']));
        self::assertSame(
            $fixture,
            $mapper->fetch(new ComplexFixture(['created_at' => new \DateTime("2013-10-30 10:13:56.420342+00"), 'some_id' => 1, 'yes' => false ]), ['some_id'])
        );
        self::assertSame('2013', $fixture->get('created_at')->format('Y'));
        self::assertFalse($fixture->get('yes'));

        self::assertSame($mapper, $mapper->clear());
        self::assertSame($fixture, $mapper->fetch($fixture, ['some_id', 'created_at']));
        self::assertSame(
            $fixture,
            $mapper->fetch(new ComplexFixture(['created_at' => new \DateTime("2013-10-30 10:13:56.420342+00"), 'some_id' => 1, 'yes' => true ]), ['some_id', 'created_at'])
        );
        self::assertTrue($fixture->get('yes'));
    }
}
