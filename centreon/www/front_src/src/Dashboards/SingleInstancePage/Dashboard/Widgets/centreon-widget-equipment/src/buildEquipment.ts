import {
  compareConditions,
  getCondition,
  getWorstCondition,
  isProblem
} from './condition';
import type {
  Equipment,
  EquipmentType,
  Host,
  MonitoredService,
  PanelOptions,
  Service,
  ServiceMetrics
} from './models';
import { getParts } from './parts';
import { recognizeType } from './recognize';

interface BuildEquipmentProps {
  equipmentType: PanelOptions['equipmentType'];
  hosts: Array<Host>;
  serviceMetrics: Array<ServiceMetrics>;
  services: Array<Service>;
}

export const buildEquipment = ({
  equipmentType = 'auto',
  hosts,
  serviceMetrics,
  services
}: BuildEquipmentProps): Array<Equipment> => {
  const metricsById = new Map(
    serviceMetrics.map(({ id, metrics }) => [id, metrics])
  );
  const servicesByHost = new Map<number, Array<MonitoredService>>();

  for (const service of services) {
    if (service.hostId !== undefined) {
      servicesByHost.set(service.hostId, [
        ...(servicesByHost.get(service.hostId) ?? []),
        { ...service, metrics: metricsById.get(service.id) ?? [] }
      ]);
    }
  }

  return hosts.map((host) => {
    const hostServices = servicesByHost.get(host.id) ?? [];

    return {
      condition: getWorstCondition([
        getCondition(host),
        ...hostServices
          .filter(({ status }) => isProblem(status))
          .map(getCondition)
      ]),
      host,
      parts: getParts(hostServices),
      problems: hostServices
        .filter(({ status }) => isProblem(status))
        .sort((a, b) => compareConditions(getCondition(a), getCondition(b))),
      services: hostServices,
      type:
        equipmentType === 'auto'
          ? recognizeType(host, hostServices)
          : equipmentType
    };
  });
};

const typeOrder: Array<EquipmentType> = [
  'router',
  'firewall',
  'switch',
  'server',
  'vcenter',
  'esx',
  'pod',
  'vm',
  'accessPoint',
  'antenna',
  'other'
];

// By type, then by name as the API sorts them: the order does not depend on
// the state, so that an equipment stays where it is.
export const sortByType = (equipment: Array<Equipment>): Array<Equipment> =>
  [...equipment].sort(
    (a, b) => typeOrder.indexOf(a.type) - typeOrder.indexOf(b.type)
  );
