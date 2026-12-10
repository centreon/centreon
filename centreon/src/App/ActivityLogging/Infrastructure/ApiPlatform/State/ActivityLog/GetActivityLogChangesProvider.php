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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\ConfigurationPageEnum;
use App\ActivityLogging\Domain\Aggregate\FieldChange;
use App\ActivityLogging\Domain\Exception\ActivityLogNotFoundException;
use App\ActivityLogging\Domain\Repository\ActivityLogRepository;
use App\ActivityLogging\Domain\Repository\TargetPageRepository;
use App\ActivityLogging\Domain\Service\ChangeHistoryBuilder;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogFieldChangeOutput;
use Webmozart\Assert\Assert;

/**
 * What one activity log changed, replayed from the logs of its target; not ACL-scoped (the Logs page right only).
 *
 * @implements ProviderInterface<ActivityLogChangesOutput>
 */
final readonly class GetActivityLogChangesProvider implements ProviderInterface
{
    public function __construct(
        private ActivityLogRepository $repository,
        private ChangeHistoryBuilder $changeHistoryBuilder,
        private TargetPageRepository $pageRepository,
        private ConfigurationUrlGenerator $urlGenerator,
    ) {
    }

    /**
     * @throws ActivityLogNotFoundException when the log does not exist or is not shown by the API
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ActivityLogChangesOutput
    {
        Assert::integer($uriVariables['id']);
        $id = new ActivityLogId($uriVariables['id']);
        $log = $this->repository->find($id);
        if (! $log instanceof ActivityLog) {
            throw new ActivityLogNotFoundException($id->value);
        }

        $page = $this->pageRepository->findPage($log->target);
        // a delete, enable or disable lists nothing: skip reading and replaying the whole history of its target
        $changes = $this->changeHistoryBuilder->canListChanges($log)
            ? $this->changeHistoryBuilder->build($log, $this->repository->findHistory($log))->toArray()
            : [];

        return new ActivityLogChangesOutput(
            id: $id->value,
            date: $log->performedAt,
            action: ActivityLogResourceTransformer::shownAction($log->action),
            target: new ActivityLogChangesTargetOutput(
                id: $log->target->id->value,
                type: $log->target->type,
                configurationUrl: $page instanceof ConfigurationPageEnum ? $this->urlGenerator->generate($page, $log->target->id) : null,
            ),
            changes: array_map(
                static fn (FieldChange $change): ActivityLogFieldChangeOutput => new ActivityLogFieldChangeOutput($change->field, $change->before, $change->after),
                array_values($changes),
            ),
        );
    }
}
