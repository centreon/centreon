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

namespace Tests\App\AiConfiguration\Domain\Llm;

use App\AiConfiguration\Domain\Aggregate\AiProvider\ReasoningModeEnum;
use App\AiConfiguration\Domain\Llm\AiFeatureEnum;
use App\AiConfiguration\Domain\Llm\LlmMessage;
use App\AiConfiguration\Domain\Llm\LlmRequest;
use App\AiConfiguration\Domain\Llm\LlmResponse;
use App\AiConfiguration\Domain\Llm\LlmRoleEnum;
use App\AiConfiguration\Domain\Llm\LlmUsage;
use PHPUnit\Framework\TestCase;

final class LlmResponseTest extends TestCase
{
    public function testAnAnswerIsNoFailure(): void
    {
        self::assertNull(new LlmResponse('pong', 'a-model', new LlmUsage(1, 1))->failureFor($this->request()));
    }

    public function testAnEmptyAnswerIsAFailure(): void
    {
        $failure = new LlmResponse(' ', 'a-model', new LlmUsage(1, 1))->failureFor($this->request());

        self::assertStringContainsString('empty answer', (string) $failure?->getMessage());
    }

    public function testARefusalIsAFailureEvenWithSomeText(): void
    {
        $failure = new LlmResponse('I can', 'a-model', new LlmUsage(1, 1), refusal: 'declined')->failureFor($this->request());

        self::assertSame('The AI provider refused to answer: declined', $failure?->getMessage());
    }

    public function testATruncatedEmptyAnswerNamesTheTokenBudgetAndAdvisesToTurnReasoningDown(): void
    {
        $failure = new LlmResponse(
            '',
            'deepseek-reasoner',
            new LlmUsage(37, 3072),
            truncated: true,
            maxTokens: 3072,
            reasoningMode: ReasoningModeEnum::Default,
        )->failureFor($this->request());

        self::assertStringContainsString('whole budget of 3072 tokens', (string) $failure?->getMessage());
        self::assertStringContainsString('Turn reasoning down for this model', (string) $failure?->getMessage());
    }

    public function testATruncatedEmptyAnswerFallsBackToTheTokenLimitRequested(): void
    {
        $failure = new LlmResponse('', 'a-model', new LlmUsage(37, 1024), truncated: true)->failureFor($this->request());

        self::assertStringContainsString('whole budget of 1024 tokens', (string) $failure?->getMessage());
    }

    public function testAModelAlreadyReasoningMinimallyAdvisesAnotherModel(): void
    {
        $failure = new LlmResponse(
            '',
            'deepseek-reasoner',
            new LlmUsage(37, 3072),
            truncated: true,
            reasoning: 'reasoning_effort: low',
            maxTokens: 3072,
            reasoningMode: ReasoningModeEnum::Minimal,
        )->failureFor($this->request());

        self::assertStringContainsString('whole budget of 3072 tokens', (string) $failure?->getMessage());
        self::assertStringContainsString('reasons even at its lowest setting: choose another model', (string) $failure?->getMessage());
        self::assertStringNotContainsString('Turn reasoning down', (string) $failure?->getMessage());
    }

    public function testAModelAcceptingNoReasoningSettingSaysSo(): void
    {
        $failure = new LlmResponse(
            '',
            'some-reasoning-model',
            new LlmUsage(37, 1024),
            truncated: true,
            maxTokens: 1024,
            reasoningMode: ReasoningModeEnum::Minimal,
        )->failureFor($this->request());

        self::assertStringContainsString('accepts no setting that turns its reasoning down', (string) $failure?->getMessage());
        self::assertStringNotContainsString('lowest setting', (string) $failure?->getMessage());
    }

    public function testAConnectionTestAcceptsARefusalOrAnEmptyAnswer(): void
    {
        $test = LlmRequest::connectionTest(null);

        self::assertNull(new LlmResponse('', 'a-model', new LlmUsage(7, 2), refusal: 'declined')->failureFor($test));
        self::assertNull(new LlmResponse('', 'a-model', new LlmUsage(7, 16), truncated: true)->failureFor($test));
    }

    private function request(): LlmRequest
    {
        return new LlmRequest(
            messages: [new LlmMessage(LlmRoleEnum::User, 'hi')],
            feature: AiFeatureEnum::ResourceExplanation,
            maxTokens: 1024,
        );
    }
}
