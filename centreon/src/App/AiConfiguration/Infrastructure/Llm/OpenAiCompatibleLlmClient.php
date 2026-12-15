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

use App\AiConfiguration\Domain\Aggregate\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Llm\Exception\LlmRequestFailedException;
use App\AiConfiguration\Domain\Llm\LlmClientInterface;
use App\AiConfiguration\Domain\Llm\LlmMessage;
use App\AiConfiguration\Domain\Llm\LlmModelTierEnum;
use App\AiConfiguration\Domain\Llm\LlmRequest;
use App\AiConfiguration\Domain\Llm\LlmResponse;
use App\AiConfiguration\Domain\Llm\LlmUsage;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Client for the OpenAI chat completions API and compatible providers
 * (OpenAI, Mistral, Ollama, vLLM, LiteLLM, ...).
 *
 * A model's reasoning is never part of the answer: the separate `reasoning`
 * or `reasoning_content` fields and the typed thinking parts are ignored, and a
 * leading <think> block is dropped.
 */
final readonly class OpenAiCompatibleLlmClient implements LlmClientInterface
{
    /** A refusal is shown up to this length: the provider decides its size. */
    private const REFUSAL_MAX_LENGTH = 500;
    private const TIMEOUT_SECONDS = 120;

    public function __construct(
        private HttpClientInterface $httpClient,
        private EndpointUrl $endpointUrl,
        // null for a server that needs none: no Authorization header is sent
        private ?ApiToken $apiToken,
        private ModelName $defaultModel,
        private ?ModelName $fastModel,
        // most providers expose chat completions at /v1/chat/completions;
        // some compatible APIs (e.g. Gemini) use a different path
        private string $chatCompletionsPath = '/v1/chat/completions',
        // OpenAI's recent models require 'max_completion_tokens' over 'max_tokens'
        private string $maxTokensField = 'max_tokens',
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $response = $this->send($request);
        $data = $this->decodeOrFail($response, self::TIMEOUT_SECONDS);

        $choice = ProviderPayload::array(ProviderPayload::array($data['choices'] ?? null)[0] ?? null);
        $message = $choice['message'] ?? null;
        if (! is_array($message)) {
            // e.g. {} or {"error": ...} with a success status: not an answer
            throw LlmRequestFailedException::fromInvalidResponse(
                ProviderPayload::errorMessage($data, $this->apiToken) ?? 'no completion in the response.'
            );
        }

        $finishReason = ProviderPayload::string($choice['finish_reason'] ?? null);
        $usage = ProviderPayload::array($data['usage'] ?? null);

        return new LlmResponse(
            content: ThinkBlockFilter::stripWithOpeningTagInPrompt($this->textOf($message['content'] ?? null)),
            model: ProviderPayload::string($data['model'] ?? null) ?? '',
            usage: new LlmUsage(
                inputTokens: ProviderPayload::tokenCount($usage['prompt_tokens'] ?? null),
                outputTokens: ProviderPayload::tokenCount($usage['completion_tokens'] ?? null),
            ),
            truncated: $finishReason === 'length',
            refusal: $this->refusalOf(ProviderPayload::string($message['refusal'] ?? null) ?? '', $finishReason),
        );
    }

    /**
     * The content is a string, or—for some providers (e.g. Mistral reasoning
     * models)—a list of typed parts, of which only the text parts are the answer.
     */
    private function textOf(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return '';
        }

        $text = '';
        foreach ($content as $part) {
            if (is_array($part) && ($part['type'] ?? null) === 'text' && is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }

        return $text;
    }

    /**
     * A refusal is not an empty answer: it carries why the provider did not answer.
     */
    private function refusalOf(string $refusal, ?string $finishReason): ?string
    {
        if (trim($refusal) !== '') {
            // shown to whoever tests the provider, who may not know its token
            $masked = ProviderPayload::masked(trim($refusal), $this->apiToken);

            return mb_strlen($masked) > self::REFUSAL_MAX_LENGTH
                ? mb_substr($masked, 0, self::REFUSAL_MAX_LENGTH - 1) . '…'
                : $masked;
        }

        return $finishReason === 'content_filter' ? 'the answer was blocked by its content filter.' : null;
    }

    /**
     * @throws LlmRequestFailedException when the request fails or the provider answers with an error status
     */
    private function send(LlmRequest $request): ResponseInterface
    {
        $response = $this->sendRequest($request);
        $this->assertSuccessful($response, self::TIMEOUT_SECONDS);

        return $response;
    }

    /**
     * @throws LlmRequestFailedException when the request can not be sent
     */
    private function sendRequest(LlmRequest $request): ResponseInterface
    {
        $messages = array_map(
            static fn (LlmMessage $message): array => [
                'content' => $message->content,
                'role' => $message->role->value,
            ],
            $request->messages
        );
        if ($request->systemPrompt !== null) {
            array_unshift($messages, ['content' => $request->systemPrompt, 'role' => 'system']);
        }

        $payload = [
            $this->maxTokensField => $request->maxTokens,
            'messages' => $messages,
            'model' => $this->resolveTierModel($request->tier)->value,
        ];

        try {
            return $this->httpClient->request('POST', $this->chatCompletionsUrl(), [
                ...$this->authentication(),
                'json' => $payload,
                'timeout' => self::TIMEOUT_SECONDS,
                'max_redirects' => 0,
            ]);
        } catch (TransportExceptionInterface $exception) {
            throw LlmRequestFailedException::fromTransportError($exception->getMessage(), $exception);
        }
    }

    private function resolveTierModel(LlmModelTierEnum $tier): ModelName
    {
        return match ($tier) {
            LlmModelTierEnum::Default => $this->defaultModel,
            LlmModelTierEnum::Fast => $this->fastModel ?? $this->defaultModel,
        };
    }

    private function chatCompletionsUrl(): string
    {
        return rtrim($this->endpointUrl->value, '/') . $this->chatCompletionsPath;
    }

    /**
     * @param int $timeout the idle timeout of the request, reported if it is reached
     *
     * @throws LlmRequestFailedException when the provider can not be reached, times out or
     *                                   answers with an error status
     */
    private function assertSuccessful(ResponseInterface $response, int $timeout): void
    {
        try {
            $statusCode = $response->getStatusCode();
        } catch (TimeoutExceptionInterface $exception) {
            throw LlmRequestFailedException::fromTimeout($timeout, $exception);
        } catch (TransportExceptionInterface $exception) {
            throw LlmRequestFailedException::fromTransportError($exception->getMessage(), $exception);
        }

        if ($statusCode >= 400) {
            throw LlmRequestFailedException::fromProviderError(
                $statusCode,
                $this->extractErrorMessage($response, $statusCode)
            );
        }
    }

    /**
     * @param int $timeout the idle timeout of the request, reported if it is reached
     *
     * @throws LlmRequestFailedException when the request fails or its body is not a JSON document
     *
     * @return array<mixed>
     */
    private function decodeOrFail(ResponseInterface $response, int $timeout): array
    {
        $this->assertSuccessful($response, $timeout);

        try {
            $data = $response->toArray();
        } catch (TimeoutExceptionInterface $exception) {
            // the headers arrived, but the body stalled (e.g. a model still reasoning)
            throw LlmRequestFailedException::fromTimeout($timeout, $exception);
        } catch (HttpClientExceptionInterface $exception) {
            throw LlmRequestFailedException::fromInvalidResponse($exception->getMessage(), $exception);
        }

        return $data;
    }

    private function extractErrorMessage(ResponseInterface $response, int $statusCode): string
    {
        try {
            $body = $response->getContent(false);
        } catch (HttpClientExceptionInterface) {
            return 'no response body';
        }
        ProviderPayload::logErrorResponse($this->logger, $statusCode, $body);

        try {
            $data = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // not a JSON error document: its body is not reported (it may come from any server)
            $data = null;
        }

        return ProviderPayload::errorMessage($data, $this->apiToken) ?? 'no error message in the response';
    }

    /**
     * @return array{auth_bearer?: string}
     */
    private function authentication(): array
    {
        return $this->apiToken instanceof ApiToken ? ['auth_bearer' => $this->apiToken->value] : [];
    }
}
