import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  namedEntitiesDecoder,
  namedEntityDecoder
} from '../../../Configuration/ResourceForm/api/decoders';
import {
  type ResourceAccessDetail,
  type ResourceAccessListItem
} from '../models';

export const resourceAccessesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<ResourceAccessListItem>(
    {
      ...namedEntityDecoder,
      accessGroupsCount: JsonDecoder.number,
      description: JsonDecoder.string,
      includesAll: JsonDecoder.array(JsonDecoder.string, 'Whole types'),
      isActivated: JsonDecoder.boolean
    },
    'Resource access',
    {
      accessGroupsCount: 'access_groups_count',
      includesAll: 'includes_all',
      isActivated: 'activated'
    }
  ),
  entityDecoderName: 'Resource access',
  listingDecoderName: 'Resource accesses list'
});

export const resourceAccessDecoder = JsonDecoder.object<
  Omit<ResourceAccessDetail, 'accessGroupsCount'>
>(
  {
    ...namedEntityDecoder,
    accessGroups: namedEntitiesDecoder('Access group', 'Access groups'),
    allHostGroups: JsonDecoder.boolean,
    allHosts: JsonDecoder.boolean,
    allImageFolders: JsonDecoder.boolean,
    allServiceGroups: JsonDecoder.boolean,
    comment: JsonDecoder.string,
    description: JsonDecoder.string,
    excludedHosts: namedEntitiesDecoder('Excluded host', 'Excluded hosts'),
    hostCategories: namedEntitiesDecoder('Host category', 'Host categories'),
    hostGroups: namedEntitiesDecoder('Host group', 'Host groups'),
    hosts: namedEntitiesDecoder('Host', 'Hosts'),
    imageFolders: namedEntitiesDecoder('Image folder', 'Image folders'),
    isActivated: JsonDecoder.boolean,
    metaServices: namedEntitiesDecoder('Meta service', 'Meta services'),
    pollers: namedEntitiesDecoder('Poller', 'Pollers'),
    serviceCategories: namedEntitiesDecoder(
      'Service category',
      'Service categories'
    ),
    serviceGroups: namedEntitiesDecoder('Service group', 'Service groups')
  },
  'Resource access detail',
  {
    accessGroups: 'access_groups',
    allHostGroups: 'all_host_groups',
    allHosts: 'all_hosts',
    allImageFolders: 'all_image_folders',
    allServiceGroups: 'all_service_groups',
    excludedHosts: 'excluded_hosts',
    hostCategories: 'host_categories',
    hostGroups: 'host_groups',
    imageFolders: 'image_folders',
    isActivated: 'activated',
    metaServices: 'meta_services',
    serviceCategories: 'service_categories',
    serviceGroups: 'service_groups'
  }
).map(
  (detail): ResourceAccessDetail => ({
    ...detail,
    accessGroupsCount: detail.accessGroups.length
  })
);
