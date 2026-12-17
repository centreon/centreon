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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Reads what legacy stored without failing on it: the name and the comment legacy HTML-encoded are decoded, a base
 * other than 1024 reads as 1000, and a blank comment as none. The minimum value is read with the 7 significant digits
 * its FLOAT column keeps, whatever the driver returns.
 *
 * @phpstan-import-type RowTypeAlias from DbalGraphTemplateRepository
 *
 * @implements TransformerInterface<RowTypeAlias, GraphTemplate>
 */
final readonly class GraphTemplateTransformer implements TransformerInterface
{
    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): GraphTemplate
    {
        $minimumValue = $from['lower_limit'] ?? null;
        $comment = $from['comment'] ?? null;

        return new GraphTemplate(
            id: new GraphTemplateId((int) $from['graph_id']),
            name: new GraphTemplateName(self::decode($from['name'])),
            base: (int) ($from['base'] ?? 0) === GraphTemplateBaseEnum::Binary->value
                ? GraphTemplateBaseEnum::Binary
                : GraphTemplateBaseEnum::Decimal,
            minimumValue: $minimumValue !== null ? (float) sprintf('%.7g', (float) $minimumValue) : null,
            isDefault: ($from['default_tpl1'] ?? null) === '1',
            comment: $comment !== null && trim($comment = self::decode($comment)) !== ''
                ? new GraphTemplateComment(mb_strcut($comment, 0, GraphTemplateComment::MAX_LENGTH))
                : null,
        );
    }

    /**
     * Decodes a text legacy stored through htmlentities(); a text stored as it is reads the same, unless it holds an
     * HTML entity itself.
     */
    public static function decode(string $stored): string
    {
        return html_entity_decode($stored, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
