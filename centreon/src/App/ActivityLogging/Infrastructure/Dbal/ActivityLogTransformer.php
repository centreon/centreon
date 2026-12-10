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

namespace App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type LogWithDetailsTypeAlias from DbalActivityLogRepository
 *
 * @implements TransformerInterface<LogWithDetailsTypeAlias, ActivityLog>
 */
final readonly class ActivityLogTransformer implements TransformerInterface
{
    public function __construct(
        private StoredNameDecoder $nameDecoder,
    ) {
    }

    /**
     * @param LogWithDetailsTypeAlias $from
     *
     * @throws \RuntimeException
     */
    public function transform(mixed $from): ActivityLog
    {
        $row = $from['row'];
        $targetType = DbalActivityLogRepository::STORED_TARGET_TYPES[$row['object_type']] ?? null;
        if ($targetType === null) {
            throw new \RuntimeException(sprintf('There is no "%s" associated to "%s", try to updated %s::STORED_TARGET_TYPES.', TargetTypeEnum::class, $row['object_type'], DbalActivityLogRepository::class));
        }

        $action = array_flip(DbalActivityLogRepository::ACTION_VALUE_MAP)[$row['action_type']] ?? null;
        if ($action === null) {
            throw new \RuntimeException(sprintf('There is no "%s" associated to "%s", try to updated %s::ACTION_VALUE_MAP.', ActionEnum::class, $row['action_type'], DbalActivityLogRepository::class));
        }

        // a change made by the system is stored without a contact, as NULL or 0 depending on the writer
        $contactId = (int) $row['log_contact_id'];

        return new ActivityLog(
            id: new ActivityLogId($row['action_log_id']),
            action: ActionEnum::from($action),
            actor: $contactId > 0 ? new Actor(id: new ActorId($contactId)) : null,
            target: new Target(
                id: new TargetId($row['object_id']),
                name: new TargetName($this->nameDecoder->decode($row['object_name'])),
                type: $targetType,
            ),
            performedAt: (new \DateTimeImmutable('@' . $row['action_log_date']))->setTimezone(new \DateTimeZone(date_default_timezone_get())),
            details: $from['details'],
        );
    }
}
