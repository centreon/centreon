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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\Shared\Domain\NoValue;

/**
 * A partial update: NoValue leaves a setting as it is, null clears an optional one.
 */
final readonly class PatchGraphTemplateCommand
{
    public function __construct(
        public GraphTemplateId $id,
        public NoValue|GraphTemplateName $name = new NoValue(),
        public NoValue|GraphTemplateBaseEnum $base = new NoValue(),
        public NoValue|float|null $minimumValue = new NoValue(),
        public NoValue|bool $isDefault = new NoValue(),
        public NoValue|GraphTemplateComment|null $comment = new NoValue(),
    ) {
    }
}
