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

namespace App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime;

use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredGroups;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredResources;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The targets of a downtime are hosts and services given one by one, and the host groups, service groups and
 * pollers whose resources it applies to: at least one of them.
 *
 * Its dates are read with their offset only (2026-12-13T14:00:00+01:00): a date without one would be read in the
 * time zone of the server. Whether the window ends in the future is checked by the handler, against its clock.
 */
final readonly class ScheduleDowntimesInput
{
    public const MAX_RESOURCES = 500;
    public const MAX_GROUPS = 100;

    /** DowntimeWindow::END_LIMIT as a date the comparison constraints take. */
    public const END_LIMIT = '2100-01-01T00:00:00+00:00';

    /** The first moment a downtime may start at, as DowntimeWindow asserts it. */
    public const START_LIMIT = '1970-01-01T00:00:00+00:00';

    /**
     * @param list<DowntimeTargetInput> $resources
     * @param list<int> $hostGroupIds
     * @param list<int> $serviceGroupIds
     * @param list<int> $pollerIds
     * @param int|null $duration in seconds, for a flexible downtime only: a fixed one lasts its whole window
     * @param bool $withServices whether the downtime of a host also applies to each of its services the user may see
     */
    public function __construct(
        // Assert\Valid cannot be nested in Sequentially, so it runs alongside: AccessibleMonitoredResources skips its
        // lookup when a target's ids are invalid, leaving those violations to Valid.
        #[Assert\Valid]
        #[Assert\Sequentially([
            new Assert\Count(max: self::MAX_RESOURCES),
            new AccessibleMonitoredResources(),
        ])]
        public array $resources = [],

        #[Assert\Sequentially([
            new Assert\Count(max: self::MAX_GROUPS),
            new Assert\All([new Assert\Sequentially([new Assert\Type('int'), new Assert\Positive()])]),
            new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::HostGroup),
        ])]
        public array $hostGroupIds = [],

        #[Assert\Sequentially([
            new Assert\Count(max: self::MAX_GROUPS),
            new Assert\All([new Assert\Sequentially([new Assert\Type('int'), new Assert\Positive()])]),
            new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::ServiceGroup),
        ])]
        public array $serviceGroupIds = [],

        #[Assert\Sequentially([
            new Assert\Count(max: self::MAX_GROUPS),
            new Assert\All([new Assert\Sequentially([new Assert\Type('int'), new Assert\Positive()])]),
            new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::Poller),
        ])]
        public array $pollerIds = [],

        #[Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\GreaterThanOrEqual(self::START_LIMIT, message: 'The start time cannot be before 1970.'),
        ])]
        #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM])]
        public ?\DateTimeImmutable $startTime = null,

        #[Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\GreaterThan(propertyPath: 'startTime', message: 'The end time must be after the start time.'),
            new Assert\LessThan(self::END_LIMIT, message: 'The end time must be before the year 2100.'),
        ])]
        #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM])]
        public ?\DateTimeImmutable $endTime = null,

        public bool $fixed = true,

        public ?int $duration = null,

        public bool $withServices = false,

        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: CommentText::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(
                pattern: CommentText::CONTROL_CHARACTERS_PATTERN,
                message: 'The comment must hold on one line, without control characters.',
                match: false,
            ),
        ])]
        public string $comment = '',
    ) {
    }

    #[Assert\Callback]
    public function validateTargets(ExecutionContextInterface $context): void
    {
        if ($this->resources === [] && $this->hostGroupIds === [] && $this->serviceGroupIds === [] && $this->pollerIds === []) {
            $context->buildViolation('Choose at least one host, service, host group, service group or poller.')
                ->atPath('resources')
                ->addViolation();
        }
    }

    /**
     * Mirrors DowntimeWindow: a flexible downtime lasts a positive duration that fits in its window.
     */
    #[Assert\Callback]
    public function validateDuration(ExecutionContextInterface $context): void
    {
        if ($this->fixed) {
            return;
        }

        if ($this->duration === null) {
            $context->buildViolation('A flexible downtime needs a duration.')->atPath('duration')->addViolation();

            return;
        }

        if ($this->duration < 1) {
            $context->buildViolation('The duration must be a positive number of seconds.')->atPath('duration')->addViolation();

            return;
        }

        if ($this->startTime instanceof \DateTimeImmutable && $this->endTime instanceof \DateTimeImmutable
            && $this->duration > $this->endTime->getTimestamp() - $this->startTime->getTimestamp()
        ) {
            $context->buildViolation('A flexible downtime cannot last longer than its window.')->atPath('duration')->addViolation();
        }
    }
}
