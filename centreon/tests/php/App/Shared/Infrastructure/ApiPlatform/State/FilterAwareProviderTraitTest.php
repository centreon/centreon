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

namespace Tests\App\Shared\Infrastructure\ApiPlatform\State;

use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class FilterAwareProviderTraitTest extends TestCase
{
    public function testASearchIsReadAsPlainText(): void
    {
        self::assertSame('web 50%', $this->handleSearchFilter('web 50%'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideAbsentSearches(): iterable
    {
        yield 'not sent' => [null];

        yield 'empty' => [''];
    }

    #[DataProvider('provideAbsentSearches')]
    public function testAMissingOrEmptySearchIsAbsent(mixed $value): void
    {
        self::assertNull($this->handleSearchFilter($value));
    }

    public function testASearchWithAnOperatorIsABadRequest(): void
    {
        $this->expectException(BadRequestHttpException::class);

        $this->handleSearchFilter(['lk' => 'web']);
    }

    private function handleSearchFilter(mixed $value): ?string
    {
        return (new class () {
            use FilterAwareProviderTrait;
        })->handleSearchFilter($value);
    }
}
