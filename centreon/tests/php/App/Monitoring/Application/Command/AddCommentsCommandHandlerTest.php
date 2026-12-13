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

namespace Tests\App\Monitoring\Application\Command;

use App\Monitoring\Application\Command\AddCommentsCommand;
use App\Monitoring\Application\Command\AddCommentsCommandHandler;
use App\Monitoring\Domain\Exception\EngineCommandsNotSentException;
use App\Monitoring\Domain\Exception\MonitoredResourceNotFoundException;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Security\Domain\Aggregate\ActingUser;
use PHPUnit\Framework\TestCase;
use Tests\App\Monitoring\Infrastructure\Double\EngineCommandSenderSpy;
use Tests\App\Monitoring\Infrastructure\Double\FakeMonitoredResourceRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class AddCommentsCommandHandlerTest extends TestCase
{
    private FakeMonitoredResourceRepository $resourceRepository;

    private EngineCommandSenderSpy $engineCommandSender;

    private AddCommentsCommandHandler $handler;

    private MonitoredResource $host;

    private MonitoredResource $service;

    protected function setUp(): void
    {
        $this->resourceRepository = new FakeMonitoredResourceRepository();
        $this->engineCommandSender = new EngineCommandSenderSpy();
        $this->handler = new AddCommentsCommandHandler($this->resourceRepository, $this->engineCommandSender);

        $this->host = new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1);
        $this->service = new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1);
        $this->resourceRepository->add($this->host);
        $this->resourceRepository->add($this->service);
    }

    public function testItAsksTheEnginesToCommentEveryResource(): void
    {
        ($this->handler)($this->command([new MonitoredResourceId(12), new MonitoredResourceId(12, 34)], text: '  Disk replaced  ', persistent: false));

        self::assertSame(
            [['resources' => [$this->host, $this->service], 'author' => 'jdoe', 'text' => 'Disk replaced', 'persistent' => false]],
            $this->engineCommandSender->addedComments,
        );
    }

    public function testAResourceListedTwiceIsCommentedOnce(): void
    {
        ($this->handler)($this->command([new MonitoredResourceId(12, 34), new MonitoredResourceId(12), new MonitoredResourceId(12, 34)]));

        self::assertEquals([[new MonitoredResourceId(12, 34), new MonitoredResourceId(12)]], $this->resourceRepository->lookups);
        self::assertCount(1, $this->engineCommandSender->addedComments);
        self::assertSame([$this->service, $this->host], $this->engineCommandSender->addedComments[0]['resources']);
    }

    public function testNothingIsSentWhenOneResourceIsUnknown(): void
    {
        $this->expectException(MonitoredResourceNotFoundException::class);

        try {
            ($this->handler)($this->command([new MonitoredResourceId(12), new MonitoredResourceId(12, 999)]));
        } finally {
            self::assertSame([], $this->engineCommandSender->addedComments);
        }
    }

    public function testNothingIsSentWhenOneResourceIsOutsideTheScopeOfARestrictedActor(): void
    {
        $this->resourceRepository->add(new MonitoredResource(new MonitoredResourceId(56), 'db-01', null, pollerId: 2), inRestrictedScope: false);

        $this->expectException(MonitoredResourceNotFoundException::class);

        try {
            ($this->handler)($this->command([new MonitoredResourceId(12), new MonitoredResourceId(56)], actor: TestActingUsers::restricted(7)));
        } finally {
            self::assertSame([], $this->engineCommandSender->addedComments);
        }
    }

    public function testAnUnrestrictedActorIsNotScopedByAcl(): void
    {
        $hidden = new MonitoredResource(new MonitoredResourceId(56), 'db-01', null, pollerId: 2);
        $this->resourceRepository->add($hidden, inRestrictedScope: false);

        ($this->handler)($this->command([new MonitoredResourceId(56)], actor: TestActingUsers::unrestricted(1)));

        self::assertSame([$hidden], $this->engineCommandSender->addedComments[0]['resources']);
    }

    public function testAnInvalidTextIsRefusedBeforeAnyLookup(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        try {
            ($this->handler)($this->command([new MonitoredResourceId(12)], text: "first line\nsecond line"));
        } finally {
            self::assertSame([], $this->resourceRepository->lookups);
            self::assertSame([], $this->engineCommandSender->addedComments);
        }
    }

    public function testAnEngineFailureReachesTheCaller(): void
    {
        $this->engineCommandSender->exception = new EngineCommandsNotSentException('centcore is not writable');

        $this->expectException(EngineCommandsNotSentException::class);

        ($this->handler)($this->command([new MonitoredResourceId(12)]));
    }

    /**
     * @param non-empty-list<MonitoredResourceId> $resources
     */
    private function command(array $resources, string $text = 'Disk replaced', bool $persistent = true, ?ActingUser $actor = null): AddCommentsCommand
    {
        return new AddCommentsCommand($resources, $text, $persistent, 'jdoe', $actor ?? TestActingUsers::restricted(7));
    }
}
