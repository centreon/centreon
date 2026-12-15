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

namespace Tests\App\AiConfiguration\Domain\Aggregate\AiProvider;

use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EndpointTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNonBaseUrls(): iterable
    {
        yield 'credentials' => ['https://user:password@llm.example.org'];

        yield 'user only' => ['https://user@llm.example.org'];

        yield 'query string' => ['https://llm.example.org/?key=value'];

        yield 'empty query string' => ['https://llm.example.org/?'];

        yield 'fragment' => ['https://llm.example.org/#part'];

        yield 'not http' => ['ftp://llm.example.org'];
    }

    #[DataProvider('provideNonBaseUrls')]
    public function testAnEndpointIsABaseUrl(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EndpointUrl($url);
    }

    public function testAnEndpointMayHaveAPortAndAPath(): void
    {
        self::assertSame('http://ollama.internal:11434/api', new EndpointUrl('http://ollama.internal:11434/api')->value);
    }
}
