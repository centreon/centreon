import type { ReactElement } from 'react';

import type { Equipment, EquipmentType } from '../models';
import { Esx, Server, Vcenter, Vm } from './Compute';
import { Firewall, Router, Switch } from './Network';
import Pod from './Pod';
import { AccessPoint, Antenna, OtherEquipment } from './Radio';

export const drawings: Record<
  EquipmentType,
  (props: { equipment: Equipment }) => ReactElement
> = {
  accessPoint: AccessPoint,
  antenna: Antenna,
  esx: Esx,
  firewall: Firewall,
  other: OtherEquipment,
  pod: Pod,
  router: Router,
  server: Server,
  switch: Switch,
  vcenter: Vcenter,
  vm: Vm
};

const smallTypes: Array<EquipmentType> = [
  'accessPoint',
  'antenna',
  'other',
  'vm'
];

export const isSmall = (type: EquipmentType): boolean =>
  smallTypes.includes(type);
