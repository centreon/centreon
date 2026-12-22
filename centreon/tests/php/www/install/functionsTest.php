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

    it('tells the major upgrades from the minor ones', function (string $origin, string $target, bool $isMajor): void {
        expect(isMajorUpgrade($origin, $target))->toBe($isMajor);
    })->with([
        'next year' => ['25.10.4', '26.10.0', true],
        'same year' => ['26.04.2', '26.10.0', true],
        'old numbering' => ['2.8.30', '26.10.0', true],
        'maintenance release' => ['26.10.0', '26.10.4', false],
        'same version' => ['26.10.0', '26.10.0', false],
        'unknown origin' => ['', '26.10.0', false],
    ]);

    it('lists the pending upgrade scripts, oldest first', function (): void {
        $versions = getPendingUpgradeVersions('2.8.0-beta1');
        $sorted = $versions;
        usort($sorted, version_compare(...));

        expect($versions)->toBe($sorted)
            ->and($versions)->toContain('24.10.0')
            ->and($versions)->not->toContain('2.8.0-beta1')
            ->and($versions)->not->toContain('next');
    });

    it('lists only the scripts after the current version', function (): void {
        $versions = getPendingUpgradeVersions('25.09.0');

        expect($versions)->toContain('25.09.1')
            ->and(in_array('25.09.0', $versions, true))->toBeFalse()
            ->and(getPendingUpgradeVersions('99.01.0'))->toBe([]);
    });

} else {
    it("tests of /www/install/functions.php skiped because install folder doesn't exist");
}
