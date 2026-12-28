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
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\Security\Domain\Aggregate\AccessScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigurationParametersTest extends TestCase
{
    public function testItListsTheHostsAndTheTokensOnce(): void
    {
        $token = ['name' => 'token', 'creator_id' => 7];
        $parameters = $this->centreonAgent([
            'tokens' => [$token, ['name' => 'token', 'creator_id' => 8]],
            'hosts' => [$this->host(10, $token), $this->host(11, ['name' => 'other', 'creator_id' => 7])],
        ]);

        self::assertSame([10, 11], array_map(static fn (HostId $id): int => $id->value, $parameters->hostIds()->toArray()));
        self::assertSame([['token', 7], ['token', 8], ['other', 7]], $this->newTokens($parameters));
    }

    public function testATokenIsNewWhereTheStoredParametersDoNotUseIt(): void
    {
        $token = ['name' => 'token', 'creator_id' => 7];
        $other = ['name' => 'other', 'creator_id' => 7];
        $stored = $this->centreonAgent(['tokens' => [$token], 'hosts' => [$this->host(10, $other)]]);

        self::assertSame([], $this->newTokens($stored, $stored));
        self::assertSame([['other', 7]], $this->newTokens($this->centreonAgent(['tokens' => [$token, $other]]), $stored));
        self::assertSame([['token', 7]], $this->newTokens($this->centreonAgent(['tokens' => [$token], 'hosts' => [$this->host(10, $token)]]), $stored));
        self::assertSame([['other', 7]], $this->newTokens($this->centreonAgent(['tokens' => [$token], 'hosts' => [$this->host(11, $other)]]), $stored));

        $host = $this->host(10, $other);
        self::assertSame([], $this->newTokens($this->centreonAgent(['tokens' => [$token], 'hosts' => [[...$host, 'port' => 4318, 'address' => ' 10.0.0.1 ']]]), $stored));
        self::assertSame([['other', 7]], $this->newTokens($this->centreonAgent(['tokens' => [$token], 'hosts' => [[...$host, 'address' => '10.0.0.2']]]), $stored));
    }

    public function testItDropsWhatADisabledConnectionModeDoesNotUse(): void
    {
        $parameters = $this->centreonAgent(['agent_initiated' => false, 'poller_initiated' => true, 'tokens' => [['name' => 'token', 'creator_id' => 7]]]);

        self::assertCount(0, $parameters->newTokens());
    }

    public function testItSplitsTheHostsByScope(): void
    {
        $token = ['name' => 'token', 'creator_id' => 7];
        $allowed = $this->host(10, $token);
        $refused = $this->host(11, $token);
        $withoutHost = [...$this->host(12, $token), 'id' => false];
        $stored = new CmaConfigurationParameters(['poller_initiated' => true, 'hosts' => [$allowed, $refused, $withoutHost]], true);

        $scope = AccessScope::restrictedTo(HostId::class, [new HostId(10)]);
        self::assertSame([$allowed], $stored->hostsWithin($scope));
        self::assertSame([$refused, $withoutHost], $stored->hostsOutOf($scope, [10, 11]));
        self::assertSame([$withoutHost], $stored->hostsOutOf($scope, [10]));
        self::assertSame([], $stored->hostsOutOf(AccessScope::unrestricted(HostId::class), [10, 11]));

        $merged = $this->centreonAgent(['agent_initiated' => false, 'hosts' => [$allowed]])->withStoredHosts([$withoutHost]);
        self::assertSame([$allowed, $withoutHost], $merged->getData()['hosts']);
    }

    public function testItTrimsTheAddressOfAHost(): void
    {
        $parameters = $this->centreonAgent(['agent_initiated' => false, 'hosts' => [[...$this->host(10, ['name' => 'token', 'creator_id' => 7]), 'address' => ' 10.0.0.2 ']]]);

        /** @var list<array{address: string}> $hosts */
        $hosts = $parameters->getData()['hosts'];
        self::assertSame(['10.0.0.2'], array_column($hosts, 'address'));
    }

    public function testItReadsStoredValuesThatAreNoLongerAccepted(): void
    {
        $host = ['id' => false, 'address' => 'not an address', 'port' => 0];
        $centreonAgent = new CmaConfigurationParameters(['agent_initiated' => true, 'poller_initiated' => true, 'port' => 0, 'hosts' => [$host]], true);
        $telegraf = new TelegrafConfigurationParameters(['conf_server_port' => 0, 'conf_certificate' => '/tmp/conf.crt'], true);

        self::assertCount(0, $centreonAgent->hostIds());
        self::assertCount(0, $centreonAgent->newTokens());
        self::assertSame(0, $centreonAgent->getData()['port']);
        self::assertSame([$host], $centreonAgent->getData()['hosts']);
        self::assertSame(0, $telegraf->getData()['conf_server_port']);
        self::assertSame('/tmp/conf.crt', $telegraf->getData()['conf_certificate']);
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

        yield 'relative, with a percent sign' => ['../100%.crt'];

        yield 'system directory, with a percent sign' => ['/tmp/%s.crt'];

        yield 'too long' => ['/' . str_repeat('a', 300) . '.crt'];
    }

    /**
     * @return array<array{string, int}>
     */
    private function newTokens(CmaConfigurationParameters $parameters, ?CmaConfigurationParameters $stored = null): array
    {
        return array_map(
            static fn (AgentTokenReference $reference): array => [$reference->name, $reference->creatorId->value],
            $parameters->newTokens($stored)->toArray(),
        );
    }

    /**
     * @param array{name: string, creator_id: int} $token
     *
     * @return array<string, mixed>
     */
    private function host(int $id, array $token): array
    {
        return ['id' => $id, 'address' => '10.0.0.1', 'port' => 4317, 'poller_ca_certificate' => null, 'token' => $token];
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
