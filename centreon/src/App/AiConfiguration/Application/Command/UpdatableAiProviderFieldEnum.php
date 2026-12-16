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

namespace App\AiConfiguration\Application\Command;

/**
 * The fields of an AI provider that an update may send; the ones it leaves out keep their stored value,
 * except that a new API token moves a fixed-endpoint type to its official endpoint.
 * The API token has its own rule (leaving it out keeps the token) and is not listed.
 */
enum UpdatableAiProviderFieldEnum: string
{
    case Name = 'name';
    case EndpointUrl = 'endpoint_url';
    case DefaultModel = 'default_model';
    case FastModel = 'fast_model';
    case DefaultModelReasoning = 'default_model_reasoning';
    case FastModelReasoning = 'fast_model_reasoning';
    case Description = 'description';
    case IsActivated = 'is_activated';

    // the currency, the four prices and the two limits go together: one group, named after it
    case Billing = 'billing';
}
