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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth;

use ApiPlatform\Metadata\GetCollection;
use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Domain\Repository\HostGroupHealthRepository;
use App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth\HostGroupHealthResourceTransformer;
use App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth\ListHostGroupHealthProvider;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class ListHostGroupHealthProviderTraceTest extends TestCase
{
    private const USER_ID = 7;

    /** @var list<HostGroupHealth> */
    private array $found = [];

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testItLogsWhoReadWhichHostGroupsByIdOnly(): void
    {
        $this->found = [new HostGroupHealth(new HostGroupId(3), 'secret-granted', HostCounts::none(), new Collection([], HostHealth::class), 0)];

        $this->provide(['host_group_id' => ['3', '5']]);

        self::assertSame(
            [[
                'level' => 'debug',
                'message' => 'Host group health: read the host groups the actor may see among the requested ones',
                'context' => ['user_id' => self::USER_ID, 'requested_host_group_ids' => [3, 5], 'returned_host_group_ids' => [3]],
            ]],
            $this->logger->records(),
        );
        self::assertStringNotContainsString('secret', json_encode($this->logger->records(), flags: JSON_THROW_ON_ERROR));
    }

    public function testItLogsARepeatedIdOnce(): void
    {
        $this->provide(['host_group_id' => ['3', '3', '5']]);

        self::assertSame(
            [['user_id' => self::USER_ID, 'requested_host_group_ids' => [3, 5], 'returned_host_group_ids' => []]],
            array_column($this->logger->records(), 'context'),
        );
    }

    public function testItLogsAnEmptyReadWhenTheScopeAllowsNothing(): void
    {
        $this->provide(['host_group_id' => ['5']]);

        self::assertSame(
            ['user_id' => self::USER_ID, 'requested_host_group_ids' => [5], 'returned_host_group_ids' => []],
            $this->logger->lastRecord()['context'] ?? null,
        );
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function provide(array $filters): void
    {
        $found = $this->found;
        $repository = new class ($found) implements HostGroupHealthRepository {
            /**
             * @param list<HostGroupHealth> $found
             */
            public function __construct(private array $found)
            {
            }

            public function find(HostGroupHealthCriteria $criteria): Collection
            {
                return new Collection($this->found, HostGroupHealth::class);
            }
        };
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(
            new CredentialUser(new Credential(new CredentialIdentifier('viewer'), new UserId(self::USER_ID), true)),
        );

        (new ListHostGroupHealthProvider($repository, new HostGroupHealthResourceTransformer(), $security, $this->logger))
            ->provide(new GetCollection(), [], ['filters' => $filters]);
    }
}
