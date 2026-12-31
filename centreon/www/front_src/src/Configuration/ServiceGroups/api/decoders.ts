import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type { NamedEntity } from '../../models';
import { namedEntitiesListDecoder } from '../../ResourceForm/api/decoders';
import type {
  ServiceGroupDetail,
  ServiceGroupListItem,
  ServiceTemplatePair
} from '../models';

// Unset fields are left out of the response or sent as null.
const optionalStringDecoder = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
);

// The form edits an unset text as an empty one.
const formStringDecoder = optionalStringDecoder.map((value) => value ?? '');

const serviceGroupDecoder = JsonDecoder.object<ServiceGroupListItem>(
  {
    alias: optionalStringDecoder,
    id: JsonDecoder.number,
    isActivated: JsonDecoder.boolean,
    name: JsonDecoder.string
  },
  'Service group',
  { isActivated: 'activated' }
);

export const serviceGroupsListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: serviceGroupDecoder,
  entityDecoderName: 'Service group',
  listingDecoderName: 'Service groups list'
});

const namedEntityDecoder = (name: string) =>
  JsonDecoder.object<NamedEntity>(
    { id: JsonDecoder.number, name: JsonDecoder.string },
    name
  );

// A service reads `<host> / <service>`, ready-made by the API.
const serviceDecoder = namedEntityDecoder('Service');

// The detail and the selector send a pair the same way, the selector with a
// ready-made name the form would build the same.
const serviceTemplatePairDecoder = JsonDecoder.object<{
  hostTemplate: NamedEntity;
  serviceTemplate: NamedEntity;
}>(
  {
    hostTemplate: namedEntityDecoder('Host template'),
    serviceTemplate: namedEntityDecoder('Service template')
  },
  'Service template pair',
  { hostTemplate: 'host_template', serviceTemplate: 'service_template' }
).map<ServiceTemplatePair>(({ hostTemplate, serviceTemplate }) => ({
  hostTemplateId: hostTemplate.id,
  id: `${hostTemplate.id}-${serviceTemplate.id}`,
  name: `${hostTemplate.name} / ${serviceTemplate.name}`,
  serviceTemplateId: serviceTemplate.id
}));

// A relation the response may leave out opens as an empty list.
const listDecoder = <T>(decoder: JsonDecoder.Decoder<T>, name: string) =>
  JsonDecoder.optional(JsonDecoder.array(decoder, name)).map(
    (list) => list ?? []
  );

export const serviceGroupDetailDecoder = JsonDecoder.object<ServiceGroupDetail>(
  {
    alias: formStringDecoder,
    comment: formStringDecoder,
    geoCoords: formStringDecoder,
    id: JsonDecoder.number,
    isActivated: JsonDecoder.boolean,
    name: JsonDecoder.string,
    // Cloud only: left out on-premise.
    resourceAccessRules: listDecoder(
      namedEntityDecoder('Resource access rule'),
      'Resource access rules'
    ),
    services: listDecoder(serviceDecoder, 'Services'),
    serviceTemplates: listDecoder(
      serviceTemplatePairDecoder,
      'Service templates'
    )
  },
  'Service group detail',
  {
    geoCoords: 'geo_coords',
    isActivated: 'activated',
    resourceAccessRules: 'resource_access_rules',
    serviceTemplates: 'service_templates'
  }
);

// The selectors answer in Hydra, which the autocomplete cannot read unmapped.
export const servicesSelectorDecoder = namedEntitiesListDecoder;

export const serviceTemplatePairsSelectorDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: serviceTemplatePairDecoder,
  entityDecoderName: 'Service template pair',
  listingDecoderName: 'Service template pairs'
});
