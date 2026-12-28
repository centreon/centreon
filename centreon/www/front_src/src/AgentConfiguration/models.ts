import type { SelectEntry } from '@centreon/ui';

export enum AgentType {
  Telegraf = 'telegraf',
  CMA = 'centreon-agent'
}

export enum ConnectionMode {
  secure = 'secure',
  noTLS = 'no-tls',
  insecure = 'insecure'
}

export interface NamedEntity {
  id: number;
  name: string;
}

export interface Poller extends NamedEntity {
  isCentral?: boolean;
}

export interface AgentConfigurationListing extends NamedEntity {
  isAgentInitiated?: boolean;
  pollers: Array<Poller>;
  type: AgentType;
}

// A poller the listing nests under its agent, with what `Listing` adds to it.
export interface PollerRow extends Poller {
  internalListingParentId: number;
  internalListingParentRow: AgentConfigurationListing;
}

export interface Filters {
  name: string;
  poller_id: Array<SelectEntry>;
  type: Array<SelectEntry>;
}

export interface TelegrafConfiguration {
  otelPublicCertificate: string | null;
  otelCaCertificate: string | null;
  otelPrivateKey: string | null;
  confServerPort: string | number | null;
  confCertificate: string | null;
  confPrivateKey: string | null;
}

export interface HostConfiguration {
  // Missing when a former version stored none.
  id?: number;
  name?: string;
  address: string;
  port: number | null;
  pollerCaCertificate: string | null;
  pollerCaName: string | null;
  token?: Token | null;
}

export interface Token {
  creatorId: number;
  id: string;
  name: string;
}

export interface CMAConfiguration {
  port?: number | null;
  agentInitiated: boolean;
  pollerInitiated: boolean;
  otelPublicCertificate: string | null;
  otelCaCertificate: string | null;
  otelPrivateKey: string | null;
  hosts: Array<HostConfiguration>;
  tokens?: Array<Token>;
  createHostAuto?: boolean;
  // Hosts of the agent the user cannot access: an update keeps them.
  hiddenHostsCount?: number;
}

export interface TelegrafConfigurationAPI {
  otel_public_certificate: string | null;
  otel_ca_certificate: string | null;
  otel_private_key: string | null;
  conf_server_port: string | number | null;
  conf_certificate: string | null;
  conf_private_key: string | null;
}

export interface HostConfigurationToAPI {
  address: string;
  id?: number;
  port: number | null;
  poller_ca_certificate: string | null;
  poller_ca_name: string | null;
  token?: { creator_id?: number; name?: string } | null;
}

export interface CMAConfigurationAPI {
  agent_initiated: boolean;
  poller_initiated: boolean;
  otel_public_certificate: string | null;
  otel_ca_certificate: string | null;
  otel_private_key: string | null;
  hosts: Array<HostConfigurationToAPI>;
  port?: number | null;
  tokens?: Array<{ name: string; creator_id: number }>;
  create_host_auto?: boolean;
}

export interface AgentConfiguration extends NamedEntity {
  configuration: TelegrafConfiguration | CMAConfiguration;
  connectionMode: ConnectionMode;
  pollers: Array<Poller>;
  type: AgentType;
}

export interface AgentConfigurationForm {
  configuration: TelegrafConfiguration | CMAConfiguration;
  connectionMode: { id: ConnectionMode; name: string };
  // Set on an agent being edited only.
  id?: number;
  name: string;
  pollers: Array<Poller>;
  type: { id: AgentType; name: string } | null;
}

export interface AgentConfigurationAPI {
  // The parameters given tell the type of the agent.
  centreon_agent?: CMAConfigurationAPI;
  connection_mode: ConnectionMode;
  name: string;
  poller_ids: Array<number>;
  telegraf?: TelegrafConfigurationAPI;
}

export interface InstallationCommand {
  windowsScriptCommand: string;
  linuxScriptCommand: string;
}
