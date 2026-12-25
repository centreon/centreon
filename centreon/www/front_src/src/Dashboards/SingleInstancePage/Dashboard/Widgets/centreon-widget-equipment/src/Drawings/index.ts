import type { ReactElement } from 'react';

import type { EquipmentType } from '../equipmentTypes';
import {
  AccessDoor,
  AirConditioner,
  Elevator,
  RefrigeratedDisplay,
  SmokeDetector,
  StreetLight
} from './Buildings';
import { Esx, Server, Vcenter, Vm } from './Compute';
import {
  Database,
  LoadBalancer,
  OtherEquipment,
  Rack,
  Storage,
  Ups
} from './DataCentre';
import {
  ElectricalPanel,
  EnergyMeter,
  Generator,
  SolarPanels,
  Transformer,
  WindTurbine
} from './Energy';
import {
  Conveyor,
  Motor,
  OperatorPanel,
  Oven,
  RobotArm,
  Valve
} from './Factory';
import { EnvironmentSensor, EvCharger, Plc, Pump, Tank } from './Industry';
import { Firewall, Router, Switch } from './Network';
import Pod from './Pod';
import { Atm, PaymentTerminal } from './PointsOfSale';
import { AccessPoint, Antenna } from './Radio';
import type { DrawingProps } from './Scene';
import {
  DisplayScreen,
  InternetLink,
  PatientMonitor,
  Smartphone,
  TapeLibrary,
  Website
} from './Services';
import { Bus, Drone, Forklift, Plane, TrafficLight, Train } from './Transport';
import { Car, Ship, Truck } from './Vehicles';
import { Camera, Desktop, IpPhone, Laptop, Printer } from './Workplace';

export const drawings: Record<
  EquipmentType,
  (props: DrawingProps) => ReactElement
> = {
  accessDoor: AccessDoor,
  accessPoint: AccessPoint,
  airConditioner: AirConditioner,
  antenna: Antenna,
  atm: Atm,
  bus: Bus,
  camera: Camera,
  car: Car,
  conveyor: Conveyor,
  database: Database,
  desktop: Desktop,
  displayScreen: DisplayScreen,
  drone: Drone,
  electricalPanel: ElectricalPanel,
  elevator: Elevator,
  energyMeter: EnergyMeter,
  environmentSensor: EnvironmentSensor,
  esx: Esx,
  evCharger: EvCharger,
  firewall: Firewall,
  forklift: Forklift,
  generator: Generator,
  internetLink: InternetLink,
  ipPhone: IpPhone,
  laptop: Laptop,
  loadBalancer: LoadBalancer,
  motor: Motor,
  operatorPanel: OperatorPanel,
  other: OtherEquipment,
  oven: Oven,
  patientMonitor: PatientMonitor,
  paymentTerminal: PaymentTerminal,
  plane: Plane,
  plc: Plc,
  pod: Pod,
  printer: Printer,
  pump: Pump,
  rack: Rack,
  refrigeratedDisplay: RefrigeratedDisplay,
  robotArm: RobotArm,
  router: Router,
  server: Server,
  ship: Ship,
  smartphone: Smartphone,
  smokeDetector: SmokeDetector,
  solarPanels: SolarPanels,
  storage: Storage,
  streetLight: StreetLight,
  switch: Switch,
  tank: Tank,
  tapeLibrary: TapeLibrary,
  trafficLight: TrafficLight,
  train: Train,
  transformer: Transformer,
  truck: Truck,
  ups: Ups,
  valve: Valve,
  vcenter: Vcenter,
  vm: Vm,
  website: Website,
  windTurbine: WindTurbine
};
