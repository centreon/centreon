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

namespace Tests\App\AiConfiguration\Application\Command;

use App\AiConfiguration\Application\Command\UpdatableAiProviderFieldEnum;
use App\AiConfiguration\Application\Command\UpdateAiProviderCommand;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderDescription;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Billing;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Currency;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Pricing;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ReasoningModeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\SpendLimit;
use App\AiConfiguration\Domain\Aggregate\AiProvider\TierPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UpdateAiProviderCommandTest extends TestCase
{
    public function testMergingACommandThatSendsEverythingChangesNothingOfIt(): void
    {
        // every parameter differs from the stored provider's value
        $command = $this->command(sentFields: UpdatableAiProviderFieldEnum::cases());

        self::assertEquals($command, $command->mergedOver($this->storedProvider()));
    }

    public function testACommandThatSendsNothingKeepsEveryStoredField(): void
    {
        $stored = $this->storedProvider();

        $merged = $this->command(sentFields: [])->mergedOver($stored);

        self::assertSame($stored->name(), $merged->name);
        self::assertSame($stored->endpointUrl(), $merged->endpointUrl);
        self::assertSame($stored->defaultModel(), $merged->defaultModel);
        self::assertSame($stored->fastModel(), $merged->fastModel);
        self::assertSame($stored->defaultModelReasoning(), $merged->defaultModelReasoning);
        self::assertSame($stored->fastModelReasoning(), $merged->fastModelReasoning);
        self::assertSame($stored->description(), $merged->description);
        self::assertSame($stored->isActivated(), $merged->isActivated);
        self::assertSame($stored->billing(), $merged->billing);
    }

    #[DataProvider('fields')]
    public function testASentFieldReplacesTheStoredValueAndTheOthersKeepIt(UpdatableAiProviderFieldEnum $sent): void
    {
        $stored = $this->storedProvider();

        $merged = $this->command(sentFields: [$sent])->mergedOver($stored);

        $sentValues = $this->command(sentFields: UpdatableAiProviderFieldEnum::cases());
        $expected = [
            'Name' => [$sentValues->name, $stored->name()],
            'EndpointUrl' => [$sentValues->endpointUrl, $stored->endpointUrl()],
            'DefaultModel' => [$sentValues->defaultModel, $stored->defaultModel()],
            'FastModel' => [$sentValues->fastModel, $stored->fastModel()],
            'DefaultModelReasoning' => [$sentValues->defaultModelReasoning, $stored->defaultModelReasoning()],
            'FastModelReasoning' => [$sentValues->fastModelReasoning, $stored->fastModelReasoning()],
            'Description' => [$sentValues->description, $stored->description()],
            'IsActivated' => [$sentValues->isActivated, $stored->isActivated()],
            'Billing' => [$sentValues->billing, $stored->billing()],
        ];
        $actual = [
            'Name' => $merged->name,
            'EndpointUrl' => $merged->endpointUrl,
            'DefaultModel' => $merged->defaultModel,
            'FastModel' => $merged->fastModel,
            'DefaultModelReasoning' => $merged->defaultModelReasoning,
            'FastModelReasoning' => $merged->fastModelReasoning,
            'Description' => $merged->description,
            'IsActivated' => $merged->isActivated,
            'Billing' => $merged->billing,
        ];
        self::assertArrayHasKey($sent->name, $expected);
        foreach ($expected as $name => [$sentValue, $storedValue]) {
            self::assertEquals($name === $sent->name ? $sentValue : $storedValue, $actual[$name], $name);
        }
    }

    /**
     * @return iterable<string, array{UpdatableAiProviderFieldEnum}>
     */
    public static function fields(): iterable
    {
        foreach (UpdatableAiProviderFieldEnum::cases() as $field) {
            yield $field->name => [$field];
        }
    }

    public function testANewTokenOfAFixedEndpointTypeMovesAStaleStoredEndpointToTheOfficialOne(): void
    {
        $stored = $this->storedProvider(AiProviderTypeEnum::Anthropic);

        $merged = $this->command(sentFields: [])->mergedOver($stored);

        self::assertSame('https://api.anthropic.com', $merged->endpointUrl->value);
    }

    public function testNoNewTokenKeepsTheStoredEndpointOfAFixedEndpointType(): void
    {
        $stored = $this->storedProvider(AiProviderTypeEnum::Anthropic);

        $merged = $this->command(sentFields: [], apiToken: null)->mergedOver($stored);

        self::assertSame($stored->endpointUrl(), $merged->endpointUrl);
    }

    public function testANewTokenKeepsTheStoredEndpointOfATypeWithAConfiguredOne(): void
    {
        $stored = $this->storedProvider();

        $merged = $this->command(sentFields: [])->mergedOver($stored);

        self::assertSame($stored->endpointUrl(), $merged->endpointUrl);
    }

    public function testTheSentFieldsMustBeAList(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // what the type says is not enforced at run time: the command checks it
        /** @var list<UpdatableAiProviderFieldEnum> $notAList */
        $notAList = json_decode('{"3":"name"}', true, flags: \JSON_THROW_ON_ERROR);

        $this->command(sentFields: $notAList);
    }

    /**
     * @param list<UpdatableAiProviderFieldEnum> $sentFields
     */
    private function command(array $sentFields, ?ApiToken $apiToken = new ApiToken('sent-token')): UpdateAiProviderCommand
    {
        return new UpdateAiProviderCommand(
            id: new AiProviderId(3),
            name: new AiProviderName('Sent name'),
            endpointUrl: new EndpointUrl('https://sent.example.com'),
            apiToken: $apiToken,
            defaultModel: new ModelName('sent-model'),
            fastModel: new ModelName('sent-fast-model'),
            defaultModelReasoning: ReasoningModeEnum::Default,
            fastModelReasoning: ReasoningModeEnum::Default,
            description: new AiProviderDescription('sent description'),
            isActivated: true,
            updatedBy: 7,
            billing: new Billing(
                new Currency('EUR'),
                new Pricing(new TierPricing(1.0, 2.0), new TierPricing(0.5, 1.0)),
                new SpendLimit(10.0, 100.0),
            ),
            removeApiToken: true,
            sentFields: $sentFields,
        );
    }

    private function storedProvider(AiProviderTypeEnum $type = AiProviderTypeEnum::OpenAiCompatible): AiProvider
    {
        return new AiProvider(
            id: new AiProviderId(3),
            name: new AiProviderName('Stored name'),
            type: $type,
            endpointUrl: new EndpointUrl('https://stored.example.com'),
            apiToken: null,
            defaultModel: new ModelName('stored-model'),
            fastModel: null,
            description: null,
            isActivated: false,
            billing: new Billing(),
            defaultModelReasoning: ReasoningModeEnum::Minimal,
            fastModelReasoning: ReasoningModeEnum::Minimal,
        );
    }
}
