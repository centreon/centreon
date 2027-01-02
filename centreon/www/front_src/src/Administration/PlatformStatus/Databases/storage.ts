import type { Databases, Partition, PartitionedTable } from './models';

const day = 24 * 3600 * 1000;
const daysToAverage = 7;

// what the sizes are shown by, in the order of the chart
export const storageParts = [
  'metrics',
  'logs',
  'availability',
  'other',
  'configuration'
] as const;

export type StoragePart = (typeof storageParts)[number];

const partByTable: Record<string, StoragePart> = {
  data_bin: 'metrics',
  log_archive_host: 'availability',
  log_archive_service: 'availability',
  logs: 'logs'
};

export const getSize = ({
  dataSize,
  indexSize
}: {
  dataSize: number;
  indexSize: number;
}): number => dataSize + indexSize;

const sum = (values: Array<number>): number =>
  values.reduce((total, value) => total + value, 0);

export const getStorageParts = ({
  databases
}: Databases): Record<StoragePart, number> => {
  const parts = {
    availability: 0,
    configuration: 0,
    logs: 0,
    metrics: 0,
    other: 0
  };
  databases.forEach(({ role, tables }) => {
    tables.forEach((table) => {
      const part =
        role === 'configuration'
          ? 'configuration'
          : (partByTable[table.name] ?? 'other');
      parts[part] += getSize(table);
    });
  });

  return parts;
};

export const getFreeSize = ({ databases }: Databases): number =>
  sum(
    databases.flatMap(({ tables }) => tables.map(({ freeSize }) => freeSize))
  );

const getEnd = ({ endsAt }: Partition): number =>
  endsAt === null ? Number.POSITIVE_INFINITY : new Date(endsAt).getTime();

// the days that are over, without those to come
export const getPastPartitions = (
  { partitions }: PartitionedTable,
  now: number
): Array<Partition> =>
  partitions.filter((partition) => getEnd(partition) <= now);

// What a table takes in a day, on average over its last week: null when no day
// of this week is known.
export const getDailySize = (
  table: PartitionedTable,
  now: number
): number | null => {
  const days = getPastPartitions(table, now).filter(
    (partition) => getEnd(partition) > now - (daysToAverage + 1) * day
  );

  return days.length === 0 ? null : sum(days.map(getSize)) / days.length;
};

interface Growth {
  dailySize: number | null;
  // once every table holds as many days as it may: null when it cannot tell
  expectedSize: number | null;
}

// Where the storage goes at the pace of the last week.
export const getGrowth = (databases: Databases, now: number): Growth => {
  const { partitionedTables } = databases;
  const total = sum(Object.values(getStorageParts(databases)));
  const dailySizes = partitionedTables.map((table) => ({
    dailySize: getDailySize(table, now),
    table
  }));
  const known = dailySizes.flatMap(({ dailySize }) =>
    dailySize === null ? [] : [dailySize]
  );
  const isExpectedSizeKnown = dailySizes.every(
    ({ dailySize, table }) =>
      dailySize !== null && table.retentionInDays !== null
  );

  return {
    dailySize: known.length === 0 ? null : sum(known),
    expectedSize:
      known.length > 0 && isExpectedSizeKnown
        ? sum(
            dailySizes.map(
              ({ dailySize, table }) =>
                (dailySize ?? 0) * (table.retentionInDays ?? 0) -
                sum(table.partitions.map(getSize))
            )
          ) + total
        : null
  };
};
