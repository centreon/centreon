const day = 24 * 3600 * 1000;
const megabyte = 1024 * 1024;

const getMidnight = (): number => new Date().setUTCHours(0, 0, 0, 0);

interface Options {
  aheadDays?: number;
  // of the days held, the newest first, when they are not all alike
  sizes?: Array<number>;
  // in the partition that takes what no day does
  restRows?: number;
  size: number;
}

// Ten days of history, today included, and the days that are ready.
export const buildPartitions = ({
  aheadDays = 10,
  restRows = 0,
  size,
  sizes = []
}: Options): Array<object> => {
  const pastDays = 10;

  return [
    ...Array.from({ length: pastDays + aheadDays }, (_, index) => {
      const end = new Date(getMidnight() + (index - pastDays + 2) * day);
      const heldSize = sizes[pastDays - 1 - index] ?? size;

      return {
        data_size: index < pastDays ? heldSize : 16384,
        ends_at: end.toISOString(),
        index_size: index < pastDays ? heldSize / 2 : 16384,
        name: `p${end.toISOString().slice(0, 10).replaceAll('-', '')}`,
        row_count: index < pastDays ? 270000 : 0
      };
    }),
    {
      data_size: 16384,
      index_size: 16384,
      name: 'pmax',
      row_count: restRows
    }
  ];
};

const buildTable = (name: string, size: number): object => ({
  is_cleaning_late: false,
  name,
  partitions: buildPartitions({ size }),
  prepared_until: new Date(getMidnight() + 10 * day).toISOString(),
  retention_in_days: 365,
  state: 'up_to_date'
});

export const healthyTables = [
  buildTable('data_bin', 20 * megabyte),
  buildTable('logs', megabyte),
  buildTable('log_archive_host', 16384),
  buildTable('log_archive_service', 65536)
];

const buildStoredTable = (name: string, size: number): object => ({
  data_size: size,
  free_size: 0,
  index_size: size / 2,
  name,
  row_count: 2700000
});

export const healthyDatabases = {
  databases: [
    {
      name: 'centreon_storage',
      role: 'monitoring',
      tables: [
        buildStoredTable('data_bin', 200 * megabyte),
        buildStoredTable('logs', 10 * megabyte),
        buildStoredTable('resources', 2 * megabyte),
        ...Array.from({ length: 10 }, (_, index) =>
          buildStoredTable(`small_${index}`, 16384)
        )
      ]
    },
    {
      name: 'centreon',
      role: 'configuration',
      tables: [buildStoredTable('host', 4 * megabyte)]
    }
  ],
  partitioned_tables: healthyTables,
  servers: [
    {
      connection_count: 22,
      engine: 'MariaDB',
      highest_connection_count: 44,
      max_connection_count: 151,
      memory_hit_rate: 0.998,
      memory_size: 128 * megabyte,
      roles: ['configuration', 'monitoring'],
      started_at: '2026-11-25T08:00:00+00:00',
      version: '11.8.10'
    }
  ]
};
