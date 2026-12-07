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
