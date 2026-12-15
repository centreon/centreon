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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\PatchGraphCurveInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<PatchGraphCurveInput, GraphCurveResource>
 */
final readonly class PatchGraphCurveProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private GraphCurveCommandFactory $commandFactory,
        private GraphCurveResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): GraphCurveResource
    {
        Assert::isInstanceOf($data, PatchGraphCurveInput::class);
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $request = $context['request'] ?? null;
        Assert::isInstanceOf($request, Request::class);

        $curve = $this->commandBus->execute($this->commandFactory->patch(
            id: new GraphCurveId($uriVariables['id']),
            actor: $credentialUser->credential->actingUser(),
            input: $data,
            payload: RequestPayload::fromRequest($request),
        ));
        Assert::isInstanceOf($curve, GraphCurve::class);

        return $this->resourceBuilder->build($curve);
    }
}
