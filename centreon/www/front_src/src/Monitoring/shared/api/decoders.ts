import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type { NamedResource, ResourceType } from '../models';

const namedResourceFields = {
  id: JsonDecoder.number,
  name: JsonDecoder.string
};

export const hostDecoder = JsonDecoder.object<NamedResource>(
  namedResourceFields,
  'Host'
);

export const serviceDecoder = JsonDecoder.optional(
  JsonDecoder.nullable(
    JsonDecoder.object<NamedResource & { description: string }>(
      { ...namedResourceFields, description: JsonDecoder.string },
      'Service'
    )
  )
);

export const resourceTypeDecoder = JsonDecoder.oneOf<ResourceType>(
  [JsonDecoder.isExactly('host'), JsonDecoder.isExactly('service')],
  'Resource type'
);

// The options of a form selector named by an id and a name: hosts, host
// groups, service groups, pollers.
export const namedChoicesDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<NamedResource>(
    namedResourceFields,
    'Named choice'
  ),
  entityDecoderName: 'Named choice',
  listingDecoderName: 'Named choices'
});

// A service is identified by its host and its own id: the option carries both
// in a string id, which the payload splits back.
export const serviceChoicesDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<{
    hostId: number;
    name: string;
    serviceId: number;
  }>(
    {
      hostId: JsonDecoder.number,
      name: JsonDecoder.string,
      serviceId: JsonDecoder.number
    },
    'Service choice',
    { hostId: 'host_id', serviceId: 'service_id' }
  ).map(({ hostId, name, serviceId }) => ({
    id: `${hostId}:${serviceId}`,
    name
  })),
  entityDecoderName: 'Service choice',
  listingDecoderName: 'Service choices'
});
