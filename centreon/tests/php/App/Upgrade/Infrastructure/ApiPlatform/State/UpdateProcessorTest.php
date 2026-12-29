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

namespace Tests\App\Upgrade\Infrastructure\ApiPlatform\State;

use ApiPlatform\Metadata\Post;
use App\Shared\Domain\Collection;
use App\Upgrade\Application\Command\UpdatePlatformCommand;
use App\Upgrade\Domain\Model\ModuleUpdateFailure;
use App\Upgrade\Infrastructure\ApiPlatform\Resource\UpdateResource;
use App\Upgrade\Infrastructure\ApiPlatform\State\UpdateProcessor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Tests\App\Shared\Double\CommandBusSpy;

final class UpdateProcessorTest extends TestCase
{
    public function testAnswersNoContentWhenEveryModuleIsUpdated(): void
    {
        $commandBus = new CommandBusSpy();
        $commandBus->result = new Collection([], ModuleUpdateFailure::class);

        $response = (new UpdateProcessor($commandBus))->process(new UpdateResource(), new Post());

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertEquals([new UpdatePlatformCommand()], $commandBus->executed);
    }

    public function testListsTheModulesLeftOutdated(): void
    {
        $commandBus = new CommandBusSpy();
        $commandBus->result = new Collection([new ModuleUpdateFailure('bam', 'upgrade.sql failed')], ModuleUpdateFailure::class);

        $resource = (new UpdateProcessor($commandBus))->process(new UpdateResource(), new Post());

        self::assertEquals(new UpdateResource([['module' => 'bam', 'reason' => 'upgrade.sql failed']]), $resource);
    }

    public function testListsEveryModuleLeftOutdatedInOrder(): void
    {
        $commandBus = new CommandBusSpy();
        $commandBus->result = new Collection([new ModuleUpdateFailure('bam', 'a'), new ModuleUpdateFailure('map', 'b')], ModuleUpdateFailure::class);

        $resource = (new UpdateProcessor($commandBus))->process(new UpdateResource(), new Post());

        self::assertEquals(new UpdateResource([['module' => 'bam', 'reason' => 'a'], ['module' => 'map', 'reason' => 'b']]), $resource);
    }
}
