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

namespace App\Monitoring\Domain\Security;

/**
 * Reading the comments comes with the Monitoring > Downtimes > Comments menu. Writing them needs the menu in read
 * and write mode, then the action right of the kind of resource commented: host or service.
 */
enum CommentPermissionEnum: string
{
    case CanRead = 'can_read_comments';
    case CanReadAndWrite = 'can_read_and_write_comments';
    case CanCommentHosts = 'can_comment_hosts';
    case CanCommentServices = 'can_comment_services';
}
