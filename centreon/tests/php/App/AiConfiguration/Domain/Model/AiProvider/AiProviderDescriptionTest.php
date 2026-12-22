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

namespace Tests\App\AiConfiguration\Domain\Model\AiProvider;

use App\AiConfiguration\Domain\Model\AiProvider\AiProviderDescription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AiProviderDescriptionTest extends TestCase
{
    public function testAValueUpToTheLimitIsKept(): void
    {
        self::assertSame('a', new AiProviderDescription('a')->value);
        self::assertSame(str_repeat('é', 65535), new AiProviderDescription(str_repeat('é', 65535))->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectedValues(): iterable
    {
        yield 'empty' => [''];

        yield 'too long' => [str_repeat('a', 65536)];
    }

    #[DataProvider('provideRejectedValues')]
    public function testAnEmptyOrTooLongValueIsRejected(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AiProviderDescription($value);
    }
}
