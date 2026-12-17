import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import { AiProvider, AiProviderListItem, AiProviderType } from '../models';

const typeDecoder = JsonDecoder.enumeration<AiProviderType>(
  AiProviderType,
  'AiProviderType'
);

const aiProviderListItemDecoder = JsonDecoder.object<AiProviderListItem>(
  {
    defaultModel: JsonDecoder.string,
    description: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    endpointUrl: JsonDecoder.string,
    fastModel: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    id: JsonDecoder.number,
    isActivated: JsonDecoder.boolean,
    name: JsonDecoder.string,
    type: typeDecoder
  },
  'AiProvider',
  {
    defaultModel: 'default_model',
    endpointUrl: 'endpoint_url',
    fastModel: 'fast_model',
    isActivated: 'is_activated'
  }
);

export const aiProvidersListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: aiProviderListItemDecoder,
  entityDecoderName: 'AiProvider',
  listingDecoderName: 'AiProviders List'
});

export const aiProviderDecoder = JsonDecoder.object<AiProvider>(
  {
    defaultModel: JsonDecoder.string,
    description: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    endpointUrl: JsonDecoder.string,
    fastModel: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    hasApiToken: JsonDecoder.optional(JsonDecoder.boolean),
    isActivated: JsonDecoder.boolean,
    name: JsonDecoder.string,
    type: typeDecoder
  },
  'AiProvider',
  {
    defaultModel: 'default_model',
    endpointUrl: 'endpoint_url',
    fastModel: 'fast_model',
    hasApiToken: 'has_api_token',
    isActivated: 'is_activated'
  }
);

export interface ConnectionTestResult {
  message?: string | null;
  model?: string | null;
  success: boolean;
}

export const connectionTestResultDecoder =
  JsonDecoder.object<ConnectionTestResult>(
    {
      message: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
      model: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
      success: JsonDecoder.boolean
    },
    'Connection test result'
  );

export interface DiscoveredModels {
  models: Array<string>;
}

export const discoveredModelsDecoder = JsonDecoder.object<DiscoveredModels>(
  { models: JsonDecoder.array(JsonDecoder.string, 'Models') },
  'Discovered models'
);
