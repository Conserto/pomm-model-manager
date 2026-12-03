<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Unit\Model\FlexibleEntity;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PommProject\ModelManager\Exception\ModelException;
use PommProject\ModelManager\Model\FlexibleEntity\FlexibleContainer;

#[CoversClass(FlexibleContainer::class)]
final class FlexibleContainerTest extends TestCase
{
    /** @param array<string, mixed> $values */
    private static function createContainer(array $values = []): FlexibleContainer
    {
        $container = new class extends FlexibleContainer {};

        return $values === [] ? $container : $container->hydrate($values);
    }

    private static function assertModelException(callable $callable, string $message): void
    {
        try {
            $callable();
            self::fail('Expected ModelException was not thrown.');
        } catch (ModelException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testHydrate(): void
    {
        $container = self::createContainer();
        self::assertSame($container, $container->hydrate(["a" => "one"]));
        self::assertSame(["a" => "one"], $container->fields());
        self::assertSame($container, $container->hydrate(["b" => "two"]));
        self::assertSame(["a" => "one", "b" => "two"], $container->fields());
        self::assertSame($container, $container->hydrate(["a" => "three", "c" => "four"]));
        self::assertSame(["a" => "three", "b" => "two", "c" => "four"], $container->fields());
    }

    public function testFields(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => null]);
        self::assertSame(["a" => "one", "b" => "two", "c" => null], $container->fields());
        self::assertSame(["a" => "one"], $container->fields(["a"]));
        self::assertSame(["a" => "one", "c" => null], $container->fields(["a", "c"]));
        self::assertSame([], $container->fields([]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("{a, b, c}");
        $container->fields(["d"]);
    }

    public function testExtract(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => "three"]);
        self::assertSame(["a" => "one", "b" => "two", "c" => "three"], $container->extract());
    }

    public function testGetIterator(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => "three"]);
        self::assertInstanceOf(\ArrayIterator::class, $container->getIterator());
        self::assertSame(["a" => "one", "b" => "two", "c" => "three"], $container->getIterator()->getArrayCopy());
    }

    public function testGenericGet(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => "three"]);
        self::assertSame("one", $container->getA());
        self::assertSame("three", $container->getC());
        self::assertModelException(fn() => $container->getPika(), "{a, b, c");
    }

    public function testGenericSet(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => "three"]);
        self::assertSame($container, $container->setPika('chu'));
        self::assertSame(["a" => "one", "b" => "two", "c" => "three", "pika" => "chu"], $container->fields());
        self::assertSame($container, $container->setA("four"));
        self::assertSame(["a" => "four", "b" => "two", "c" => "three", "pika" => "chu"], $container->fields());
        self::assertSame($container, $container->setA(null));
        self::assertSame(["a" => null, "b" => "two", "c" => "three", "pika" => "chu"], $container->fields());
    }

    public function testGenericHas(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => null]);
        self::assertTrue($container->hasA());
        self::assertFalse($container->hasPika());
        self::assertTrue($container->hasC());
    }

    public function testGenericClear(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => "three"]);
        self::assertSame($container, $container->clearA());
        self::assertSame(["b" => "two", "c" => "three"], $container->fields());
        self::assertModelException(fn() => $container->clearA(), "{b, c");
    }

    public function testCall(): void
    {
        $container = self::createContainer(["a" => "one", "b" => "two", "c" => "three"]);
        self::assertModelException(fn() => $container->pika(), "No such argument");
        self::assertModelException(fn() => $container->cliPika(), "No such method");
    }
}
