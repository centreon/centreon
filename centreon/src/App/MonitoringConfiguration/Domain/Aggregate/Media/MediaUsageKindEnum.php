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

namespace App\MonitoringConfiguration\Domain\Aggregate\Media;

/**
 * What may reference a media. Renaming, moving or replacing a media keeps the references. Deleting it clears the
 * host and service icons and the host status map images (their foreign keys set them to null) and removes the
 * dashboard thumbnails (cascade); the VRML images, the host group icons and the category and severity icons keep
 * the id of an image that no longer exists.
 */
enum MediaUsageKindEnum: string
{
    case HostIcon = 'host_icon';
    case HostStatusMapImage = 'host_status_map_image';
    case HostVrmlImage = 'host_vrml_image';
    case ServiceIcon = 'service_icon';
    case HostGroupIcon = 'host_group_icon';
    case HostCategoryIcon = 'host_category_icon';
    case HostSeverityIcon = 'host_severity_icon';
    case ServiceCategoryIcon = 'service_category_icon';
    case ServiceSeverityIcon = 'service_severity_icon';
    case DashboardThumbnail = 'dashboard_thumbnail';
}
