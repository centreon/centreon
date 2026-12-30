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

require_once __DIR__ . '/../functions.php';

set_time_limit(0);

$error = runDatabaseMigrations();

echo json_encode([
    'id' => 'migrations',
    'result' => $error === null ? 0 : 1,
    'msg' => $error === null ? 'OK' : HtmlSanitizer::createFromString($error)->sanitize()->getString(),
], JSON_THROW_ON_ERROR);
