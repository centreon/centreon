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

namespace Tests\Www\Install\Steps;

$fileInstallFunctions = __DIR__ . '/../../../../www/install/functions.php';

// patch to fix an error when we run pest tests because install folder is deleted after installation in container
if (file_exists($fileInstallFunctions)) {

    require_once __DIR__ . '/../../../../www/install/functions.php';

    it('generates random password with lowercase, uppercase, number and special character', function (): void {
        $password = generatePassword();
        expect($password)->toHaveLength(12)
            ->and($password)->toMatch('/[0-9]+/')
            ->and($password)->toMatch('/[a-z]+/')
            ->and($password)->toMatch('/[A-Z]+/')
            ->and($password)->toMatch('/[@$!%*?&]+/');
    });

    it('accepts an admin password matching the security policy', function (string $password): void {
        expect(isAdminPasswordCompliant($password))->toBeTrue();
    })->with([
        'exactly 12 characters' => ['BenchPas123!'],
        'with @' => ['BenchPass123@'],
        'with $' => ['BenchPass123$'],
        'with !' => ['BenchPass123!'],
        'with %' => ['BenchPass123%'],
        'with *' => ['BenchPass123*'],
        'with ?' => ['BenchPass123?'],
        'with &' => ['BenchPass123&'],
        'with a hyphen' => ['Bench-Pass123!'],
        'with an underscore, a hash and a dot' => ['Bench_Pass#123.!'],
        'with a space' => ['Bench Pass 123!'],
        'with a multibyte character' => ['Bénch-Pass123!'],
    ]);

    it('rejects an admin password not matching the security policy', function (string $password): void {
        expect(isAdminPasswordCompliant($password))->toBeFalse();
    })->with([
        'too short' => ['BenchPa123!'],
        'too short in characters but not in bytes' => ['Bénch-Pa12!'],
        'without lowercase' => ['BENCH-PASS123!'],
        'without uppercase' => ['bench-pass123!'],
        'without number' => ['Bench-PassWord!'],
        'without policy special character' => ['Bench-Pass123#'],
        'with a null byte' => ["Bench-Pass123!\0"],
    ]);

} else {
    it("tests of /www/install/functions.php skiped because install folder doesn't exist");
}
