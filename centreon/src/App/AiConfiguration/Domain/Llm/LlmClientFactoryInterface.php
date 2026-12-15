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

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Llm\Exception\ApiTokenUnavailableException;
use App\AiConfiguration\Domain\Llm\Exception\LlmConfigurationException;

interface LlmClientFactoryInterface
{
    /**
     * Build a client for the enabled AI provider configuration.
     *
     * @throws LlmConfigurationException when the AI provider configuration does not allow the request
     * @throws ApiTokenUnavailableException when the API token can not be read from the vault
     */
    public function forActivatedProvider(): LlmClientInterface;

    /**
     * @throws ApiTokenUnavailableException when the API token can not be read from the vault
     * @throws LlmConfigurationException when the AI provider configuration does not allow the request
     */
    public function forProvider(AiProvider $aiProvider): LlmClientInterface;

    /**
     * Build a client for a configuration-time check (connection test, model
     * discovery): unmetered and uncapped, and usable before the provider is saved.
     *
     * @throws ApiTokenUnavailableException when the API token can not be read from the vault
     * @throws LlmConfigurationException when a type that needs a token is given none
     */
    public function forConnectionTest(ConnectionSpec $spec): LlmClientInterface;
}
