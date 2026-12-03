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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Service;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Response;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Service\ServiceResource;
use PHPUnit\Framework\TestCase;

final class ServiceResourceDuplicateOperationTest extends TestCase
{
    public function testTheIdMustBeAPositiveInteger(): void
    {
        $requirements = $this->duplicateOperation()->getRequirements() ?? [];
        \assert(is_string($requirements['id'] ?? null));
        $pattern = '#^(' . $requirements['id'] . ')$#';

        $routed = [];
        foreach (['1', '42', '0', '007', 'abc', '-1'] as $id) {
            $routed[$id] = preg_match($pattern, $id) === 1;
        }

        self::assertSame(['1' => true, '42' => true, '0' => false, '007' => false, 'abc' => false, '-1' => false], $routed);
    }

    public function testTheDuplicateDocumentsItsResponses(): void
    {
        $openApi = $this->duplicateOperation()->getOpenapi();
        \assert($openApi instanceof OpenApiOperation);

        self::assertSame('Duplicate a service', $openApi->getSummary());
        self::assertSame(
            'Duplicates a single service on its host. The copy takes the source name with the first free "_<n>" '
                . 'suffix among the services of that host. Unitary, not a bulk operation.',
            $openApi->getDescription(),
        );
        self::assertSame(
            [
                204 => 'Service duplicated',
                403 => 'You are not allowed to duplicate services, or the license no longer allows the service template',
                404 => 'Service not found',
                409 => 'Every generated name is already used by a service on the host',
                422 => 'The generated service name would exceed the maximum length',
                502 => 'The vault could not be reached',
            ],
            array_map(
                static fn (mixed $response): ?string => $response instanceof Response ? $response->getDescription() : null,
                $openApi->getResponses() ?? [],
            ),
        );
    }

    private function duplicateOperation(): Post
    {
        $attributes = (new \ReflectionClass(ServiceResource::class))->getAttributes(ApiResource::class);
        self::assertCount(1, $attributes);

        foreach ($attributes[0]->newInstance()->getOperations() ?? [] as $operation) {
            if ($operation instanceof Post && $operation->getUriTemplate() === '/configuration/services/{id}/_duplicate') {
                return $operation;
            }
        }

        self::fail('The POST /configuration/services/{id}/_duplicate operation was not found on ServiceResource.');
    }
}
