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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Security\Domain\Security\ApiAccessPermissionEnum;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Every downtime operation is a realtime one: an operation added without the realtime gate would let an API token
 * lacking the "Reach API Realtime" right through.
 */
final class DowntimeResourceTest extends KernelTestCase
{
    public function testEveryOperationRequiresTheRealtimeRightBeforeAnythingElse(): void
    {
        $factory = self::getContainer()->get('api_platform.metadata.resource.metadata_collection_factory');
        self::assertInstanceOf(ResourceMetadataCollectionFactoryInterface::class, $factory);

        $gate = 'is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and ';
        $operations = [];
        foreach ($factory->create(DowntimeResource::class) as $resource) {
            foreach ($resource->getOperations() ?? [] as $name => $operation) {
                $operations[] = $operation->getMethod() . ' ' . $operation->getUriTemplate();
                // ANDed first, so that no alternative of the rest of the expression can skip it
                $security = (string) preg_replace('/\s+/', ' ', trim((string) $operation->getSecurity()));
                self::assertStringStartsWith($gate, $security, "{$name} must check the realtime right first");
            }
        }

        sort($operations);
        self::assertSame(
            [
                'DELETE /monitoring/downtimes/{id}',
                'GET /monitoring/downtimes',
                'GET /monitoring/downtimes/host-groups',
                'GET /monitoring/downtimes/hosts',
                'GET /monitoring/downtimes/pollers',
                'GET /monitoring/downtimes/service-groups',
                'GET /monitoring/downtimes/services',
                'GET /monitoring/downtimes/{id}',
                'POST /monitoring/downtimes',
            ],
            $operations,
        );
    }
}
