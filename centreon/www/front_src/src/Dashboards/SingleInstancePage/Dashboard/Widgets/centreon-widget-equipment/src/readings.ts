import { formatMetricValueWithUnit } from '@centreon/ui';

import { getMetricSeverity } from './condition';
import type { EquipmentType } from './equipmentTypes';
import type { Equipment, Metric, MonitoredService, Reading } from './models';
import { describeMetric, getUsage } from './parts';

const formatNumber = (value: number): string =>
  Intl.NumberFormat('en', {
    maximumFractionDigits: Math.abs(value) < 100 ? 1 : 0,
    notation: Math.abs(value) >= 1e6 ? 'compact' : 'standard'
  }).format(value);

const formatMinutes = (minutes: number): string =>
  minutes < 120
    ? `${Math.round(minutes)} min`
    : `${formatNumber(minutes / 60)} h`;

const formatValue = ({ name, unit }: Metric, value: number): string => {
  if (/^(b|b\/s|bps|ms)$/i.test(unit ?? '')) {
    return formatMetricValueWithUnit({ unit: unit as string, value }) ?? '';
  }
  if (unit === '%') {
    return `${formatNumber(value)}%`;
  }
  if (unit === 's' && value >= 90) {
    return formatMinutes(value / 60);
  }
  if (/minute/i.test(name)) {
    return formatMinutes(value);
  }
  if (/^°?[CF]$/.test(unit ?? '')) {
    return `${formatNumber(value)} °${unit?.slice(-1)}`;
  }

  return [formatNumber(value), unit].filter(Boolean).join(' ');
};

// What each service measures: the metric at fault first, else its first one.
export const getReadings = (
  services: Array<MonitoredService>
): Array<Reading> =>
  services.flatMap((service) => {
    const measured = service.metrics.filter(
      ({ currentValue }) => currentValue !== null
    );

    return [
      ...measured.filter((metric) => getMetricSeverity(metric) !== 'ok'),
      ...measured.filter((metric) => getMetricSeverity(metric) === 'ok')
    ].map((metric, rank) => {
      const { condition, instance } = describeMetric(metric, service);

      return {
        condition,
        isMain: rank === 0,
        label: instance ?? service.name,
        source: `${service.name} ${metric.name}`,
        text: formatValue(metric, metric.currentValue as number),
        unit: metric.unit ?? '',
        usage: getUsage(metric),
        value: metric.currentValue as number
      };
    });
  });

type Test = (reading: Reading) => boolean;

const named =
  (pattern: RegExp): Test =>
  ({ source }) =>
    pattern.test(source);

const isTime: Test = ({ source, unit }) =>
  /^(s|m|min|h)$/.test(unit) || /minute|second/i.test(source);

const isPercentageOf =
  (pattern: RegExp): Test =>
  (reading) =>
    reading.usage !== undefined && named(pattern)(reading);

const tests = {
  altitude: named(/altitude/i),
  battery: isPercentageOf(/batter|charge/i),
  cash: isPercentageOf(/cash|cassette|banknote/i),
  // Of a request or of a link: "ms" or "s", without a battery.
  delay: ({ source, unit }) => /^m?s$/.test(unit) && !/batter/i.test(source),
  energy: ({ unit }) => /^[kMG]?Wh$/i.test(unit),
  floor: named(/floor|etage/i),
  frames: named(/\bfps\b|frames?/i),
  fuel: isPercentageOf(/fuel|batter|charge/i),
  heart: ({ source, unit }) => unit === 'bpm' || /heart|pulse/i.test(source),
  humidity: named(/humid/i),
  level: isPercentageOf(/level|fill|volume|tank/i),
  load: isPercentageOf(/load/i),
  opening: isPercentageOf(/open|position|valve/i),
  oxygen: isPercentageOf(/spo2|oxygen/i),
  power: ({ unit }) => /^[km]?(w|va)$/i.test(unit),
  pressure: ({ source, unit }) =>
    /^(m?bar|k?pa|psi)$/i.test(unit) || /pressure/i.test(source),
  rotation: ({ unit }) => /^(rpm|tr\/min)$/i.test(unit),
  runtime: (reading) =>
    isTime(reading) && named(/batter|runtime|remaining/i)(reading),
  sessions: named(/(sessions?|connections?)([._]|$)/i),
  slots: isPercentageOf(/tape|slot|cartridge/i),
  speed: ({ source, unit }) =>
    /^(kn|kts?|km\/h|mph)$/i.test(unit) || /speed/i.test(source),
  supply: isPercentageOf(/toner|cartridge|supply|supplies|marker|\bink\b/i),
  temperature: ({ source, unit }) =>
    /^°?[CF]$/.test(unit) || /temperature/i.test(source),
  trafficIn: isPercentageOf(/traffic[._]in(?![a-z])|download/i),
  trafficOut: isPercentageOf(/traffic[._]out(?![a-z])|upload/i),
  vibration: ({ source, unit }) => unit === 'mm/s' || /vibration/i.test(source),
  wind: named(/wind/i)
} satisfies Record<string, Test>;

export type ReadingKind = keyof typeof tests;

export const findReadings = (
  { readings }: Equipment,
  kind: ReadingKind
): Array<Reading> => readings.filter(tests[kind]);

export const findReading = (
  equipment: Equipment,
  kind: ReadingKind
): Reading | undefined => equipment.readings.find(tests[kind]);

// One line for each service, the problems first.
export const getMainReadings = (
  { readings }: Equipment,
  count: number
): Array<Reading> => {
  const main = readings.filter(({ isMain }) => isMain);

  return [
    ...main.filter(({ condition }) => condition !== 'ok'),
    ...main.filter(({ condition }) => condition === 'ok')
  ].slice(0, count);
};

// The readings of these kinds if they are measured, completed with the others.
export const pickReadings = (
  equipment: Equipment,
  kinds: Array<ReadingKind>,
  count: number
): Array<Reading> => {
  const wanted = kinds
    .map((kind) => findReading(equipment, kind))
    .filter((reading) => reading !== undefined);
  const others = getMainReadings(equipment, Number.POSITIVE_INFINITY);

  return [...new Set([...wanted, ...others])].slice(0, count);
};

// The figure that sums up each type, when it is monitored.
const typicalKinds: Partial<Record<EquipmentType, ReadingKind>> = {
  airConditioner: 'temperature',
  camera: 'frames',
  car: 'fuel',
  conveyor: 'speed',
  drone: 'battery',
  elevator: 'floor',
  energyMeter: 'power',
  environmentSensor: 'temperature',
  evCharger: 'power',
  forklift: 'battery',
  generator: 'fuel',
  internetLink: 'delay',
  laptop: 'battery',
  loadBalancer: 'sessions',
  motor: 'rotation',
  oven: 'temperature',
  patientMonitor: 'heart',
  plane: 'altitude',
  pump: 'pressure',
  refrigeratedDisplay: 'temperature',
  ship: 'speed',
  smartphone: 'battery',
  solarPanels: 'power',
  streetLight: 'power',
  tank: 'level',
  tapeLibrary: 'slots',
  train: 'speed',
  transformer: 'temperature',
  truck: 'temperature',
  ups: 'battery',
  valve: 'opening',
  website: 'delay',
  windTurbine: 'power'
};

export const getTypicalText = (equipment: Equipment): string | undefined => {
  const kind = typicalKinds[equipment.type];
  const typical = kind && findReading(equipment, kind);
  const [main] = getMainReadings(equipment, 1);

  return typical?.text ?? (main && `${main.label} ${main.text}`);
};
