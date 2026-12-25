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

namespace Tests\Core\Integration\Security\Token\Infrastructure\Api\FindTokens;

use Centreon\Infrastructure\DatabaseConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Core\Integration\CoreApiTestCase;

final class FindTokensIntegrationTest extends CoreApiTestCase
{
    private const ENDPOINT = '/api/latest/administration/tokens';
    private const FIRST_USER = 'test-token-first';
    private const SECOND_USER = 'test-token-second';

    /**
     * The keys follow the reverse order of the names: the storage order is never the expected one.
     */
    private const TOKENS = [
        'sort-key-1' => ['sort-c', self::FIRST_USER],
        'sort-key-2' => ['sort-b', self::SECOND_USER],
        'sort-key-3' => ['sort-b', self::FIRST_USER],
        'sort-key-4' => ['sort-a', self::FIRST_USER],
    ];

    /**
     * Committed, like the users: the token repository reads through its own connection.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::withDatabase(static function (DatabaseConnection $db): void {
            foreach (self::TOKENS as $key => [$name, $userAlias]) {
                self::createToken($db, $key, $name, $userAlias);
            }
        });
    }

    public static function tearDownAfterClass(): void
    {
        self::withDatabase(static function (DatabaseConnection $db): void {
            $db->prepare("DELETE FROM security_token WHERE token LIKE 'sort-key-%'")->execute();
        });
        parent::tearDownAfterClass();
    }

    /**
     * @param array<string, int|string> $parameters
     * @param list<string> $expected
     */
    #[DataProvider('sorts')]
    public function testTokensWithEqualValuesAreSortedByNameThenUser(array $parameters, array $expected): void
    {
        $this->login(self::FIRST_USER);

        self::assertSame($expected, $this->listTokens($parameters));
    }

    /**
     * @return iterable<string, array{array<string, int|string>, list<string>}>
     */
    public static function sorts(): iterable
    {
        $first = self::FIRST_USER;
        $second = self::SECOND_USER;
        $byName = ["sort-a {$first}", "sort-b {$first}", "sort-b {$second}", "sort-c {$first}"];

        yield 'default sort, same creation date' => [[], $byName];

        yield 'same type' => [['sort_by' => '{"type":"desc"}'], $byName];

        yield 'second page' => [['sort_by' => '{"type":"asc"}', 'limit' => 2, 'page' => 2], array_slice($byName, 2)];

        yield 'the requested sort comes first' => [
            ['sort_by' => '{"token_name":"desc"}'],
            ["sort-c {$first}", "sort-b {$first}", "sort-b {$second}", "sort-a {$first}"],
        ];
    }

    protected static function apiUsers(): array
    {
        return [self::FIRST_USER, self::SECOND_USER];
    }

    /**
     * @param array<string, int|string> $parameters
     *
     * @return list<string> the name and the user of each token
     */
    private function listTokens(array $parameters): array
    {
        $query = http_build_query($parameters + ['search' => '{"token_name":{"$lk":"sort-%"}}']);
        $response = $this->request('GET', self::ENDPOINT . '?' . $query);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        /** @var array{result: list<array{name: string, user: array{name: string}}>} $body */
        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return array_map(static fn (array $token): string => "{$token['name']} {$token['user']['name']}", $body['result']);
    }

    /**
     * @param \Closure(DatabaseConnection): void $action
     */
    private static function withDatabase(\Closure $action): void
    {
        self::bootKernel();
        /** @var DatabaseConnection $db */
        $db = self::getContainer()->get(DatabaseConnection::class);

        try {
            $action($db);
        } finally {
            self::ensureKernelShutdown();
        }
    }

    private static function createToken(DatabaseConnection $db, string $key, string $name, string $userAlias): void
    {
        $statement = $db->prepare(
            'INSERT INTO security_token (token, creation_date, expiration_date) VALUES (:key, 1700000000, NULL)'
        );
        $statement->execute([':key' => $key]);
        $providerTokenId = (int) $db->lastInsertId();

        $statement = $db->prepare(
            'INSERT INTO security_authentication_tokens'
            . ' (token, provider_token_id, provider_configuration_id, user_id, token_name, token_type, creator_id, creator_name)'
            . " SELECT :key, :providerTokenId, 1, contact_id, :name, 'manual', contact_id, contact_name"
            . ' FROM contact WHERE contact_alias = :alias'
        );
        $statement->execute([':key' => $key, ':providerTokenId' => $providerTokenId, ':name' => $name, ':alias' => $userAlias]);
    }
}
