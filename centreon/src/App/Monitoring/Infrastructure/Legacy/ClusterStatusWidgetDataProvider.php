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

namespace App\Monitoring\Infrastructure\Legacy;

use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Domain\Repository\HostGroupHealthRepository;
use App\Monitoring\Domain\Security\HostGroupHealthPermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostGroupHealthResource;
use App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth\HostGroupHealthResourceTransformer;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\CredentialNotFoundException;
use App\Security\Domain\Repository\CredentialRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Core\Application\Common\UseCase\ErrorResponse;
use Core\Application\Common\UseCase\ForbiddenResponse;
use Core\Dashboard\Application\Repository\WidgetDataProviderInterface;
use Core\Dashboard\Domain\Model\DashboardPanel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Serves the cluster status widget of a public playlist page, which the IT Edition module reads through the
 * providers of the legacy container: the health of the host groups the panel is set up with, as the publisher of
 * the playlist may see it. It returns the `member` list of GET /api/monitoring/host_groups/health without its
 * JSON-LD keys.
 */
final readonly class ClusterStatusWidgetDataProvider implements WidgetDataProviderInterface
{
    public const WIDGET_NAME = 'centreon-widget-clusterstatus';
    private const HOST_GROUP_RESOURCE_TYPE = 'host-group';
    private const REFUSAL_MESSAGE = 'Not allowed';

    /**
     * The default of the widget option, in its properties.json.
     */
    private const DEFAULT_IGNORE_HANDLED_PROBLEMS = true;

    /**
     * @param TransformerInterface<HostGroupHealth, HostGroupHealthResource> $transformer
     */
    public function __construct(
        private HostGroupHealthRepository $repository,
        #[Autowire(service: HostGroupHealthResourceTransformer::class)]
        private TransformerInterface $transformer,
        private CredentialRepository $credentials,
        #[Autowire(service: 'serializer')]
        private NormalizerInterface $normalizer,
        private LoggerInterface $logger,
    ) {
    }

    public function isValidFor(string $widgetName): bool
    {
        return $widgetName === self::WIDGET_NAME;
    }

    /**
     * @return array{member: list<mixed>}|ForbiddenResponse|ErrorResponse
     */
    public function getData(DashboardPanel $panel, ContactInterface $user): array|ForbiddenResponse|ErrorResponse
    {
        try {
            $credential = $this->credentials->getById(new UserId($user->getId()));
        } catch (CredentialNotFoundException) {
            return $this->refuse($panel, $user, 'The publisher no longer exists');
        }
        if (! $credential->active) {
            return $this->refuse($panel, $user, 'The publisher is disabled');
        }
        if (! $credential->isPermissionGranted(new Permission(HostGroupHealthPermissionEnum::CanRead->value))) {
            return $this->refuse($panel, $user, 'The publisher is not allowed to read the health of host groups');
        }

        $settings = $panel->getWidgetSettings();
        $hostGroupIds = $this->hostGroupIds($settings);
        if ($hostGroupIds === []) {
            $this->logger->error('Cluster status widget: the panel selects no usable host group', [
                'user_id' => $user->getId(),
                'panel_id' => $panel->getId(),
                'widget' => $panel->getWidgetType(),
            ]);

            return new ErrorResponse('No host group selected');
        }

        $criteria = HostGroupHealthCriteria::forActor($credential->actingUser())
            ->withHostGroupIds($hostGroupIds)
            ->withIgnoreHandledProblems($this->ignoresHandledProblems($settings));

        $groups = array_values($this->repository->find($criteria)->toArray());
        // ids, never names: enough to tell an empty group from one the ACL hides, without logging what the actor may
        // not see
        $this->logger->debug('Host group health: read the host groups the publisher may see among the selected ones', [
            'user_id' => $credential->userId->value,
            'panel_id' => $panel->getId(),
            'requested_host_group_ids' => $hostGroupIds,
            'returned_host_group_ids' => array_map(static fn (HostGroupHealth $group): int => $group->hostGroupId->value, $groups),
        ]);
        $resources = array_map($this->transformer->transform(...), $groups);

        /** @var list<mixed> $member */
        $member = $this->normalizer->normalize($resources, 'json');

        return ['member' => $member];
    }

    /**
     * The reason goes to the log only: the viewer of a public page is anonymous, and need not learn the state of the
     * publisher's account. At error level, as the production log keeps nothing below it unless a request fails.
     */
    private function refuse(DashboardPanel $panel, ContactInterface $user, string $reason): ForbiddenResponse
    {
        $this->logger->error('Cluster status widget: the publisher is refused', [
            'reason' => $reason,
            'user_id' => $user->getId(),
            'panel_id' => $panel->getId(),
            'widget' => $panel->getWidgetType(),
        ]);

        return new ForbiddenResponse(self::REFUSAL_MESSAGE);
    }

    /**
     * The host groups the panel is set up with, in their order, without duplicates, as the widget reads them: a
     * regex selection names no host group, and only the first ones the endpoint accepts are read.
     *
     * @param array<mixed> $settings
     *
     * @return list<int>
     */
    private function hostGroupIds(array $settings): array
    {
        $ids = [];
        $data = is_array($settings['data'] ?? null) ? $settings['data'] : [];
        foreach (is_array($data['resources'] ?? null) ? $data['resources'] : [] as $selection) {
            if (! is_array($selection)) {
                continue;
            }
            if (($selection['resourceType'] ?? null) !== self::HOST_GROUP_RESOURCE_TYPE) {
                continue;
            }
            foreach (is_array($selection['resources'] ?? null) ? $selection['resources'] : [] as $resource) {
                $id = is_array($resource) ? filter_var($resource['id'] ?? null, FILTER_VALIDATE_INT) : false;
                if (is_int($id) && $id > 0) {
                    $ids[$id] = $id;
                }
            }
        }

        return array_slice(array_values($ids), 0, HostGroupHealthCriteria::MAX_HOST_GROUPS);
    }

    /**
     * @param array<mixed> $settings
     */
    private function ignoresHandledProblems(array $settings): bool
    {
        $options = is_array($settings['options'] ?? null) ? $settings['options'] : [];

        return is_bool($options['ignoreHandledProblems'] ?? null)
            ? $options['ignoreHandledProblems']
            : self::DEFAULT_IGNORE_HANDLED_PROBLEMS;
    }
}
