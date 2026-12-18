import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type { ServiceGroupDetail, ServiceGroupListItem } from '../models';

// Unset fields are left out of the response or sent as null.
const optionalStringDecoder = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
);

const serviceGroupFields = {
  alias: optionalStringDecoder,
  id: JsonDecoder.number,
  isActivated: JsonDecoder.boolean,
  name: JsonDecoder.string
};

const serviceGroupDecoder = JsonDecoder.object<ServiceGroupListItem>(
  serviceGroupFields,
  'Service group',
  { isActivated: 'activated' }
);

export const serviceGroupsListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: serviceGroupDecoder,
  entityDecoderName: 'Service group',
  listingDecoderName: 'Service groups list'
});

export const serviceGroupDetailDecoder = JsonDecoder.object<ServiceGroupDetail>(
  {
    ...serviceGroupFields,
    comment: optionalStringDecoder,
    geoCoords: optionalStringDecoder
  },
  'Service group detail',
  { geoCoords: 'geo_coords', isActivated: 'activated' }
);
