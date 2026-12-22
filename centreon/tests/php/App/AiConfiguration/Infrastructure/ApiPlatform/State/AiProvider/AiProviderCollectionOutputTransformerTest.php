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

namespace Tests\App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider;

use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderDescription;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\Billing;
use App\AiConfiguration\Domain\Model\AiProvider\Currency;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\Pricing;
use App\AiConfiguration\Domain\Model\AiProvider\ReasoningModeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\SpendLimit;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\TierPricing;
use App\AiConfiguration\Domain\Usage\UsageSummary;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\AiProviderCollectionOutputTransformer;
use PHPUnit\Framework\TestCase;

final class AiProviderCollectionOutputTransformerTest extends TestCase
{
    public function testAProviderOfTheListing(): void
    {
        $aiProvider = new AiProvider(
            id: new AiProviderId(7),
            name: new AiProviderName('Local Ollama'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://ollama.internal:11434'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('qwen3:8b'),
            fastModel: new ModelName('qwen3:0.6b'),
            description: new AiProviderDescription('For tests'),
            isActivated: true,
            billing: new Billing(new Currency('EUR'), new Pricing(new TierPricing(3.0, 15.0)), new SpendLimit(10.0, 200.0)),
            defaultModelReasoning: ReasoningModeEnum::Default,
            fastModelReasoning: ReasoningModeEnum::Minimal,
        );

        $output = new AiProviderCollectionOutputTransformer()->transformWithUsage($aiProvider, new UsageSummary(1.5, 42.0));

        self::assertSame(7, $output->id);
        self::assertSame('Local Ollama', $output->name);
        self::assertSame('openai_compatible', $output->type);
        self::assertSame('http://ollama.internal:11434', $output->endpointUrl);
        self::assertSame('qwen3:8b', $output->defaultModel);
        self::assertSame('qwen3:0.6b', $output->fastModel);
        self::assertSame('For tests', $output->description);
        self::assertTrue($output->isActivated);
        self::assertSame('EUR', $output->currency);
        self::assertSame(10.0, $output->limitDaily);
        self::assertSame(200.0, $output->limitMonthly);
        self::assertSame(1.5, $output->usedDaily);
        self::assertSame(42.0, $output->usedMonthly);
        self::assertSame('default', $output->defaultModelReasoning);
        self::assertSame('minimal', $output->fastModelReasoning);
    }
}
