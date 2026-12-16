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

namespace App\Upgrade\Domain\Model;

/**
 * The version a platform is recorded at once its Centreon Web migration sets ran, which an update announces before it runs.
 */
final class UpgradeTargetVersion
{
    /**
     * @param string[] $pendingUpdates the versions of the pending legacy scripts, in ascending order
     */
    public static function reachedByLegacyScripts(string $currentVersion, array $pendingUpdates): string
    {
        return $pendingUpdates === [] ? $currentVersion : $pendingUpdates[array_key_last($pendingUpdates)];
    }

    /**
     * @param string $platformVersion the version of the installed code
     * @param string $legacyVersion the version reached by the legacy update scripts
     * @param bool $nextUpdatePending whether Update-next.php exists (development build)
     */
    public static function resolve(string $platformVersion, string $legacyVersion, bool $nextUpdatePending): string
    {
        // Keep the legacy version on a development build, or when a hotfix script moved it past the installed code.
        return ! $nextUpdatePending && version_compare($platformVersion, $legacyVersion, '>') ? $platformVersion : $legacyVersion;
    }
}
