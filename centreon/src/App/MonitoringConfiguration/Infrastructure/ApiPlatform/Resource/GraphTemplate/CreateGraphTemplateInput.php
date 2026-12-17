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
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The name is trimmed; its uniqueness is checked by the command handler, as it needs the stored templates.
 */
final readonly class CreateGraphTemplateInput
{
    public const FORBIDDEN_CHARACTERS_MESSAGE = 'This value must not contain "<", ">" nor control characters.';

    /** Bounds well within the FLOAT column. */
    public const MINIMUM_VALUE_LIMIT = 1.0E+15;

    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: GraphTemplateName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: GraphTemplateName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public string $name,

        #[ApiProperty(description: 'How units are scaled: "k" stands for 1000 or for 1024')]
        public GraphTemplateBaseEnum $base = GraphTemplateBaseEnum::Decimal,

        #[ApiProperty(description: 'The values below it are not drawn; null for no bound')]
        #[Assert\Range(min: -self::MINIMUM_VALUE_LIMIT, max: self::MINIMUM_VALUE_LIMIT)]
        public ?float $minimumValue = null,

        #[ApiProperty(description: 'The template becomes the default one in place of the current default')]
        public bool $isDefault = false,

        #[Assert\Length(max: GraphTemplateComment::MAX_LENGTH, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,
    ) {
    }
}
