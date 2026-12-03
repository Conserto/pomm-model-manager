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
use PommProject\ModelManager\Converter\ConverterPooler;
use PommProject\ModelManager\Tests\Fixture\ConverterFixture;
use PommProject\ModelManager\Tests\Fixture\ConverterFixtureModel;
use PommProject\ModelManager\Tests\Fixture\LinkedFixture;
use PommProject\ModelManager\Tests\Unit\BaseTestCase;

#[CoversClass(ConverterPooler::class)]
final class ConverterPoolerTest extends BaseTestCase
{
    public function testConverterPooler(): void
    {
        $session = $this->buildSession();
        $model = $session->getModel(ConverterFixtureModel::class);
        $entity = $model->findOneWithLinkedFixture();

        self::assertInstanceOf(ConverterFixture::class, $entity);
        self::assertSame(1, $entity['id']);
        self::assertSame('converter_fixture_test', $entity['label']);
        self::assertSame(2, $entity['id_linked_fixture']);
        self::assertNotNull($entity['linked_fixture']);

        $linkedFixtureEntity = $entity->get('linked_fixture');
        self::assertInstanceOf(LinkedFixture::class, $linkedFixtureEntity);
        self::assertSame(2, $linkedFixtureEntity['id']);
        self::assertSame('linked_fixture_test', $linkedFixtureEntity['label']);
    }
}
