import type { TFunction } from 'i18next';

import { AgentType, ConnectionMode } from './models';
import {
  labelCMA,
  labelInsecure,
  labelNoTLS,
  labelTelegraf,
  labelTLS
} from './translatedLabels';

interface Option<Id> {
  id: Id;
  name: string;
}

const agentTypes: Array<Option<AgentType>> = [
  { id: AgentType.Telegraf, name: labelTelegraf },
  { id: AgentType.CMA, name: labelCMA }
];

const connectionModes: Array<Option<ConnectionMode>> = [
  { id: ConnectionMode.secure, name: labelTLS },
  { id: ConnectionMode.insecure, name: labelInsecure },
  { id: ConnectionMode.noTLS, name: labelNoTLS }
];

const translate =
  <Id>(options: Array<Option<Id>>) =>
  (t: TFunction): Array<Option<Id>> =>
    options.map(({ id, name }) => ({ id, name: t(name) }));

export const getAgentTypes = translate(agentTypes);
export const getConnectionModes = translate(connectionModes);

const find =
  <Id>(getOptions: (t: TFunction) => Array<Option<Id>>) =>
  (t: TFunction, id: Id): Option<Id> =>
    getOptions(t).find((option) => option.id === id) as Option<Id>;

export const getAgentType = find(getAgentTypes);
export const getConnectionMode = find(getConnectionModes);

// The certificate fields only exist on an encrypted connection.
export const hasCertificates = (
  connectionMode?: { id: ConnectionMode } | null
): boolean =>
  !!connectionMode &&
  [ConnectionMode.secure, ConnectionMode.insecure].includes(connectionMode.id);
