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

namespace Tests\App\AiAssistance\Infrastructure\ApiPlatform\State;

use ApiPlatform\Metadata\Get;
use App\AiAssistance\Infrastructure\ApiPlatform\Resource\AiAvailabilityResource;
use App\AiAssistance\Infrastructure\ApiPlatform\State\GetAiAvailabilityProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Billing;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Currency;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Pricing;
use App\AiConfiguration\Domain\Aggregate\AiProvider\SpendLimit;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\TierPricing;
use App\AiConfiguration\Domain\Usage\BudgetStatusChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderUsageRepository;

final class GetAiAvailabilityProviderEndpointTest extends TestCase
{
    /**
     * @return iterable<string, array{AiProviderTypeEnum, string}>
     */
    public static function provideRefusedEndpoints(): iterable
    {
        yield 'a link-local address' => [AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254'];

        yield 'a Bedrock endpoint that is not Mantle' => [AiProviderTypeEnum::Bedrock, 'https://llm.example.org'];
    }

    #[DataProvider('provideRefusedEndpoints')]
    public function testAnEndpointTheRulesNowRefuseIsReportedUnavailable(AiProviderTypeEnum $type, string $endpoint): void
    {
        $resource = $this->provide($type, $endpoint);

        self::assertFalse($resource->isAvailable);
        self::assertSame('no_provider', $resource->reason);
    }

    public function testARefusedEndpointIsReportedBeforeAnExhaustedBudget(): void
    {
        $resource = $this->provide(AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254', exhaustedBudget: true);

        self::assertFalse($resource->isAvailable);
        self::assertSame('no_provider', $resource->reason);
    }

    public function testAnExhaustedBudgetIsReportedForAnUsableEndpoint(): void
    {
        $resource = $this->provide(AiProviderTypeEnum::OpenAiCompatible, 'http://10.0.0.12:8000', exhaustedBudget: true);

        self::assertFalse($resource->isAvailable);
        self::assertSame('budget_exhausted', $resource->reason);
    }

    /**
     * @return iterable<string, array{AiProviderTypeEnum, string}>
     */
    public static function provideUsableEndpoints(): iterable
    {
        yield 'a local network endpoint' => [AiProviderTypeEnum::OpenAiCompatible, 'http://10.0.0.12:8000'];

        yield 'a fixed-endpoint type, whatever is stored' => [AiProviderTypeEnum::Anthropic, 'http://169.254.169.254'];
    }

    #[DataProvider('provideUsableEndpoints')]
    public function testAnEndpointTheRulesAcceptIsAvailable(AiProviderTypeEnum $type, string $endpoint): void
    {
        $resource = $this->provide($type, $endpoint);

        self::assertTrue($resource->isAvailable);
        self::assertNull($resource->reason);
    }

    private function provide(AiProviderTypeEnum $type, string $endpoint, bool $exhaustedBudget = false): AiAvailabilityResource
    {
        $clock = new MockClock();
        $repository = new FakeAiProviderRepository();
        $repository->add(new AiProvider(
            id: null,
            name: new AiProviderName('Stored'),
            type: $type,
            endpointUrl: new EndpointUrl($endpoint),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: true,
            billing: $exhaustedBudget
                ? new Billing(
                    currency: new Currency('USD'),
                    pricing: new Pricing(new TierPricing(3.0, 15.0)),
                    limit: new SpendLimit(daily: 10.0),
                )
                : new Billing(),
        ));
        $provider = new GetAiAvailabilityProvider(
            $repository,
            new BudgetStatusChecker(
                new FakeAiProviderUsageRepository(
                    $exhaustedBudget ? [FakeAiProviderUsageRepository::spend(1, 'USD', 20.0, $clock->now()->getTimestamp())] : [],
                ),
                $clock,
            ),
        );

        return $provider->provide(new Get());
    }
}
