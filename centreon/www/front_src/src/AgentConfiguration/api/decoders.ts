import { buildListingDecoder } from '@centreon/ui';

import type { TFunction } from 'i18next';
import { JsonDecoder } from 'ts.data.json';

import { adaptAPIToForm } from '../adapters';
import {
  AgentConfiguration,
  AgentConfigurationForm,
  AgentConfigurationListing,
  AgentType,
  CMAConfiguration,
  ConnectionMode,
  HostConfiguration,
  InstallationCommand,
  Poller,
  TelegrafConfiguration
} from '../models';

const pollerDecoder = JsonDecoder.object<Poller>(
  {
    id: JsonDecoder.number,
    isCentral: JsonDecoder.optional(JsonDecoder.boolean),
    name: JsonDecoder.string
  },
  'poller',
  {
    isCentral: 'is_central'
  }
);

const pollersDecoder = JsonDecoder.array(pollerDecoder, 'pollers');

export const agentConfigurationsListingDecoder = buildListingDecoder({
  entityDecoder: JsonDecoder.object<AgentConfigurationListing>(
    {
      id: JsonDecoder.number,
      isAgentInitiated: JsonDecoder.optional(
        JsonDecoder.boolean
      ) as JsonDecoder.Decoder<boolean>,
      name: JsonDecoder.string,
      pollers: pollersDecoder,
      type: JsonDecoder.enumeration<AgentType>(AgentType, 'Agent type')
    },
    'Agent configuration',
    {
      isAgentInitiated: 'is_agent_initiated'
    }
  ),
  entityDecoderName: 'Listing agents configuration',
  listingDecoderName: 'Agents configuration'
});

const telegrafConfigurationDecoder = JsonDecoder.object<TelegrafConfiguration>(
  {
    confCertificate: JsonDecoder.nullable(JsonDecoder.string),
    confPrivateKey: JsonDecoder.nullable(JsonDecoder.string),
    confServerPort: JsonDecoder.number,
    otelCaCertificate: JsonDecoder.nullable(JsonDecoder.string),
    otelPrivateKey: JsonDecoder.nullable(JsonDecoder.string),
    otelPublicCertificate: JsonDecoder.nullable(JsonDecoder.string)
  },
  'Telegraf configuration',
  {
    confCertificate: 'conf_certificate',
    confPrivateKey: 'conf_private_key',
    confServerPort: 'conf_server_port',
    otelCaCertificate: 'otel_ca_certificate',
    otelPrivateKey: 'otel_private_key',
    otelPublicCertificate: 'otel_public_certificate'
  }
);

// Tokens carry no id of their own: a name is unique per creator.
const getTokenId = ({
  creatorId,
  name
}: {
  creatorId: number;
  name: string;
}): string => `${name}_${creatorId}`;

const tokenReferenceDecoder = JsonDecoder.object<{
  creatorId: number;
  name: string;
}>(
  {
    creatorId: JsonDecoder.number,
    name: JsonDecoder.string
  },
  'token',
  { creatorId: 'creator_id' }
).map((token) => ({ ...token, id: getTokenId(token) }));

const cmaConfigurationDecoder = JsonDecoder.object<CMAConfiguration>(
  {
    agentInitiated: JsonDecoder.boolean,
    createHostAuto: JsonDecoder.optional(JsonDecoder.boolean),
    hosts: JsonDecoder.array(
      JsonDecoder.object<HostConfiguration>(
        {
          address: JsonDecoder.string,
          id: JsonDecoder.optional(
            JsonDecoder.number
          ) as JsonDecoder.Decoder<number>,
          name: JsonDecoder.optional(
            JsonDecoder.string
          ) as JsonDecoder.Decoder<string>,
          pollerCaCertificate: JsonDecoder.nullable(JsonDecoder.string),
          pollerCaName: JsonDecoder.nullable(JsonDecoder.string),
          port: JsonDecoder.number,
          token: JsonDecoder.optional(
            JsonDecoder.nullable(tokenReferenceDecoder)
          )
        },
        'Host configuration',
        {
          pollerCaCertificate: 'poller_ca_certificate',
          pollerCaName: 'poller_ca_name'
        }
      ),
      'Host configurations'
    ),
    otelCaCertificate: JsonDecoder.nullable(JsonDecoder.string),
    otelPrivateKey: JsonDecoder.nullable(JsonDecoder.string),
    otelPublicCertificate: JsonDecoder.nullable(JsonDecoder.string),
    pollerInitiated: JsonDecoder.boolean,
    port: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.number)),
    tokens: JsonDecoder.optional(
      JsonDecoder.array(tokenReferenceDecoder, 'tokens')
    )
  },
  'CMA configuration',
  {
    agentInitiated: 'agent_initiated',
    createHostAuto: 'create_host_auto',
    otelCaCertificate: 'otel_ca_certificate',
    otelPrivateKey: 'otel_private_key',
    otelPublicCertificate: 'otel_public_certificate',
    pollerInitiated: 'poller_initiated'
  }
);

const agentConfigurationDecoder = JsonDecoder.object<AgentConfiguration>(
  {
    configuration: JsonDecoder.oneOf<TelegrafConfiguration | CMAConfiguration>(
      [telegrafConfigurationDecoder, cmaConfigurationDecoder],
      'Agent configuration configuration'
    ),
    connectionMode: JsonDecoder.enumeration<ConnectionMode>(
      ConnectionMode,
      'Connection mode'
    ),
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    pollers: pollersDecoder,
    type: JsonDecoder.enumeration<AgentType>(AgentType, 'Agent type')
  },
  'Agent configuration',
  {
    connectionMode: 'connection_mode'
  }
);

export const installationCommandDecoder =
  JsonDecoder.object<InstallationCommand>(
    {
      linuxScriptCommand: JsonDecoder.string,
      windowsScriptCommand: JsonDecoder.string
    },
    'Agent configuration',
    {
      linuxScriptCommand: 'linux_installation_command',
      windowsScriptCommand: 'windows_installation_command'
    }
  );

export const tokenDecoder = JsonDecoder.object(
  {
    creator: JsonDecoder.object(
      {
        id: JsonDecoder.number,
        name: JsonDecoder.string
      },
      'Creator'
    ),
    name: JsonDecoder.string
  },
  'ListedToken'
).map(({ name, creator }) => {
  return {
    creatorId: creator.id,
    id: getTokenId({ creatorId: creator.id, name }),
    name,
    token_name: name
  };
});

export const listTokensDecoder = buildListingDecoder({
  entityDecoder: tokenDecoder,
  entityDecoderName: 'Tokens',
  listingDecoderName: 'listTokens'
});

export const getAgentConfigurationFormDecoder = (
  t: TFunction
): JsonDecoder.Decoder<AgentConfigurationForm> =>
  agentConfigurationDecoder.map(adaptAPIToForm(t));
