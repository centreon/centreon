import type { TFunction } from 'i18next';
import { equals, pick, pluck } from 'ramda';

import {
  type AgentConfiguration,
  type AgentConfigurationAPI,
  type AgentConfigurationForm,
  AgentType,
  type CMAConfiguration,
  type CMAConfigurationAPI,
  type HostConfiguration,
  type HostConfigurationToAPI,
  type TelegrafConfiguration,
  type TelegrafConfigurationAPI,
  type Token
} from './models';
import { getAgentType, getConnectionMode, hasCertificates } from './options';

type CertificateToAPI = (certificate: string | null) => string | null;

const getTokenPayload = ({
  creatorId,
  name
}: Pick<Token, 'creatorId' | 'name'>): {
  creator_id: number;
  name: string;
} => ({ creator_id: creatorId, name });

const getTelegrafPayload = (
  configuration: TelegrafConfiguration,
  getCertificate: CertificateToAPI
): TelegrafConfigurationAPI => ({
  conf_certificate: getCertificate(configuration.confCertificate),
  conf_private_key: getCertificate(configuration.confPrivateKey),
  conf_server_port: configuration.confServerPort,
  otel_ca_certificate: getCertificate(configuration.otelCaCertificate),
  otel_private_key: getCertificate(configuration.otelPrivateKey),
  otel_public_certificate: getCertificate(configuration.otelPublicCertificate)
});

const getHostPayload = (
  {
    address,
    id,
    pollerCaCertificate,
    pollerCaName,
    port,
    token
  }: HostConfiguration,
  getCertificate: CertificateToAPI
): HostConfigurationToAPI => ({
  address,
  id,
  poller_ca_certificate: getCertificate(pollerCaCertificate),
  poller_ca_name: getCertificate(pollerCaName),
  port,
  token: token ? getTokenPayload(token) : null
});

const getCMAPayload = (
  configuration: CMAConfiguration,
  getCertificate: CertificateToAPI
): CMAConfigurationAPI => {
  const {
    agentInitiated,
    createHostAuto,
    hosts,
    pollerInitiated,
    port,
    tokens
  } = configuration;

  return {
    agent_initiated: agentInitiated,
    create_host_auto: agentInitiated && !!createHostAuto,
    // The server checks what it is sent, even what it would not keep.
    hosts: pollerInitiated
      ? hosts.map((host) => getHostPayload(host, getCertificate))
      : [],
    otel_ca_certificate: getCertificate(configuration.otelCaCertificate),
    otel_private_key: getCertificate(configuration.otelPrivateKey),
    otel_public_certificate: getCertificate(
      configuration.otelPublicCertificate
    ),
    poller_initiated: pollerInitiated,
    port: agentInitiated ? port : null,
    tokens: agentInitiated ? (tokens ?? []).map(getTokenPayload) : []
  };
};

export const adaptFormToAPI = ({
  configuration,
  connectionMode,
  name,
  pollers,
  type
}: AgentConfigurationForm): AgentConfigurationAPI => {
  // Without TLS the certificate fields are off the form: what they held is
  // dropped.
  const getCertificate: CertificateToAPI = (certificate) =>
    hasCertificates(connectionMode) ? certificate : null;

  return {
    ...(equals(type?.id, AgentType.Telegraf)
      ? {
          telegraf: getTelegrafPayload(
            configuration as TelegrafConfiguration,
            getCertificate
          )
        }
      : {
          centreon_agent: getCMAPayload(
            configuration as CMAConfiguration,
            getCertificate
          )
        }),
    connection_mode: connectionMode.id,
    name,
    poller_ids: pluck('id', pollers)
  };
};

// The names of the selected options are those of the options the form offers,
// translated.
export const adaptAPIToForm =
  (t: TFunction) =>
  (agentConfiguration: AgentConfiguration): AgentConfigurationForm => ({
    ...pick(['configuration', 'id', 'name', 'pollers'], agentConfiguration),
    connectionMode: getConnectionMode(t, agentConfiguration.connectionMode),
    type: getAgentType(t, agentConfiguration.type)
  });
