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

namespace Tests\CentreonLegacy\Core\Install;

use CentreonLegacy\Core\Install\Information;
use Pimple\Container;

function installInformationAt(int|string $step): Information
{
    return new class ($step) extends Information {
        public function __construct(private int|string $step)
        {
            parent::__construct(new Container());
        }

        public function getStep(): int|string
        {
            return $this->step;
        }

        public function setStep($step): void
        {
            $this->step = $step;
        }

        public function getStepContent(): string
        {
            return "step {$this->step}";
        }
    };
}

it('goes back from the vault to the database, and to the previous step otherwise', function (int|string $step, string $expected): void {
    expect(installInformationAt($step)->previousStepContent())->toBe($expected);
})->with([
    'vault' => ['6Vault', 'step 6'],
    'installation' => [7, 'step 6'],
    'database' => [6, 'step 5'],
]);

it('goes from the vault to the installation', function (): void {
    expect(installInformationAt('6Vault')->nextStepContent())->toBe('step 7');
});

it('does not move twice when a request is sent again', function (): void {
    $information = installInformationAt(7);

    expect($information->nextStepContent('7'))->toBe('step 8')
        ->and($information->nextStepContent('7'))->toBe('step 8')
        ->and($information->previousStepContent('8'))->toBe('step 7')
        ->and($information->previousStepContent('8'))->toBe('step 7')
        ->and(installInformationAt('6Vault')->nextStepContent('6Vault'))->toBe('step 7');
});
