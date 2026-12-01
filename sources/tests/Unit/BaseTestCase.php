<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Unit;

use PommProject\Foundation\Exception\SqlException;
use PommProject\Foundation\Session\Session;
use PommProject\ModelManager\Converter\PgEntity;
use PommProject\ModelManager\Tests\Fixture\ComplexFixture;
use PommProject\ModelManager\Tests\Fixture\ComplexFixtureStructure;
use PommProject\ModelManager\Tests\Fixture\ComplexNumber;
use PommProject\ModelManager\Tests\Fixture\ComplexNumberStructure;
use PommProject\ModelManager\Tester\ModelSessionTestCase;

abstract class BaseTestCase extends ModelSessionTestCase
{
    protected function initializeSession(Session $session): void
    {
    }

    /**
     * Register the converters of the composite fixture types. Tests needing them call it on the session they build.
     */
    protected function setUpSession(Session $session): Session
    {
        $session
            ->getPoolerForType('converter')
            ->getConverterHolder()
            ->registerConverter(
                'ComplexNumber',
                new PgEntity(ComplexNumber::class, new ComplexNumberStructure()),
                ['pomm_test.complex_number']
            )
            ->registerConverter(
                'ComplexFixture',
                new PgEntity(ComplexFixture::class, new ComplexFixtureStructure()),
                ['complex_fixture']
            )
            ;

        return $session;
    }

    protected function setUp(): void
    {
        $session = $this->buildSession();
        $sql =
            [
                "drop schema if exists pomm_test cascade",
                "begin",
                "create schema pomm_test",
                "create type pomm_test.complex_number as (real float8, imaginary float8)",
                "commit",
            ];

        try {
            $session->getConnection()->executeAnonymousQuery(implode(';', $sql));
        } catch (SqlException $e) {
            $session->getConnection()->executeAnonymousQuery('rollback');
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        $this
            ->buildSession()
            ->getConnection()
            ->executeAnonymousQuery('drop schema if exists pomm_test cascade')
            ;
    }
}
