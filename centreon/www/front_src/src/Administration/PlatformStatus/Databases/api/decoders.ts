import { JsonDecoder } from 'ts.data.json';

import { nullable } from '../../api/decoders';
import {
  type Database,
  type DatabaseRole,
  type DatabaseServer,
  type Databases,
  type DatabaseTable,
  databaseRoles,
  type Partition,
  type PartitionedTable,
  type PartitioningState,
  partitioningStates
} from '../models';

const roleDecoder = JsonDecoder.oneOf<DatabaseRole>(
  databaseRoles.map((role) => JsonDecoder.isExactly(role)),
  'Database role'
);

const serverDecoder = JsonDecoder.object<DatabaseServer>(
  {
    connectionCount: JsonDecoder.number,
    engine: JsonDecoder.string,
    highestConnectionCount: JsonDecoder.number,
    maxConnectionCount: JsonDecoder.number,
    memoryHitRate: nullable(JsonDecoder.number),
    memorySize: JsonDecoder.number,
    roles: JsonDecoder.array(roleDecoder, 'Database roles'),
    startedAt: JsonDecoder.string,
    version: JsonDecoder.string
  },
  'Database server',
  {
    connectionCount: 'connection_count',
    highestConnectionCount: 'highest_connection_count',
    maxConnectionCount: 'max_connection_count',
    memoryHitRate: 'memory_hit_rate',
    memorySize: 'memory_size',
    startedAt: 'started_at'
  }
);

const tableDecoder = JsonDecoder.object<DatabaseTable>(
  {
    dataSize: JsonDecoder.number,
    freeSize: JsonDecoder.number,
    indexSize: JsonDecoder.number,
    name: JsonDecoder.string,
    rowCount: JsonDecoder.number
  },
  'Database table',
  {
    dataSize: 'data_size',
    freeSize: 'free_size',
    indexSize: 'index_size',
    rowCount: 'row_count'
  }
);

const databaseDecoder = JsonDecoder.object<Database>(
  {
    name: JsonDecoder.string,
    role: roleDecoder,
    tables: JsonDecoder.array(tableDecoder, 'Database tables')
  },
  'Database'
);

const partitionDecoder = JsonDecoder.object<Partition>(
  {
    dataSize: JsonDecoder.number,
    endsAt: nullable(JsonDecoder.string),
    indexSize: JsonDecoder.number,
    name: JsonDecoder.string,
    rowCount: JsonDecoder.number
  },
  'Partition',
  {
    dataSize: 'data_size',
    endsAt: 'ends_at',
    indexSize: 'index_size',
    rowCount: 'row_count'
  }
);

const partitionedTableDecoder = JsonDecoder.object<PartitionedTable>(
  {
    isCleaningLate: JsonDecoder.boolean,
    name: JsonDecoder.string,
    partitions: JsonDecoder.array(partitionDecoder, 'Partitions'),
    preparedUntil: nullable(JsonDecoder.string),
    retentionInDays: nullable(JsonDecoder.number),
    state: JsonDecoder.oneOf<PartitioningState>(
      partitioningStates.map((state) => JsonDecoder.isExactly(state)),
      'Partitioning state'
    )
  },
  'Partitioned table',
  {
    isCleaningLate: 'is_cleaning_late',
    preparedUntil: 'prepared_until',
    retentionInDays: 'retention_in_days'
  }
);

export const databasesDecoder = JsonDecoder.object<Databases>(
  {
    databases: JsonDecoder.array(databaseDecoder, 'Databases'),
    partitionedTables: JsonDecoder.array(
      partitionedTableDecoder,
      'Partitioned tables'
    ),
    servers: JsonDecoder.array(serverDecoder, 'Database servers')
  },
  'Status of the databases',
  { partitionedTables: 'partitioned_tables' }
);
