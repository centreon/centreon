import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  namedEntitiesDecoder,
  namedEntityDecoder
} from '../../../Configuration/ResourceForm/api/decoders';
import {
  type MenuAccessDetail,
  type MenuAccessListItem,
  type MenuPage,
  PageRight
} from '../models';

export const menuAccessesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<MenuAccessListItem>(
    {
      ...namedEntityDecoder,
      accessGroupsCount: JsonDecoder.number,
      alias: JsonDecoder.string,
      isActivated: JsonDecoder.boolean
    },
    'Menu access',
    { accessGroupsCount: 'access_groups_count', isActivated: 'activated' }
  ),
  entityDecoderName: 'Menu access',
  listingDecoderName: 'Menu accesses list'
});

const pageRightDecoder = JsonDecoder.object<{ id: number; right: PageRight }>(
  {
    id: JsonDecoder.number,
    right: JsonDecoder.enumeration<PageRight>(PageRight, 'Right')
  },
  'Page right'
);

interface Detail extends Omit<MenuAccessDetail, 'accessGroupsCount' | 'pages'> {
  pages: Array<{ id: number; right: PageRight }>;
}

// The detail as the form edits it: the rights by page.
export const menuAccessDecoder = JsonDecoder.object<Detail>(
  {
    ...namedEntityDecoder,
    accessGroups: namedEntitiesDecoder('Access group', 'Access groups'),
    alias: JsonDecoder.string,
    comment: JsonDecoder.string,
    isActivated: JsonDecoder.boolean,
    pages: JsonDecoder.array(pageRightDecoder, 'Pages')
  },
  'Menu access detail',
  { accessGroups: 'access_groups', isActivated: 'activated' }
).map(
  (detail): MenuAccessDetail => ({
    ...detail,
    accessGroupsCount: detail.accessGroups.length,
    pages: Object.fromEntries(detail.pages.map(({ id, right }) => [id, right]))
  })
);

const absentAsNull = <T>(
  decoder: JsonDecoder.Decoder<T>
): JsonDecoder.Decoder<T | null> =>
  JsonDecoder.optional(JsonDecoder.nullable(decoder)).map(
    (value) => value ?? null
  );

export const menuPagesDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<MenuPage>(
    {
      ...namedEntityDecoder,
      hasReadOnlyRight: JsonDecoder.boolean,
      parentId: absentAsNull(JsonDecoder.number),
      section: absentAsNull(JsonDecoder.string)
    },
    'Menu page',
    { hasReadOnlyRight: 'has_read_only_right', parentId: 'parent_id' }
  ),
  entityDecoderName: 'Menu page',
  listingDecoderName: 'Menu pages'
});
