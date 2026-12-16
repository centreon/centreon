import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type { FormValues, GraphTemplate, GraphTemplateUsage } from '../models';

// API Platform leaves unset values out of its responses.
const optional = <T>(decoder: JsonDecoder.Decoder<T>) =>
  JsonDecoder.optional(JsonDecoder.nullable(decoder)).map(
    (value) => value ?? null
  );

const usageDecoder = JsonDecoder.object<GraphTemplateUsage>(
  {
    commands: JsonDecoder.number,
    metaServices: JsonDecoder.number,
    services: JsonDecoder.number
  },
  'Graph template usage',
  { metaServices: 'meta_services' }
);

const graphTemplateDecoder = JsonDecoder.object<GraphTemplate>(
  {
    base: JsonDecoder.number,
    comment: optional(JsonDecoder.string),
    id: JsonDecoder.number,
    isDefault: JsonDecoder.boolean,
    minimumValue: optional(JsonDecoder.number),
    name: JsonDecoder.string,
    usage: optional(usageDecoder)
  },
  'Graph template',
  { isDefault: 'is_default', minimumValue: 'minimum_value' }
);

export const graphTemplatesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: graphTemplateDecoder,
  entityDecoderName: 'Graph template',
  listingDecoderName: 'Graph templates list'
});

// The detail, as the form edits it.
export const graphTemplateFormDecoder = graphTemplateDecoder.map(
  (template): FormValues & { id: number } => ({
    base: template.base,
    comment: template.comment ?? '',
    id: template.id,
    isDefault: template.isDefault,
    minimumValue:
      template.minimumValue === null ? '' : String(template.minimumValue),
    name: template.name,
    usage: template.usage,
    wasDefault: template.isDefault
  })
);
