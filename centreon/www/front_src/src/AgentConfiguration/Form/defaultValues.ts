import type { TFunction } from 'i18next';

import {
  type AgentConfigurationForm,
  AgentType,
  type CMAConfiguration,
  ConnectionMode,
  type HostConfiguration,
  type TelegrafConfiguration
} from '../models';
import { getConnectionMode } from '../options';

export const defaultCMAPort = 4317;
const defaultTelegrafPort = 1443;

const certificates = {
  otelCaCertificate: null,
  otelPrivateKey: '',
  otelPublicCertificate: ''
};

const defaultTelegrafConfiguration: TelegrafConfiguration = {
  ...certificates,
  confCertificate: '',
  confPrivateKey: '',
  confServerPort: defaultTelegrafPort
};

const defaultCMAConfiguration: CMAConfiguration = {
  ...certificates,
  agentInitiated: true,
  hosts: [],
  pollerInitiated: false,
  port: defaultCMAPort
};

export const getDefaultConfiguration = (
  type: AgentType
): AgentConfigurationForm['configuration'] =>
  type === AgentType.Telegraf
    ? defaultTelegrafConfiguration
    : defaultCMAConfiguration;

export const getDefaultValues = (t: TFunction): AgentConfigurationForm => ({
  configuration: defaultCMAConfiguration,
  connectionMode: getConnectionMode(t, ConnectionMode.secure),
  name: '',
  pollers: [],
  type: null
});

// A host the user has yet to fill in: its port is empty until then.
export const emptyHost = {
  address: '',
  pollerCaCertificate: '',
  pollerCaName: '',
  port: '',
  token: null
} as unknown as HostConfiguration;
