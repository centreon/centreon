import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  iconDecoder,
  namedEntityDecoder
} from '../../ResourceForm/api/decoders';
import type { NamedEntity, ServiceTemplateListItem } from '../models';

const optionalIntervalDecoder = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.number)
);

// Optional: `skip_null_values` drops an unset alias, icon, interval or parent.
const serviceTemplateDecoder = JsonDecoder.object<ServiceTemplateListItem>(
  {
    ...namedEntityDecoder,
    alias: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    icon: JsonDecoder.optional(JsonDecoder.nullable(iconDecoder)),
    isLocked: JsonDecoder.boolean,
    normalCheckInterval: optionalIntervalDecoder,
    retryCheckInterval: optionalIntervalDecoder,
    template: JsonDecoder.optional(
      JsonDecoder.nullable(
        JsonDecoder.object<NamedEntity>(namedEntityDecoder, 'Template')
      )
    )
  },
  'Service template',
  {
    isLocked: 'is_locked',
    normalCheckInterval: 'normal_check_interval',
    retryCheckInterval: 'retry_check_interval'
  }
);

export const serviceTemplatesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: serviceTemplateDecoder,
  entityDecoderName: 'Service template',
  listingDecoderName: 'Service templates List'
});
