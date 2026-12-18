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

namespace App\Monitoring\Application\Command;

use App\Monitoring\Domain\Exception\MonitoredResourceNotFoundException;
use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Monitoring\Domain\Service\EngineCommandSenderInterface;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

#[AsCommandHandler]
final readonly class AddCommentsCommandHandler
{
    public function __construct(
        private MonitoredResourceRepository $resourceRepository,
        private EngineCommandSenderInterface $engineCommandSender,
    ) {
    }

    public function __invoke(AddCommentsCommand $command): void
    {
        Assert::notEmpty($command->resources);
        $text = new CommentText($command->text);

        // A resource listed twice is commented once.
        $ids = [];
        foreach ($command->resources as $id) {
            $ids[$id->hostId . ':' . $id->serviceId] = $id;
        }

        $resources = $this->resourceRepository->findAccessible(
            new Collection(array_values($ids), MonitoredResourceId::class),
            $command->actor,
        );

        // All or nothing: commenting only some of the resources would leave the user unsure of what was done.
        if (count($resources) !== count($ids)) {
            throw new MonitoredResourceNotFoundException();
        }

        $this->engineCommandSender->addComments($resources, $command->author, $text, $command->persistent);
    }
}
