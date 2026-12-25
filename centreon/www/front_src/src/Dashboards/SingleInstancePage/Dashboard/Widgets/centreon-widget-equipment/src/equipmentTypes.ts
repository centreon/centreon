import {
  labelAccessPoint,
  labelAntenna,
  labelAtm,
  labelCamera,
  labelCar,
  labelDatabase,
  labelDesktop,
  labelEnvironmentSensor,
  labelEsxHost,
  labelEvCharger,
  labelFirewall,
  labelIndustry,
  labelIpPhone,
  labelLaptop,
  labelLoadBalancer,
  labelNetwork,
  labelOtherEquipment,
  labelPaymentTerminal,
  labelPlc,
  labelPod,
  labelPointsOfSale,
  labelPrinter,
  labelPump,
  labelRack,
  labelRouter,
  labelServer,
  labelServersAndCloud,
  labelShip,
  labelStorage,
  labelSwitch,
  labelTank,
  labelTruck,
  labelUps,
  labelVcenter,
  labelVehicles,
  labelVirtualMachine,
  labelWorkplace
} from './translatedLabels';

// The place a drawing needs to stay readable.
type Size = 'small' | 'medium' | 'wide';

interface TypeDefinition {
  label: string;
  size: Size;
}

const definitions = {
  accessPoint: { label: labelAccessPoint, size: 'small' },
  antenna: { label: labelAntenna, size: 'small' },
  atm: { label: labelAtm, size: 'medium' },
  camera: { label: labelCamera, size: 'medium' },
  car: { label: labelCar, size: 'medium' },
  database: { label: labelDatabase, size: 'medium' },
  desktop: { label: labelDesktop, size: 'medium' },
  environmentSensor: { label: labelEnvironmentSensor, size: 'medium' },
  esx: { label: labelEsxHost, size: 'wide' },
  evCharger: { label: labelEvCharger, size: 'medium' },
  firewall: { label: labelFirewall, size: 'wide' },
  ipPhone: { label: labelIpPhone, size: 'medium' },
  laptop: { label: labelLaptop, size: 'medium' },
  loadBalancer: { label: labelLoadBalancer, size: 'medium' },
  other: { label: labelOtherEquipment, size: 'medium' },
  paymentTerminal: { label: labelPaymentTerminal, size: 'medium' },
  plc: { label: labelPlc, size: 'medium' },
  pod: { label: labelPod, size: 'wide' },
  printer: { label: labelPrinter, size: 'medium' },
  pump: { label: labelPump, size: 'medium' },
  rack: { label: labelRack, size: 'medium' },
  router: { label: labelRouter, size: 'wide' },
  server: { label: labelServer, size: 'wide' },
  ship: { label: labelShip, size: 'medium' },
  storage: { label: labelStorage, size: 'medium' },
  switch: { label: labelSwitch, size: 'wide' },
  tank: { label: labelTank, size: 'medium' },
  truck: { label: labelTruck, size: 'medium' },
  ups: { label: labelUps, size: 'medium' },
  vcenter: { label: labelVcenter, size: 'wide' },
  vm: { label: labelVirtualMachine, size: 'small' }
} satisfies Record<string, TypeDefinition>;

export type EquipmentType = keyof typeof definitions;

// In the order they are listed and drawn in.
export const typeFamilies: Array<{
  label: string;
  types: Array<EquipmentType>;
}> = [
  {
    label: labelNetwork,
    types: [
      'router',
      'firewall',
      'loadBalancer',
      'switch',
      'accessPoint',
      'antenna'
    ]
  },
  {
    label: labelServersAndCloud,
    types: [
      'server',
      'vcenter',
      'esx',
      'pod',
      'vm',
      'database',
      'storage',
      'ups',
      'rack'
    ]
  },
  {
    label: labelWorkplace,
    types: ['desktop', 'laptop', 'printer', 'ipPhone', 'camera']
  },
  {
    label: labelIndustry,
    types: ['plc', 'pump', 'tank', 'environmentSensor', 'evCharger']
  },
  { label: labelVehicles, types: ['car', 'truck', 'ship'] },
  { label: labelPointsOfSale, types: ['paymentTerminal', 'atm'] },
  { label: labelOtherEquipment, types: ['other'] }
];

export const equipmentTypes = typeFamilies.flatMap(({ types }) => types);

// A dashboard may hold a type that this version does not know.
export const isEquipmentType = (type: unknown): type is EquipmentType =>
  (equipmentTypes as Array<unknown>).includes(type);

export const getTypeLabel = (type: EquipmentType): string =>
  definitions[type].label;

export const getSize = (type: EquipmentType): Size => definitions[type].size;
