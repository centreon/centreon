<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace Tests\Centreon\Infrastructure\Downtime;

use Adaptation\Database\Connection\Model\ConnectionConfig;
use Centreon\Domain\RequestParameters\RequestParameters;
use Centreon\Infrastructure\DatabaseConnection;
use Centreon\Infrastructure\Downtime\DowntimeRepositoryRDB;
use Centreon\Infrastructure\RequestParameters\RequestParametersTranslatorException;
use Centreon\Infrastructure\RequestParameters\SqlRequestParametersTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class DowntimeRepositoryRDBTest extends TestCase
{
    /** @var array<string, array{value: mixed, type: int}> the values bound to the prepared query */
    private array $bindings = [];

    private RequestParameters $requestParameters;

    private DowntimeRepositoryRDB $repository;

    protected function setUp(): void
    {
        $db = $this->createMock(DatabaseConnection::class);
        $db->method('getConnectionConfig')->willReturn(
            new ConnectionConfig('localhost', 'user', 'password', 'centreon', 'centreon_storage')
        );
        $db->method('prepare')->willReturnCallback(function (): \PDOStatement {
            $statement = $this->createMock(\PDOStatement::class);
            $statement->method('bindValue')->willReturnCallback(
                function (string $name, mixed $value, int $type): bool {
                    $this->bindings[$name] = ['value' => $value, 'type' => $type];

                    return true;
                }
            );
            $statement->method('execute')->willReturn(true);
            $statement->method('fetch')->willReturn(false);

            return $statement;
        });
        $db->method('query')->willReturn(false);

        $this->requestParameters = new RequestParameters();
        $this->repository = new DowntimeRepositoryRDB(
            $db,
            new SqlRequestParametersTranslator($this->requestParameters)
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideDateProperties(): iterable
    {
        yield 'start_time' => ['start_time'];

        yield 'end_time' => ['end_time'];

        yield 'entry_time' => ['entry_time'];

        yield 'deletion_time' => ['deletion_time'];
    }

    #[DataProvider('provideDateProperties')]
    public function testDateFilterIsBoundAsTimestamp(string $property): void
    {
        $this->requestParameters->setSearch(
            json_encode([$property => ['$le' => '2026-06-06T00:00:00+00:00']], JSON_THROW_ON_ERROR)
        );

        $this->repository->findDowntimesForAdminUser();

        self::assertSame(['value' => 1780704000, 'type' => \PDO::PARAM_INT], $this->bindings[':value_1']);
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function provideTimestamps(): iterable
    {
        yield 'integer' => [1780704000];

        yield 'numeric string' => ['1780704000'];
    }

    #[DataProvider('provideTimestamps')]
    public function testTimestampFilterIsKeptAsIs(int|string $timestamp): void
    {
        $this->requestParameters->setSearch(
            json_encode(['end_time' => ['$gt' => $timestamp]], JSON_THROW_ON_ERROR)
        );

        $this->repository->findDowntimesForAdminUser();

        self::assertSame(['value' => 1780704000, 'type' => \PDO::PARAM_INT], $this->bindings[':value_1']);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidDates(): iterable
    {
        yield 'invalid date' => ['not-a-date', 'Invalid date "not-a-date" for "end_time"'];

        yield 'empty string' => ['', 'Invalid date "" for "end_time"'];

        yield 'blank string' => ['  ', 'Invalid date "  " for "end_time"'];

        yield 'nonexistent date' => ['2026-02-30T00:00:00+00:00', 'Invalid date "2026-02-30T00:00:00+00:00" for "end_time"'];

        yield 'nonexistent date without time' => ['2026-04-31', 'Invalid date "2026-04-31" for "end_time"'];

        yield 'array' => [[1], 'Invalid date for "end_time"'];

        yield 'boolean' => [true, 'Invalid date for "end_time"'];

        yield 'float' => [1780704000.5, 'Invalid date for "end_time"'];
    }

    #[DataProvider('provideInvalidDates')]
    public function testInvalidDateIsRejected(mixed $invalidDate, string $expectedMessage): void
    {
        $this->requestParameters->setSearch(
            json_encode(['end_time' => ['$le' => $invalidDate]], JSON_THROW_ON_ERROR)
        );

        $this->expectException(RequestParametersTranslatorException::class);
        $this->expectExceptionCode(Response::HTTP_BAD_REQUEST);
        $this->expectExceptionMessage($expectedMessage);

        $this->repository->findDowntimesForAdminUser();
    }
}
