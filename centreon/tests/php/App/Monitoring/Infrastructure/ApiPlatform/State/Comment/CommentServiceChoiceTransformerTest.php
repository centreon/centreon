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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentServiceChoiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\CommentServiceChoiceTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommentServiceChoiceTransformerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string|null, string}>
     */
    public static function provideServices(): iterable
    {
        yield 'after its host, by its display name' => ['web-01', 'check_ping', 'Ping', 'web-01 / Ping'];

        yield 'after its host, by its description without display name' => ['web-01', 'ping', null, 'web-01 / ping'];

        yield 'a meta service alone' => ['_Module_Meta', 'meta_3', 'Total traffic', 'Total traffic'];

        yield 'a business activity alone' => ['_Module_BAM_1', 'ba_4', 'Web portal', 'Web portal'];

        // only the meta services and business activities hosts are technical
        yield 'a module host that is neither' => ['_Module_Other', 'svc', 'Check', '_Module_Other / Check'];

        yield 'a host whose name only resembles the meta services one' => ['_Module_Metadata', 'svc', 'Check', '_Module_Metadata / Check'];
    }

    #[DataProvider('provideServices')]
    public function testAServiceIsNamedAsUsersKnowIt(string $hostName, string $description, ?string $displayName, string $expectedName): void
    {
        self::assertEquals(
            new CommentServiceChoiceOutput(12, 34, $expectedName),
            (new CommentServiceChoiceTransformer())->transform(
                new MonitoredResource(new MonitoredResourceId(12, 34), $hostName, $description, pollerId: 1, serviceDisplayName: $displayName),
            ),
        );
    }

    public function testAHostIsNotAService(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CommentServiceChoiceTransformer())->transform(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1));
    }
}
