import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type { ServiceGroupDetail, ServiceGroupListItem } from '../models';

const serviceGroupFields = {
  alias: JsonDecoder.string,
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

// Unset fields are left out of the response, not sent as null.
const optionalStringDecoder = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
);

export const serviceGroupDetailDecoder = JsonDecoder.object<ServiceGroupDetail>(
  {
    ...serviceGroupFields,
    comment: optionalStringDecoder,
    geoCoords: optionalStringDecoder
  },
  'Service group detail',
  { geoCoords: 'geo_coords', isActivated: 'activated' }
);
