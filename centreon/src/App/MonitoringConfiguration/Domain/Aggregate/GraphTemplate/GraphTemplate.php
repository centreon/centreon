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

namespace App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate;

use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\NoValue;
use Webmozart\Assert\Assert;

/**
 * How the performance graphs of a service scale and bound its values. The default template applies to every service,
 * meta service and command that has none of its own.
 *
 * @extends AggregateRoot<GraphTemplateId>
 */
final class GraphTemplate extends AggregateRoot
{
    /**
     * @param ?float $minimumValue the values below it are not drawn, null for no bound
     */
    public function __construct(
        ?GraphTemplateId $id,
        public readonly GraphTemplateName $name,
        public readonly GraphTemplateBaseEnum $base = GraphTemplateBaseEnum::Decimal,
        public readonly ?float $minimumValue = null,
        public readonly bool $isDefault = false,
        public readonly ?GraphTemplateComment $comment = null,
    ) {
        parent::__construct($id);

        if ($minimumValue !== null) {
            Assert::true(is_finite($minimumValue), 'The minimum value must be a finite number.');
        }
    }

    /**
     * A copy of this template with the provided properties replaced: NoValue keeps the current one, null clears an
     * optional one. The default flag changes through {@see makeDefault()} only.
     */
    public function with(
        NoValue|GraphTemplateName $name = new NoValue(),
        NoValue|GraphTemplateBaseEnum $base = new NoValue(),
        NoValue|float|null $minimumValue = new NoValue(),
        NoValue|GraphTemplateComment|null $comment = new NoValue(),
    ): self {
        return new self(
            id: $this->id(),
            name: NoValue::resolve($name, $this->name),
            base: NoValue::resolve($base, $this->base),
            minimumValue: NoValue::resolve($minimumValue, $this->minimumValue),
            isDefault: $this->isDefault,
            comment: NoValue::resolve($comment, $this->comment),
        );
    }

    /**
     * This template as the default one. The previous default must withdraw in the same change.
     */
    public function makeDefault(): self
    {
        return new self($this->id(), $this->name, $this->base, $this->minimumValue, true, $this->comment);
    }

    /**
     * A copy of this template under another name, never the default, with no id until it is stored.
     */
    public function duplicate(GraphTemplateName $name): self
    {
        return new self(null, $name, $this->base, $this->minimumValue, false, $this->comment);
    }
}
