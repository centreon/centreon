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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigurationParametersTest extends TestCase
{
    public function testItListsTheHostsAndTheTokensOnce(): void
    {
        $token = ['name' => 'token', 'creator_id' => 7];
        $host = ['address' => '10.0.0.1', 'port' => 4317, 'poller_ca_certificate' => null];
        $parameters = $this->centreonAgent([
            'tokens' => [$token, ['name' => 'token', 'creator_id' => 8]],
            'hosts' => [['id' => 10, 'token' => $token, ...$host], ['id' => 11, 'token' => ['name' => 'other', 'creator_id' => 7], ...$host]],
        ]);

        self::assertSame([10, 11], array_map(static fn (HostId $id): int => $id->value, $parameters->hostIds()->toArray()));
        self::assertSame(
            [['token', 7], ['token', 8], ['other', 7]],
            array_map(static fn (AgentTokenReference $reference): array => [$reference->name, $reference->creatorId->value], $parameters->tokens()->toArray()),
        );
    }

    public function testItDropsWhatADisabledConnectionModeDoesNotUse(): void
    {
        $parameters = $this->centreonAgent(['agent_initiated' => false, 'poller_initiated' => true, 'tokens' => [['name' => 'token', 'creator_id' => 7]]]);

        self::assertCount(0, $parameters->tokens());
    }

    public function testItNormalizesACertificatePath(): void
    {
        self::assertSame('/etc/pki/server.crt', AbstractConfigurationParameters::normalizeCertificatePath('server.crt', 'certificate'));
        self::assertSame('/opt/server.crt', AbstractConfigurationParameters::normalizeCertificatePath('/opt/server.crt', 'certificate'));
        self::assertNull(AbstractConfigurationParameters::normalizeCertificatePath('', 'certificate'));
    }

    #[DataProvider('refusedPaths')]
    public function testItRefusesACertificatePath(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AbstractConfigurationParameters::normalizeCertificatePath($path, 'certificate');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPaths(): iterable
    {
        yield 'relative' => ['./server.crt'];

        yield 'parent' => ['../server.crt'];

        yield 'double slash' => ['/opt//server.crt'];

        yield 'system directory' => ['/tmp/server.crt'];

        yield 'too long' => ['/' . str_repeat('a', 300) . '.crt'];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function centreonAgent(array $parameters): CmaConfigurationParameters
    {
        return new CmaConfigurationParameters([
            'agent_initiated' => true,
            'poller_initiated' => true,
            'port' => 4317,
            'otel_public_certificate' => null,
            'otel_ca_certificate' => null,
            'otel_private_key' => null,
            'tokens' => [],
            'hosts' => [],
            ...$parameters,
        ]);
    }
}
