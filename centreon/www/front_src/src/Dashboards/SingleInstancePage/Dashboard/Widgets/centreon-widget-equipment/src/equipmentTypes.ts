import {
  labelAccessDoor,
  labelAccessPoint,
  labelAirConditioner,
  labelAntenna,
  labelAtm,
  labelBuildings,
  labelBus,
  labelCamera,
  labelCar,
  labelConveyor,
  labelDatabase,
  labelDesktop,
  labelDisplayScreen,
  labelDrone,
  labelElectricalPanel,
  labelElevator,
  labelEnergy,
  labelEnergyMeter,
  labelEnvironmentSensor,
  labelEsxHost,
  labelEvCharger,
  labelFirewall,
  labelForklift,
  labelGenerator,
  labelHealth,
  labelIndustry,
  labelInternetLink,
  labelIpPhone,
  labelLaptop,
  labelLoadBalancer,
  labelMotor,
  labelNetwork,
  labelOperatorPanel,
  labelOtherEquipment,
  labelOven,
  labelPatientMonitor,
  labelPaymentTerminal,
  labelPlane,
  labelPlc,
  labelPod,
  labelPointsOfSale,
  labelPrinter,
  labelPump,
  labelRack,
  labelRefrigeratedDisplay,
  labelRobotArm,
  labelRouter,
  labelServer,
  labelServersAndCloud,
  labelShip,
  labelSmartphone,
  labelSmokeDetector,
  labelSolarPanels,
  labelStorage,
  labelStreetLight,
  labelSwitch,
  labelTank,
  labelTapeLibrary,
  labelTrafficLight,
  labelTrain,
  labelTransformer,
  labelTransport,
  labelTruck,
  labelUps,
  labelValve,
  labelVcenter,
  labelVirtualMachine,
  labelWebsite,
  labelWindTurbine,
  labelWorkplace
} from './translatedLabels';

// The place a drawing needs to stay readable.
type Size = 'small' | 'medium' | 'wide';

interface TypeDefinition {
  label: string;
  size: Size;
}

