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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Domain\Repository\HostGroupHealthRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostGroupHealthResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<HostGroupHealthResource>
 */
final readonly class ListHostGroupHealthProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;

    /**
     * @param TransformerInterface<HostGroupHealth, HostGroupHealthResource> $transformer
     */
    public function __construct(
        private HostGroupHealthRepository $repository,
        #[Autowire(service: HostGroupHealthResourceTransformer::class)]
        private TransformerInterface $transformer,
        private Security $security,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<HostGroupHealthResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];

        $criteria = HostGroupHealthCriteria::forActor($credentialUser->credential->actingUser())
            ->withHostGroupIds($this->hostGroupIds($filters['host_group_id'] ?? null));
        if (($hostLimit = $this->hostLimit($filters['host_limit'] ?? null)) !== null) {
            $criteria = $criteria->withHostLimit($hostLimit);
        }
        if (($ignoreHandledProblems = $this->handleBoolFilter($filters['ignore_handled_problems'] ?? null, 'ignore_handled_problems')) !== null) {
            $criteria = $criteria->withIgnoreHandledProblems($ignoreHandledProblems);
        }

        $groups = array_values($this->repository->find($criteria)->toArray());
        // ids, never names: enough to tell an empty group from one the ACL hides, without logging what the actor may
        // not see
        $this->logger->debug('Host group health: read the host groups the actor may see among the requested ones', [
            'user_id' => $credentialUser->credential->userId->value,
            'requested_host_group_ids' => $criteria->getHostGroupIds(),
            'returned_host_group_ids' => array_map(static fn (HostGroupHealth $group): int => $group->hostGroupId->value, $groups),
        ]);

        return array_map(
            fn (HostGroupHealth $health): HostGroupHealthResource => $this->transformer->transform($health),
            $groups,
        );
    }

    /**
     * @return list<int>
     */
    private function hostGroupIds(mixed $value): array
    {
        $message = sprintf(
            'The "host_group_id[]" parameter must list from 1 to %d host group ids, each a positive integer.',
            HostGroupHealthCriteria::MAX_HOST_GROUPS,
        );

        $ids = [];
        foreach (is_array($value) ? $value : [$value] as $item) {
            if (! is_string($item) || ! ctype_digit($item) || (int) $item <= 0) {
                throw new BadRequestHttpException($message);
            }
            $ids[(int) $item] = (int) $item;
        }

        if ($ids === [] || count($ids) > HostGroupHealthCriteria::MAX_HOST_GROUPS) {
            throw new BadRequestHttpException($message);
        }

        return array_values($ids);
    }

    private function hostLimit(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ! ctype_digit($value) || (int) $value < 1 || (int) $value > HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP) {
            throw new BadRequestHttpException(sprintf(
                'The "host_limit" parameter must be an integer from 1 to %d.',
                HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP,
            ));
        }

        return (int) $value;
    }
}
