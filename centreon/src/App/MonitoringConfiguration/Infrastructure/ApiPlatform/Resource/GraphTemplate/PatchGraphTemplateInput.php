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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate;

use ApiPlatform\Metadata\ApiProperty;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the setting untouched, a key sent as null clears it where it can be
 * cleared. The properties that cannot be null carry {@see NotNullWhenProvided}, since this DTO reads both cases as
 * null (see {@see RequestPayload}).
 *
 * The rules that depend on the stored template live in the command handler: the uniqueness of the name and the
 * default template that cannot stop being the default by itself.
 *
 * Do not add an `id` property here: it would flip a missing-template 404 into a 422 via InvalidReferenceExceptionListener.
 */
final readonly class PatchGraphTemplateInput
{
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: GraphTemplateName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: GraphTemplateName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateGraphTemplateInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $name = null,

        #[NotNullWhenProvided]
        public ?GraphTemplateBaseEnum $base = null,

        #[ApiProperty(description: 'Null removes the bound')]
        #[Assert\Range(min: -CreateGraphTemplateInput::MINIMUM_VALUE_LIMIT, max: CreateGraphTemplateInput::MINIMUM_VALUE_LIMIT)]
        public ?float $minimumValue = null,

        #[ApiProperty(description: 'true makes the template the default one in place of the current default; the default template cannot be unset by itself')]
        #[NotNullWhenProvided]
        public ?bool $isDefault = null,

        #[Assert\Length(max: GraphTemplateComment::MAX_LENGTH, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,
    ) {
    }
}