const definitions = {
  accessDoor: { label: labelAccessDoor, size: 'medium' },
  accessPoint: { label: labelAccessPoint, size: 'small' },
  airConditioner: { label: labelAirConditioner, size: 'medium' },
  antenna: { label: labelAntenna, size: 'small' },
  atm: { label: labelAtm, size: 'medium' },
  bus: { label: labelBus, size: 'medium' },
  camera: { label: labelCamera, size: 'medium' },
  car: { label: labelCar, size: 'medium' },
  conveyor: { label: labelConveyor, size: 'medium' },
  database: { label: labelDatabase, size: 'medium' },
  desktop: { label: labelDesktop, size: 'medium' },
  displayScreen: { label: labelDisplayScreen, size: 'medium' },
  drone: { label: labelDrone, size: 'medium' },
  electricalPanel: { label: labelElectricalPanel, size: 'medium' },
  elevator: { label: labelElevator, size: 'medium' },
  energyMeter: { label: labelEnergyMeter, size: 'medium' },
  environmentSensor: { label: labelEnvironmentSensor, size: 'medium' },
  esx: { label: labelEsxHost, size: 'wide' },
  evCharger: { label: labelEvCharger, size: 'medium' },
  firewall: { label: labelFirewall, size: 'wide' },
  forklift: { label: labelForklift, size: 'medium' },
  generator: { label: labelGenerator, size: 'medium' },
  internetLink: { label: labelInternetLink, size: 'medium' },
  ipPhone: { label: labelIpPhone, size: 'medium' },
  laptop: { label: labelLaptop, size: 'medium' },
  loadBalancer: { label: labelLoadBalancer, size: 'medium' },
  motor: { label: labelMotor, size: 'medium' },
  operatorPanel: { label: labelOperatorPanel, size: 'medium' },
  other: { label: labelOtherEquipment, size: 'medium' },
  oven: { label: labelOven, size: 'medium' },
  patientMonitor: { label: labelPatientMonitor, size: 'medium' },
  paymentTerminal: { label: labelPaymentTerminal, size: 'medium' },
  plane: { label: labelPlane, size: 'medium' },
  plc: { label: labelPlc, size: 'medium' },
  pod: { label: labelPod, size: 'wide' },
  printer: { label: labelPrinter, size: 'medium' },
  pump: { label: labelPump, size: 'medium' },
  rack: { label: labelRack, size: 'medium' },
  refrigeratedDisplay: { label: labelRefrigeratedDisplay, size: 'medium' },
  robotArm: { label: labelRobotArm, size: 'medium' },
  router: { label: labelRouter, size: 'wide' },
  server: { label: labelServer, size: 'wide' },
  ship: { label: labelShip, size: 'medium' },
  smartphone: { label: labelSmartphone, size: 'medium' },
  smokeDetector: { label: labelSmokeDetector, size: 'medium' },
  solarPanels: { label: labelSolarPanels, size: 'medium' },
  storage: { label: labelStorage, size: 'medium' },
  streetLight: { label: labelStreetLight, size: 'medium' },
  switch: { label: labelSwitch, size: 'wide' },
  tank: { label: labelTank, size: 'medium' },
  tapeLibrary: { label: labelTapeLibrary, size: 'medium' },
  trafficLight: { label: labelTrafficLight, size: 'medium' },
  train: { label: labelTrain, size: 'medium' },
  transformer: { label: labelTransformer, size: 'medium' },
  truck: { label: labelTruck, size: 'medium' },
  ups: { label: labelUps, size: 'medium' },
  valve: { label: labelValve, size: 'medium' },
  vcenter: { label: labelVcenter, size: 'wide' },
  vm: { label: labelVirtualMachine, size: 'small' },
  website: { label: labelWebsite, size: 'medium' },
  windTurbine: { label: labelWindTurbine, size: 'medium' }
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
      'antenna',
      'internetLink'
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
      'website',
      'storage',
      'tapeLibrary',
      'ups',
      'rack'
    ]
  },
  {
    label: labelWorkplace,
    types: [
      'desktop',
      'laptop',
      'smartphone',
      'printer',
      'ipPhone',
      'camera',
      'displayScreen'
    ]
  },
  {
    label: labelIndustry,
    types: [
      'plc',
      'operatorPanel',
      'robotArm',
      'conveyor',
      'motor',
      'pump',
      'valve',
      'tank',
      'oven'
    ]
  },
  {
    label: labelEnergy,
    types: [
      'windTurbine',
      'solarPanels',
      'generator',
      'transformer',
      'electricalPanel',
      'energyMeter',
      'evCharger'
    ]
  },
  {
    label: labelBuildings,
    types: [
      'environmentSensor',
      'airConditioner',
      'elevator',
      'accessDoor',
      'smokeDetector',
      'streetLight'
    ]
  },
  {
    label: labelTransport,
    types: [
      'car',
      'truck',
      'bus',
      'forklift',
      'train',
      'ship',
      'plane',
      'drone',
      'trafficLight'
    ]
  },
  {
    label: labelPointsOfSale,
    types: ['paymentTerminal', 'atm', 'refrigeratedDisplay']
  },
  {
    label: labelHealth,
    types: ['patientMonitor']
  },
  {
    label: labelOtherEquipment,
    types: ['other']
  }
];

export const equipmentTypes = typeFamilies.flatMap(({ types }) => types);

// A dashboard may hold a type that this version does not know.
export const isEquipmentType = (type: unknown): type is EquipmentType =>
  (equipmentTypes as Array<unknown>).includes(type);

export const getTypeLabel = (type: EquipmentType): string =>
  definitions[type].label;

export const getSize = (type: EquipmentType): Size => definitions[type].size;
