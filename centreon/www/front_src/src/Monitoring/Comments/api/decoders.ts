import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  hostDecoder,
  resourceTypeDecoder,
  serviceDecoder
} from '../../shared/api/decoders';
import type { Comment, CommentEntryType } from '../models';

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
    host: hostDecoder,
    id: JsonDecoder.number,
    persistent: JsonDecoder.boolean,
    resourceType: resourceTypeDecoder,
    service: serviceDecoder,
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
