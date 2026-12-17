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

namespace Tests\App\ActivityLogging\Domain\Service;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Service\MaskedFieldPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MaskedFieldPolicyTest extends TestCase
{
    #[DataProvider('provideHostFieldNames')]
    public function testItMatchesHostAndServiceFieldNamesExactly(string $field, bool $isMasked): void
    {
        $log = new ActivityLog(
            id: new ActivityLogId(1),
            action: ActionEnum::Update,
            actor: null,
            target: new Target(new TargetId(1), new TargetName('host'), TargetTypeEnum::Host),
            details: [$field => 'value'],
        );

        self::assertSame($isMasked, (new MaskedFieldPolicy())->isMaskedWhole($field, $log, false));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideHostFieldNames(): iterable
    {
        yield 'allowlisted name' => ['host_alias', false];

        yield 'allowlisted name in another case' => ['Host_alias', true];

        yield 'allowlisted name with a trailing newline' => ["host_alias\n", true];

        yield 'indexed key' => ['macroTplValToDisplay_12', false];

        yield 'indexed key without index' => ['macroDescription_', true];

        yield 'indexed key with a non-numeric index' => ['macroDescription_x', true];

        yield 'indexed key with a trailing newline' => ["macroDescription_3\n", true];

        yield 'indexed key with a prefix' => ['xmacroDescription_3', true];

        yield 'inherited template macro value' => ['macroTplValue_3', true];

        yield 'macro value of a form row' => ['macroValue_3', true];
    }

    public function testItRecognisesTheContactPasswordsOnly(): void
    {
        $policy = new MaskedFieldPolicy();

        self::assertTrue($policy->isContactPassword('contact_passwd'));
        self::assertTrue($policy->isContactPassword('contact_passwd2'));
        self::assertFalse($policy->isContactPassword('contact_passwd3'));
        self::assertFalse($policy->isContactPassword('current_password'));
    }
}
