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

namespace App\AiConfiguration\Domain\Llm;

use App\AiConfiguration\Domain\Llm\Exception\LlmConfigurationException;
use App\AiConfiguration\Domain\Llm\Exception\LlmRequestFailedException;

/**
 * Port to an LLM provider. Instances are bound to one AI provider
 * configuration: use the factory to obtain a client.
 */
interface LlmClientInterface
{
    /**
     * Send a request and wait for the full completion. A refused or empty
     * answer is returned, not thrown: the caller checks LlmResponse::failureFor().
     *
     * @throws LlmConfigurationException when the spend limit of the provider is reached
     * @throws LlmRequestFailedException when the provider can not be reached or rejects the request
     */
    public function complete(LlmRequest $request): LlmResponse;

    /**
     * Send a request and stream the completion.
     *
     * The generator yields text deltas as they arrive; once iteration is over,
     * the full response is available through the generator return value. A
     * refused or empty answer is returned, not thrown: the caller checks
     * LlmResponse::failureFor().
     *
     * @throws LlmConfigurationException when the spend limit of the provider is reached
     * @throws LlmRequestFailedException when the provider can not be reached or rejects the request
     *
     * @return \Generator<int, string, void, LlmResponse>
     */
    public function stream(LlmRequest $request): \Generator;

    /**
     * List the model identifiers the provider exposes.
     *
     * @throws LlmRequestFailedException when the provider can not be reached or rejects the request
     *
     * @return list<string>
     */
    public function listModels(): array;
}
