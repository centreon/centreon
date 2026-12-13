import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  hostDecoder,
  resourceTypeDecoder,
  serviceDecoder
} from '../../shared/api/decoders';
import type { Downtime, DowntimeStatus } from '../models';

const optionalString = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
);

const downtimeDecoder = JsonDecoder.object<Downtime>(
  {
    actualEndTime: optionalString,
    actualStartTime: optionalString,
    author: optionalString,
    comment: optionalString,
    duration: JsonDecoder.number,
    endTime: optionalString,
    entryTime: optionalString,
    fixed: JsonDecoder.boolean,
    host: hostDecoder,
    id: JsonDecoder.number,
    isCancellable: JsonDecoder.optional(
      JsonDecoder.nullable(JsonDecoder.boolean)
    ),
    isRecurrent: JsonDecoder.boolean,
    resourceType: resourceTypeDecoder,
    service: serviceDecoder,
    startTime: optionalString,
    status: JsonDecoder.oneOf<DowntimeStatus>(
      [
        JsonDecoder.isExactly('scheduled'),
        JsonDecoder.isExactly('in_progress'),
        JsonDecoder.isExactly('finished'),
        JsonDecoder.isExactly('cancelled')
      ],
      'Status'
    )
  },
  'Downtime',
  {
    actualEndTime: 'actual_end_time',
    actualStartTime: 'actual_start_time',
    endTime: 'end_time',
    entryTime: 'entry_time',
    isCancellable: 'is_cancellable',
    isRecurrent: 'is_recurrent',
    resourceType: 'resource_type',
    startTime: 'start_time'
  }
);

export const downtimesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: downtimeDecoder,
  entityDecoderName: 'Downtime',
  listingDecoderName: 'Downtimes list'
});
