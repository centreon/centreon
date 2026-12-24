import type { Condition, EquipmentType } from './models';
import {
  labelAccessPoint,
  labelAcknowledged,
  labelAntenna,
  labelCritical,
  labelEsxHost,
  labelFirewall,
  labelInDowntime,
  labelOk,
  labelOtherEquipment,
  labelPending,
  labelPod,
  labelRouter,
  labelServer,
  labelSwitch,
  labelUnknown,
  labelVcenter,
  labelVirtualMachine,
  labelWarning
} from './translatedLabels';

export const conditionLabels: Record<Condition, string> = {
  acknowledged: labelAcknowledged,
  critical: labelCritical,
  downtime: labelInDowntime,
  ok: labelOk,
  pending: labelPending,
  unknown: labelUnknown,
  warning: labelWarning
};

export const typeLabels: Record<EquipmentType, string> = {
  accessPoint: labelAccessPoint,
  antenna: labelAntenna,
  esx: labelEsxHost,
  firewall: labelFirewall,
  other: labelOtherEquipment,
  pod: labelPod,
  router: labelRouter,
  server: labelServer,
  switch: labelSwitch,
  vcenter: labelVcenter,
  vm: labelVirtualMachine
};
