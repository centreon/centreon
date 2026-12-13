import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type {
  Comment,
  CommentEntryType,
  NamedResource,
  ResourceType
} from '../models';

const namedResourceDecoder = {
  id: JsonDecoder.number,
  name: JsonDecoder.string
};

const commentDecoder = JsonDecoder.object<Comment>(
  {
    author: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    entryTime: JsonDecoder.string,
    entryType: JsonDecoder.optional(
      JsonDecoder.nullable(
        JsonDecoder.oneOf<CommentEntryType>(
          [
            JsonDecoder.isExactly('user'),
            JsonDecoder.isExactly('downtime'),
            JsonDecoder.isExactly('flapping'),
            JsonDecoder.isExactly('acknowledgement')
          ],
          'Entry type'
        )
      )
    ),
    host: JsonDecoder.object<NamedResource>(namedResourceDecoder, 'Host'),
    id: JsonDecoder.number,
    persistent: JsonDecoder.boolean,
    resourceType: JsonDecoder.oneOf<ResourceType>(
      [JsonDecoder.isExactly('host'), JsonDecoder.isExactly('service')],
      'Resource type'
    ),
    service: JsonDecoder.optional(
      JsonDecoder.nullable(
        JsonDecoder.object<NamedResource & { description: string }>(
          { ...namedResourceDecoder, description: JsonDecoder.string },
          'Service'
        )
      )
    ),
    text: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string))
  },
  'Comment',
  {
    entryTime: 'entry_time',
    entryType: 'entry_type',
    resourceType: 'resource_type'
  }
);

export const commentsListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: commentDecoder,
  entityDecoderName: 'Comment',
  listingDecoderName: 'Comments list'
});

export const hostChoicesDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<NamedResource>(
    namedResourceDecoder,
    'Host choice'
  ),
  entityDecoderName: 'Host choice',
  listingDecoderName: 'Host choices'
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
