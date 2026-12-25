import type { TFunction } from 'i18next';

import { isProblem } from './condition';
import type { Equipment } from './models';
import { getTypicalText } from './readings';
import {
  labelClients,
  labelContainers,
  labelDatastores,
  labelDisks,
  labelDown,
  labelPorts,
  labelSessions,
  labelVmsOnAndOff
} from './translatedLabels';

// What to know first: the problem if there is one, a figure otherwise.
export const getSummary = (
  equipment: Equipment,
  t: TFunction
): string | undefined => {
  const { host, parts, problems, type } = equipment;

  if (isProblem(host.status)) {
    return t(labelDown);
  }
  if (problems.length > 0) {
    return problems.length > 1
      ? `${problems[0].name} +${problems.length - 1}`
      : problems[0].name;
  }

  const count = (label: string, value?: number): string | undefined =>
    value ? t(label, { count: value }) : undefined;

  switch (type) {
    case 'accessPoint':
      return count(labelClients, parts.clients);
    case 'antenna':
      return parts.signal && `${parts.signal.value} ${parts.signal.unit}`;
    case 'firewall':
      return (
        count(labelSessions, parts.sessions) ??
        count(labelPorts, parts.ports.length)
      );
    case 'router':
    case 'switch':
      return count(labelPorts, parts.ports.length);
    case 'server':
      return count(labelDisks, parts.disks.length);
    case 'vcenter':
      return count(labelDatastores, parts.disks.length);
    case 'pod':
      return count(labelContainers, parts.containers.length);
    case 'esx':
      return parts.vms && t(labelVmsOnAndOff, { ...parts.vms });
    case 'vm':
      return undefined;
    default:
      return getTypicalText(equipment);
  }
};
