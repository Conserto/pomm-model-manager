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
use PommProject\Foundation\Converter\ConverterHolder;
use PommProject\Foundation\Converter\ConverterPooler;
use PommProject\Foundation\Session\Session;
use PommProject\ModelManager\Model\ModelPooler;
use PommProject\ModelManager\Tester\VanillaSessionTestCase;
use PommProject\ModelManager\Tests\Fixture\SimpleFixtureModel;

#[CoversClass(ModelPooler::class)]
final class ModelPoolerTest extends VanillaSessionTestCase
{
    protected function initializeSession(Session $session): void
    {
        $session
            ->registerClientPooler(new ConverterPooler(new ConverterHolder))
            ->registerClientPooler(new ModelPooler())
            ;
    }

    public function testGetPoolerType(): void
    {
        self::assertSame('model', (new ModelPooler())->getPoolerType());
    }

    public function testGetClient(): void
    {
        $session = $this->buildSession();
        $modelClass = SimpleFixtureModel::class;
        $modelInstance = $session->getClientUsingPooler('model', $modelClass);

        self::assertInstanceOf($modelClass, $modelInstance);
        self::assertSame($modelInstance, $session->getClientUsingPooler('model', $modelClass), 'Client is not in the ClientHolder.');
    }
}
