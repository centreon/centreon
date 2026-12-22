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

use App\AiConfiguration\Domain\Llm\AiFeatureEnum;
use App\AiConfiguration\Domain\Llm\LlmMessage;
use App\AiConfiguration\Domain\Llm\LlmRequest;
use App\AiConfiguration\Domain\Llm\LlmRoleEnum;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LlmRequestTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): LlmRequest}>
     */
    public static function provideInvalidRequests(): iterable
    {
        $message = new LlmMessage(LlmRoleEnum::User, 'Why is it down?');

        yield 'no message' => [static fn (): LlmRequest => new LlmRequest([], AiFeatureEnum::ResourceExplanation)];

        yield 'an empty system prompt' => [static fn (): LlmRequest => new LlmRequest([$message], AiFeatureEnum::ResourceExplanation, systemPrompt: '')];

        yield 'no token to answer' => [static fn (): LlmRequest => new LlmRequest([$message], AiFeatureEnum::ResourceExplanation, maxTokens: 0)];

        yield 'no time to answer' => [static fn (): LlmRequest => new LlmRequest([$message], AiFeatureEnum::ResourceExplanation, timeoutSeconds: 0)];
    }

    /**
     * @param \Closure(): LlmRequest $build
     */
    #[DataProvider('provideInvalidRequests')]
    public function testAnInvalidRequestIsRejected(\Closure $build): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $build();
    }

    public function testAConnectionTestFailsFastAndNeedsNoAnswer(): void
    {
        $request = LlmRequest::connectionTest(new ModelName('a-model'));

        self::assertSame('a-model', $request->model?->value);
        self::assertSame(AiFeatureEnum::ConnectionTest, $request->feature);
        self::assertSame(30, $request->timeoutSeconds);
        self::assertFalse($request->requiresAnswer);
    }
}
