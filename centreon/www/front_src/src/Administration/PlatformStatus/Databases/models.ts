// every size is in bytes

export const databaseRoles = ['configuration', 'monitoring'] as const;

export type DatabaseRole = (typeof databaseRoles)[number];

export interface DatabaseServer {
  connectionCount: number;
  engine: string;
  highestConnectionCount: number;
  maxConnectionCount: number;
  // from 0 to 1, null before any read
  memoryHitRate: number | null;
  memorySize: number;
  roles: Array<DatabaseRole>;
  startedAt: string;
  version: string;
}

export interface DatabaseTable {
  dataSize: number;
  // allocated on the disk, and not used
  freeSize: number;
  indexSize: number;
  name: string;
  rowCount: number;
}

export interface Database {
  name: string;
  role: DatabaseRole;
  tables: Array<DatabaseTable>;
}

export const partitioningStates = [
  'late',
  'not_partitioned',
  'stopped',
  'up_to_date'
] as const;

export type PartitioningState = (typeof partitioningStates)[number];

export interface Partition {
  dataSize: number;
  // the end of the day it holds, null for the last one: it takes what no day does
  endsAt: string | null;
  indexSize: number;
  name: string;
  rowCount: number;
}

export interface PartitionedTable {
  // whether it still holds days that are older than its retention
  isCleaningLate: boolean;
  name: string;
  // from the oldest to the newest
  partitions: Array<Partition>;
  preparedUntil: string | null;
  // null when its data is never dropped
  retentionInDays: number | null;
  state: PartitioningState;
}

export interface Databases {
  databases: Array<Database>;
  partitionedTables: Array<PartitionedTable>;
  servers: Array<DatabaseServer>;
}
