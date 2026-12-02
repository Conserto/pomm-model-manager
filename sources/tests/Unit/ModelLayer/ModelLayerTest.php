<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Unit\ModelLayer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PommProject\Foundation\Exception\SqlException;
use PommProject\Foundation\Session\Connection;
use PommProject\Foundation\Session\Session;
use PommProject\ModelManager\Exception\ModelLayerException;
use PommProject\ModelManager\ModelLayer\ModelLayer;
use PommProject\ModelManager\Tester\ModelSessionTestCase;
use PommProject\ModelManager\Tests\Fixture\SimpleModelLayer;

#[CoversClass(ModelLayer::class)]
final class ModelLayerTest extends ModelSessionTestCase
{
    protected function setUp(): void
    {
        $this
            ->buildSession()
            ->getConnection()
            ->executeAnonymousQuery(<<<EOSQL
drop schema if exists pomm_test cascade;
create schema pomm_test;
create table pomm_test.pika (id serial primary key);
create table pomm_test.chu (id serial primary key, pika_id int not null references pomm_test.pika (id) deferrable);
EOSQL
            )
        ;
    }

    protected function tearDown(): void
    {
        $this
            ->buildSession()
            ->getConnection()
            ->executeAnonymousQuery('drop schema if exists pomm_test cascade;')
            ;
    }

    protected function initializeSession(Session $session): void
    {
    }

    /**
     * Each call builds its own session, hence its own connection: a transaction left open by a failing test ends with
     * the session, shut down after the test.
     */
    private function getModelLayer(): SimpleModelLayer
    {
        $modelLayer = $this->buildSession()->getModelLayer(SimpleModelLayer::class);
        self::assertInstanceOf(SimpleModelLayer::class, $modelLayer);

        return $modelLayer;
    }

    public function testSetDeferrable(): void
    {
        $modelLayer = $this->getModelLayer();
        self::assertSame(
            $modelLayer,
            $modelLayer->setDeferrable(['pomm_test.chu_pika_id_fkey'], Connection::CONSTRAINTS_DEFERRED)
        );

        $this->expectException(ModelLayerException::class);
        $this->expectExceptionMessage("'chu' is not a valid constraint modifier");
        $modelLayer->setDeferrable(['pomm_test.chu_pika_id_fkey'], 'chu');
    }

    public function testTransaction(): void
    {
        $modelLayer = $this->getModelLayer();

        self::assertSame($modelLayer, $modelLayer->startTransaction());
        self::assertTrue($modelLayer->isInTransaction());
        self::assertSame($modelLayer, $modelLayer->setSavepoint('12 345'));
        self::assertTrue($modelLayer->isInTransaction());
        self::assertSame($modelLayer, $modelLayer->releaseSavepoint('12 345'));
        self::assertTrue($modelLayer->isInTransaction());
        self::assertSame($modelLayer, $modelLayer->setSavepoint('chu'));
        self::assertTrue($modelLayer->isInTransaction());
        self::assertSame($modelLayer, $modelLayer->rollbackTransaction('chu'));
        self::assertTrue($modelLayer->isInTransaction());
        self::assertNull($modelLayer->sendNotifyWithObserver('plop', 'whatever'));
        self::assertTrue($modelLayer->isTransactionOk());

        try {
            $modelLayer->releaseSavepoint('not exist');
            self::fail('Expected SqlException was not thrown.');
        } catch (SqlException $e) {
            self::assertStringContainsString('not exist', $e->getMessage());
        }

        self::assertTrue($modelLayer->isInTransaction());
        self::assertFalse($modelLayer->isTransactionOk());
        self::assertSame($modelLayer, $modelLayer->commitTransaction());
        self::assertContains('whatever', $modelLayer->sendNotifyWithObserver('plop', 'whatever'));
    }

    /** @return array<string, array{string}> */
    public static function channelProvider(): array
    {
        return [
            'mixed case' => ['MyChannel'],
            'SQL in the name' => ['probe; create table pomm_test.notify_probe (i int); --'],
            'quote in the name' => ['a"b'],
        ];
    }

    /** The channel is escaped as the Observer escapes it in its LISTEN: the notification arrives, nothing else runs. */
    #[DataProvider('channelProvider')]
    public function testSendNotifyEscapesTheChannel(string $channel): void
    {
        $modelLayer = $this->getModelLayer();

        self::assertContains('payload', $modelLayer->sendNotifyWithObserver($channel, 'payload'));
        self::assertNull(
            $modelLayer->executeAnonymousQuery("select to_regclass('pomm_test.notify_probe') as t")->fetchRow(0)['t']
        );
    }

    /** @return array<string, array{string}> */
    public static function isolationLevelProvider(): array
    {
        return [
            'read committed'  => [Connection::ISOLATION_READ_COMMITTED],
            'repeatable read' => [Connection::ISOLATION_REPEATABLE_READ],
            'serializable'    => [Connection::ISOLATION_SERIALIZABLE],
        ];
    }

    #[DataProvider('isolationLevelProvider')]
    public function testSetTransactionIsolationLevel(string $level): void
    {
        $modelLayer = $this->getModelLayer();
        $modelLayer->startTransaction();

        self::assertSame($modelLayer, $modelLayer->setTransactionIsolationLevel($level));
        self::assertSame(strtolower($level), $this->getTransactionSetting($modelLayer, 'transaction_isolation'));

        $modelLayer->rollbackTransaction();
    }

    public function testSetTransactionAccessMode(): void
    {
        $modelLayer = $this->getModelLayer();
        $modelLayer->startTransaction();

        self::assertSame($modelLayer, $modelLayer->setTransactionAccessMode(Connection::ACCESS_MODE_READ_WRITE));
        self::assertSame('off', $this->getTransactionSetting($modelLayer, 'transaction_read_only'));
        self::assertSame($modelLayer, $modelLayer->setTransactionAccessMode(Connection::ACCESS_MODE_READ_ONLY));
        self::assertSame('on', $this->getTransactionSetting($modelLayer, 'transaction_read_only'));

        $modelLayer->rollbackTransaction();
    }

    private function getTransactionSetting(SimpleModelLayer $modelLayer, string $setting): string
    {
        return $modelLayer->getSession()
            ->getQueryManager()
            ->query(sprintf('show %s', $setting))
            ->current()[$setting]
            ;
    }
}
