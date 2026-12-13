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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Monitoring\Domain\Exception\DowntimeNotFoundException;
use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Repository\DowntimeRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Infrastructure\TransformerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Also loads the downtime a cancel targets, so that its voter decides on the kind of resource it is on.
 *
 * @implements ProviderInterface<DowntimeResource>
 */
final readonly class GetDowntimeProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<DowntimeAt, DowntimeResource> $transformer
     */
    public function __construct(
        #[Autowire(service: DowntimeResourceTransformer::class)]
        private TransformerInterface $transformer,
        private DowntimeRepository $repository,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): DowntimeResource
    {
        Assert::integer($uriVariables['id'] ?? null);
        $id = new DowntimeId($uriVariables['id']);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $downtime = $this->repository->findOne($id, $credentialUser->credential->actingUser());
        if (! $downtime instanceof Downtime) {
            throw new DowntimeNotFoundException($id);
        }

        return $this->transformer->transform(new DowntimeAt($downtime, $this->clock->now()));
    }
}
