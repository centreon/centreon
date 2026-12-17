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

namespace Tests\App\AiConfiguration\Infrastructure\ApiPlatform;

use App\AiConfiguration\Application\Command\UpdatableAiProviderFieldEnum;
use App\AiConfiguration\Infrastructure\ApiPlatform\AiProvider\SentAiProviderFields;
use App\AiConfiguration\Infrastructure\ApiPlatform\Resource\AiProvider\AiProviderResource;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;

final class SentAiProviderFieldsTest extends TestCase
{
    /**
     * @param array<string, mixed> $body
     * @param list<UpdatableAiProviderFieldEnum> $expected
     */
    #[DataProvider('bodies')]
    public function testOnlyTheKeysOfTheBodyAreSent(array $body, array $expected): void
    {
        $payload = RequestPayload::fromRequest(new Request(content: json_encode($body, \JSON_THROW_ON_ERROR)));

        self::assertSame($expected, SentAiProviderFields::fromPayload($payload)->toArray());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<UpdatableAiProviderFieldEnum>}>
     */
    public static function bodies(): iterable
    {
        yield 'only the name' => [['name' => 'x'], [UpdatableAiProviderFieldEnum::Name]];

        yield 'only the activation' => [['is_activated' => false], [UpdatableAiProviderFieldEnum::IsActivated]];

        yield 'a key sent as null is sent' => [['description' => null], [UpdatableAiProviderFieldEnum::Description]];

        yield 'nothing' => [[], []];

        yield 'the type and the token are not fields' => [['type' => 'anthropic', 'api_token' => 't', 'remove_api_token' => true, 'has_api_token' => true], []];

        yield 'one billing key sends the billing' => [['limit_daily' => 5.0], [UpdatableAiProviderFieldEnum::Billing]];

        yield 'all the billing keys send it once' => [
            [
                'currency' => 'EUR',
                'price_default_input' => 1.0,
                'price_default_output' => 1.0,
                'price_fast_input' => 1.0,
                'price_fast_output' => 1.0,
                'limit_daily' => 1.0,
                'limit_monthly' => 1.0,
            ],
            [UpdatableAiProviderFieldEnum::Billing],
        ];

        yield 'camelCase keys are sent too' => [
            ['endpointUrl' => 'https://x.example.com', 'apiToken' => 't', 'isActivated' => true, 'defaultModelReasoning' => 'default'],
            [
                UpdatableAiProviderFieldEnum::EndpointUrl,
                UpdatableAiProviderFieldEnum::DefaultModelReasoning,
                UpdatableAiProviderFieldEnum::IsActivated,
            ],
        ];

        yield 'a mixed spelling the deserializer reads is sent' => [
            ['is_Activated' => true, 'endpoint__url' => 'https://x.example.com', 'Name' => 'x', 'price_Default_input' => 1.0],
            [
                UpdatableAiProviderFieldEnum::Name,
                UpdatableAiProviderFieldEnum::EndpointUrl,
                UpdatableAiProviderFieldEnum::IsActivated,
                UpdatableAiProviderFieldEnum::Billing,
            ],
        ];

        yield 'a key that is no property is not sent' => [['name_' => 'x', 'nameX' => 'y', 'is-activated' => true], []];

        yield 'a camelCase billing key sends the billing' => [['priceDefaultInput' => 1.0], [UpdatableAiProviderFieldEnum::Billing]];

        yield 'both spellings send the field once' => [
            ['endpointUrl' => 'https://x.example.com', 'endpoint_url' => 'https://y.example.com'],
            [UpdatableAiProviderFieldEnum::EndpointUrl],
        ];

        yield 'the models and endpoint' => [
            ['endpoint_url' => 'https://x.example.com', 'default_model' => 'a', 'fast_model' => 'b', 'default_model_reasoning' => 'default', 'fast_model_reasoning' => 'default'],
            [
                UpdatableAiProviderFieldEnum::EndpointUrl,
                UpdatableAiProviderFieldEnum::DefaultModel,
                UpdatableAiProviderFieldEnum::FastModel,
                UpdatableAiProviderFieldEnum::DefaultModelReasoning,
                UpdatableAiProviderFieldEnum::FastModelReasoning,
            ],
        ];
    }

    public function testEveryWritableFieldOfTheResourceIsMapped(): void
    {
        $skipped = ['id', 'type', 'apiToken', 'hasApiToken', 'removeApiToken'];
        $properties = array_map(
            static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            (new \ReflectionClass(AiProviderResource::class))->getConstructor()?->getParameters() ?? [],
        );

        foreach (array_diff($properties, $skipped) as $property) {
            self::assertArrayHasKey(
                $property,
                SentAiProviderFields::fieldsByProperty(),
                "The field {$property} of the resource is not mapped: a PATCH sending it would be ignored.",
            );
        }
    }

    public function testEveryUpdatableFieldIsMappedAndNothingElse(): void
    {
        $mapped = SentAiProviderFields::fieldsByProperty();

        foreach (UpdatableAiProviderFieldEnum::cases() as $field) {
            self::assertContains($field, $mapped, "No body key sends {$field->name}.");
        }
        self::assertEqualsCanonicalizing(
            UpdatableAiProviderFieldEnum::cases(),
            array_values(array_unique($mapped, \SORT_REGULAR)),
        );
    }

    public function testTheValuesOfTheMappedFieldsCoverEveryCase(): void
    {
        $nameConverter = new CamelCaseToSnakeCaseNameConverter();
        $values = [];
        $billingKeys = [];
        foreach (SentAiProviderFields::fieldsByProperty() as $property => $field) {
            if ($field === UpdatableAiProviderFieldEnum::Billing) {
                $billingKeys[] = $nameConverter->normalize($property);

                continue; // one field for the billing keys, named after none of them
            }
            $values[] = $nameConverter->normalize($property);
        }

        self::assertNotEmpty($billingKeys, 'No body key sends the billing.');
        $expected = array_map(
            static fn (UpdatableAiProviderFieldEnum $field): string => $field->value,
            array_filter(
                UpdatableAiProviderFieldEnum::cases(),
                static fn (UpdatableAiProviderFieldEnum $field): bool => $field !== UpdatableAiProviderFieldEnum::Billing,
            ),
        );
        self::assertEqualsCanonicalizing($expected, $values);
    }

    public function testEveryFieldIsNamedAfterTheBodyKeyItStandsFor(): void
    {
        $nameConverter = new CamelCaseToSnakeCaseNameConverter();

        foreach (SentAiProviderFields::fieldsByProperty() as $property => $field) {
            if ($field === UpdatableAiProviderFieldEnum::Billing) {
                continue; // one field for the seven billing keys
            }

            self::assertSame($nameConverter->normalize($property), $field->value);
        }
    }
}
