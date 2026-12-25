import {
  compareConditions,
  getCondition,
  getWorstCondition,
  isProblem
} from './condition';
import { equipmentTypes, isEquipmentType } from './equipmentTypes';
import type {
  Equipment,
  Host,
  MonitoredService,
  PanelOptions,
  Service,
  ServiceMetrics
} from './models';
import { getParts } from './parts';
import { getReadings } from './readings';
import { recognizeType } from './recognize';

interface BuildEquipmentProps {
  equipmentType: PanelOptions['equipmentType'];
  hostTypes?: PanelOptions['hostTypes'];
  hosts: Array<Host>;
  serviceMetrics: Array<ServiceMetrics>;
  services: Array<Service>;
}

export const buildEquipment = ({
  equipmentType,
  hostTypes,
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
    const recognizedType = recognizeType(host, hostServices);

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
      readings: getReadings(hostServices),
      recognizedType,
      services: hostServices,
      type:
        [hostTypes?.[host.id], equipmentType].find(isEquipmentType) ??
        recognizedType
    };
  });
};

// By type, then by name as the API sorts them: the order does not depend on
// the state, so that an equipment stays where it is.
export const sortByType = (equipment: Array<Equipment>): Array<Equipment> =>
  [...equipment].sort(
    (a, b) => equipmentTypes.indexOf(a.type) - equipmentTypes.indexOf(b.type)
  );
