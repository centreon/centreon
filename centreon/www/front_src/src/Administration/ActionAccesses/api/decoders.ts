import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  namedEntitiesDecoder,
  namedEntityDecoder
} from '../../../Configuration/ResourceForm/api/decoders';
import {
  type AccessAction,
  type ActionAccessDetail,
  type ActionAccessListItem,
  ActionCategory
} from '../models';

export const actionAccessesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<ActionAccessListItem>(
    {
      ...namedEntityDecoder,
      accessGroupsCount: JsonDecoder.number,
      description: JsonDecoder.string,
      isActivated: JsonDecoder.boolean
    },
    'Action access',
    { accessGroupsCount: 'access_groups_count', isActivated: 'activated' }
  ),
  entityDecoderName: 'Action access',
  listingDecoderName: 'Action accesses list'
});

export const actionAccessDecoder = JsonDecoder.object<
  Omit<ActionAccessDetail, 'accessGroupsCount'>
>(
  {
    ...namedEntityDecoder,
    accessGroups: namedEntitiesDecoder('Access group', 'Access groups'),
    actions: JsonDecoder.array(JsonDecoder.string, 'Actions'),
    description: JsonDecoder.string,
    isActivated: JsonDecoder.boolean
  },
  'Action access detail',
  { accessGroups: 'access_groups', isActivated: 'activated' }
).map(
  (detail): ActionAccessDetail => ({
    ...detail,
    accessGroupsCount: detail.accessGroups.length
  })
);

export const accessActionsDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<AccessAction>(
    {
      category: JsonDecoder.enumeration<ActionCategory>(
        ActionCategory,
        'Category'
      ),
      id: JsonDecoder.string
    },
    'Access action'
  ),
  entityDecoderName: 'Access action',
  listingDecoderName: 'Access actions'
});
