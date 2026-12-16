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

namespace App\AiConfiguration\Infrastructure\ApiPlatform\AiProvider;

use App\AiConfiguration\Application\Command\UpdatableAiProviderFieldEnum;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;

/**
 * The fields of an AI provider a PATCH body sends. The resource handed to the processor is the stored
 * provider with the body merged over it, so it cannot tell a field left out from a field sent.
 */
final readonly class SentAiProviderFields
{
    // the seven billing properties are one group: sending any of them sends the whole billing
    private const FIELDS_BY_PROPERTY = [
        'name' => UpdatableAiProviderFieldEnum::Name,
        'endpointUrl' => UpdatableAiProviderFieldEnum::EndpointUrl,
        'defaultModel' => UpdatableAiProviderFieldEnum::DefaultModel,
        'fastModel' => UpdatableAiProviderFieldEnum::FastModel,
        'defaultModelReasoning' => UpdatableAiProviderFieldEnum::DefaultModelReasoning,
        'fastModelReasoning' => UpdatableAiProviderFieldEnum::FastModelReasoning,
        'description' => UpdatableAiProviderFieldEnum::Description,
        'isActivated' => UpdatableAiProviderFieldEnum::IsActivated,
        'currency' => UpdatableAiProviderFieldEnum::Billing,
        'priceDefaultInput' => UpdatableAiProviderFieldEnum::Billing,
        'priceDefaultOutput' => UpdatableAiProviderFieldEnum::Billing,
        'priceFastInput' => UpdatableAiProviderFieldEnum::Billing,
        'priceFastOutput' => UpdatableAiProviderFieldEnum::Billing,
        'limitDaily' => UpdatableAiProviderFieldEnum::Billing,
        'limitMonthly' => UpdatableAiProviderFieldEnum::Billing,
    ];

    /**
     * @return array<string, UpdatableAiProviderFieldEnum> the field each property of the resource stands for
     */
    public static function fieldsByProperty(): array
    {
        return self::FIELDS_BY_PROPERTY;
    }

    /**
     * @return Collection<UpdatableAiProviderFieldEnum>
     */
    public static function fromPayload(RequestPayload $payload): Collection
    {
        // a key counts as sent when the deserializer maps it onto a property: snake_case or camelCase,
        // and the odd spellings it also accepts, such as is_Activated or endpoint__url
        $nameConverter = new CamelCaseToSnakeCaseNameConverter();
        $sentProperties = array_map($nameConverter->denormalize(...), $payload->keys());
        $fields = [];
        foreach (self::FIELDS_BY_PROPERTY as $property => $field) {
            if (\in_array($property, $sentProperties, true) && ! \in_array($field, $fields, true)) {
                $fields[] = $field;
            }
        }

        return new Collection($fields, UpdatableAiProviderFieldEnum::class);
    }
}
