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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate;

use App\MonitoringConfiguration\Application\Command\CreateGraphTemplateCommand;
use App\MonitoringConfiguration\Application\Command\PatchGraphTemplateCommand;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\CreateGraphTemplateInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\PatchGraphTemplateInput;
use App\Shared\Domain\NoValue;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Webmozart\Assert\Assert;

/**
 * Builds the commands from the validated Input DTOs: the name is trimmed, and a blank comment reads as null. For a
 * partial update, a key left out becomes {@see NoValue} and a key sent as null clears the setting.
 */
final readonly class GraphTemplateCommandFactory
{
    public function create(CreateGraphTemplateInput $input): CreateGraphTemplateCommand
    {
        return new CreateGraphTemplateCommand(
            name: new GraphTemplateName(trim($input->name)),
            base: $input->base,
            minimumValue: $input->minimumValue,
            isDefault: $input->isDefault,
            comment: $this->comment($input->comment),
        );
    }

    public function patch(GraphTemplateId $id, PatchGraphTemplateInput $input, RequestPayload $payload): PatchGraphTemplateCommand
    {
        return new PatchGraphTemplateCommand(
            id: $id,
            name: $payload->has('name') ? new GraphTemplateName(trim($this->required($input->name))) : new NoValue(),
            base: $payload->has('base') ? $this->required($input->base) : new NoValue(),
            minimumValue: $payload->has('minimum_value') ? $input->minimumValue : new NoValue(),
            isDefault: $payload->has('is_default') ? $this->required($input->isDefault) : new NoValue(),
            comment: $payload->has('comment') ? $this->comment($input->comment) : new NoValue(),
        );
    }

    private function comment(?string $comment): ?GraphTemplateComment
    {
        return $comment !== null && trim($comment) !== '' ? new GraphTemplateComment($comment) : null;
    }

    /**
     * Once a key is provided, the property that cannot be null is not: the constraint on the Input DTO has already
     * refused it.
     *
     * @template T of string|bool|GraphTemplateBaseEnum
     *
     * @param T|null $value
     *
     * @return T
     */
    private function required(string|bool|GraphTemplateBaseEnum|null $value): string|bool|GraphTemplateBaseEnum
    {
        Assert::notNull($value);

        return $value;
    }
}
