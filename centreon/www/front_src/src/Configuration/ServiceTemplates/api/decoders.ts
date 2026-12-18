import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  iconDecoder,
  namedEntityDecoder
} from '../../ResourceForm/api/decoders';
import { getDetailDecoder } from '../../ResourceForm/blocks';
import {
  blocks,
  type PlatformContext,
  type ServiceTemplateDetail
} from '../Form/sections';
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

// The detail of one template, each block of the form reading its own fields.
export const getServiceTemplateDecoder = (context: PlatformContext) =>
  getDetailDecoder<ServiceTemplateDetail>({
    blocks,
    context,
    name: 'Service template'
  });
