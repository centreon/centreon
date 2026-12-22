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
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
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
        );

        $output = new AiProviderCollectionOutputTransformer()->transform($aiProvider);

        self::assertSame(7, $output->id);
        self::assertSame('Local Ollama', $output->name);
        self::assertSame('openai_compatible', $output->type);
        self::assertSame('http://ollama.internal:11434', $output->endpointUrl);
        self::assertSame('qwen3:8b', $output->defaultModel);
        self::assertSame('qwen3:0.6b', $output->fastModel);
        self::assertSame('For tests', $output->description);
        self::assertTrue($output->isActivated);
    }
}
