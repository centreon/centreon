import type { ReactElement } from 'react';

import type { EquipmentType } from '../equipmentTypes';
import { Esx, Server, Vcenter, Vm } from './Compute';
import {
  Database,
  LoadBalancer,
  OtherEquipment,
  Rack,
  Storage,
  Ups
} from './DataCentre';
import { EnvironmentSensor, EvCharger, Plc, Pump, Tank } from './Industry';
import { Firewall, Router, Switch } from './Network';
import Pod from './Pod';
import { Atm, PaymentTerminal } from './PointsOfSale';
import { AccessPoint, Antenna } from './Radio';
import type { DrawingProps } from './Scene';
import { Car, Ship, Truck } from './Vehicles';
import { Camera, Desktop, IpPhone, Laptop, Printer } from './Workplace';

export const drawings: Record<
  EquipmentType,
  (props: DrawingProps) => ReactElement
> = {
  accessPoint: AccessPoint,
  antenna: Antenna,
  atm: Atm,
  camera: Camera,
  car: Car,
  database: Database,
  desktop: Desktop,
  environmentSensor: EnvironmentSensor,
  esx: Esx,
  evCharger: EvCharger,
  firewall: Firewall,
  ipPhone: IpPhone,
  laptop: Laptop,
  loadBalancer: LoadBalancer,
  other: OtherEquipment,
  paymentTerminal: PaymentTerminal,
  plc: Plc,
  pod: Pod,
  printer: Printer,
  pump: Pump,
  rack: Rack,
  router: Router,
  server: Server,
  ship: Ship,
  storage: Storage,
  switch: Switch,
  tank: Tank,
  truck: Truck,
  ups: Ups,
  vcenter: Vcenter,
  vm: Vm
};
