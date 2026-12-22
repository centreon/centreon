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

namespace App\AiConfiguration\Infrastructure\Llm;

use App\AiConfiguration\Domain\Model\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\Shared\Domain\Logging\Attribute\Sensitive;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Interim AI provider configuration, read from the environment, until providers
 * are stored.
 *
 * On a packaged platform add AI_PROVIDER_ENDPOINT_URL, AI_PROVIDER_MODEL and
 * AI_PROVIDER_API_TOKEN to the array returned by /usr/share/centreon/.env.local.php:
 * Dotenv skips .env.local when that file exists. In a checkout without
 * .env.local.php, .env.local works.
 */
final readonly class EnvAiProviderConfiguration
{
    public function __construct(
        #[Autowire(env: 'default::AI_PROVIDER_ENDPOINT_URL')]
        private ?string $endpointUrl,
        #[Autowire(env: 'default::AI_PROVIDER_MODEL')]
        private ?string $model,
        #[Autowire(env: 'default::AI_PROVIDER_API_TOKEN')]
        #[\SensitiveParameter]
        #[Sensitive]
        private ?string $apiToken,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * A variable that is not set or is empty means "not configured". One that is
     * set but invalid is logged at error level, naming the variable and a fixed
     * reason, never its value: the token must not appear in the logs, nor the
     * URL, which may hold credentials.
     *
     * @return EnvAiProviderConnection|null null when a value is missing or invalid
     */
    public function connection(): ?EnvAiProviderConnection
    {
        $endpointUrl = $this->valid(
            'AI_PROVIDER_ENDPOINT_URL',
            $this->endpointUrl,
            static fn (string $value): EndpointUrl => new EndpointUrl($value),
            'it must be an http(s) URL of at most 2048 characters, without credentials, query string or fragment',
        );
        $model = $this->valid(
            'AI_PROVIDER_MODEL',
            $this->model,
            static fn (string $value): ModelName => new ModelName($value),
            'it must be at most 255 characters long',
        );
        $apiToken = $this->valid(
            'AI_PROVIDER_API_TOKEN',
            $this->apiToken,
            static fn (string $value): ApiToken => new ApiToken($value),
            'it must be at most 4096 characters long',
        );

        if ($endpointUrl === null || $model === null || $apiToken === null) {
            return null;
        }

        return new EnvAiProviderConnection($endpointUrl, $model, $apiToken);
    }

    public function isConfigured(): bool
    {
        return $this->connection() instanceof EnvAiProviderConnection;
    }

    /**
     * @template T of object
     *
     * @param \Closure(string): T $build
     *
     * @return T|null null when the variable is not set, is empty or is invalid
     */
    private function valid(string $variable, ?string $value, \Closure $build, string $reason): ?object
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return $build($value);
        } catch (\InvalidArgumentException) {
            $this->logger->error('The AI provider environment variable {variable} is invalid: {reason}', [
                'variable' => $variable,
                'reason' => $reason,
            ]);

            return null;
        }
    }
}
