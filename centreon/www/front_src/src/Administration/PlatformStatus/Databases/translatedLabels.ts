export const labelAllCleaned =
  'Every table is split by day, and cleaned on time.';
export const labelAllTables = 'Show all the tables ({{total}})';
export const labelAvailability = 'Availability';
export const labelBiggestTables = 'Biggest tables';
export const labelBusiestServerConnections =
  'Connections in use, on the busiest server';
export const labelCleaningLate =
  'These tables still hold days older than their retention';
export const labelCleaningLateHelp =
  'The nightly cleaning does not follow the configuration. If the retention has just changed, the next one applies it. Otherwise, look for an error in its log:';
export const labelConfiguration = 'Configuration';
export const labelConfigurationServer = 'Configuration database server';
export const labelConnections = 'Connections';
export const labelConnectionsUsed = 'Connections in use';
export const labelCountOutOfTotal = '{{value}} out of {{total}}';
export const labelData = 'Data';
export const labelDatabase = 'Database';
export const labelDatabaseServer = 'Database server';
export const labelDatabases = 'Databases';
export const labelDatabasesDescription =
  'Size of the databases, and health of the tables that keep the history';
export const labelDatabasesLoadFailed =
  'The status of the databases could not be loaded.';
export const labelDay = 'Day';
export const labelDays = 'day';
export const labelDaysHeld = 'Days held';
export const labelEstimates =
  'The sizes and the numbers of rows are estimates of the database server.';
export const labelEventLogs = 'Event logs';
export const labelExpectedSize = 'Expected size at full retention';
export const labelFewerTables = 'Show fewer tables';
export const labelHighestConnections =
  'Up to {{highest}} at once since it started';
export const labelHistory = 'History, day by day';
export const labelHostAvailability = 'Host availability';
export const labelIndexes = 'Indexes';
export const labelKeepsEverything = 'Unlimited';
export const labelLastPartition = 'Days without a partition';
export const labelLate = 'Fewer days are ready than there should be';
export const labelLateHelp =
  'If the number of days to prepare has just changed, the next nightly partitioning adds them. Otherwise, it missed at least a day: when no day is left, the new data piles up in a single partition that cannot be cleaned. Look for an error in its log:';
export const labelMemory = 'Reads served from memory';
export const labelMemorySize = 'Memory for the data: {{size}}';
export const labelMetrics = 'Metrics';
export const labelNeverCleaned = 'These tables are never cleaned';
export const labelNeverCleanedHelp =
  'Their retention is not set, so they grow without limit. Set it in the parameters of the performance data.';
export const labelNewDataPerDay = 'New data per day';
export const labelNotPartitioned = 'These tables are not split by day';
export const labelNotPartitionedHelp =
  'They are cleaned row by row: it is slow, and it gives no space back to the disk. Split each of them, with its name, when the platform is quiet. The table is copied: this takes as much free space as it does, and leaves a table that ends with _old, to delete once the new one is checked:';
export const labelOldestDay = 'Oldest day';
export const labelOpenRetentionSettings = 'Open the retention settings';
export const labelOtherTables = 'Other monitoring tables';
export const labelPartitionsChart =
  'Size of each day of {{table}}, from the oldest to the newest';
export const labelProblem = 'To check';
export const labelReadyUntil = 'Ready until';
export const labelRefreshFailed =
  'The last refresh failed: these figures are not the latest.';
export const labelRetention = 'Retention';
export const labelRows = 'Rows';
export const labelRunningSince = 'Running since {{date}}';
export const labelServiceAvailability = 'Service availability';
export const labelShowDays = 'Show the days in a table';
export const labelShowHistory = 'Show the chart';
export const labelSize = 'Size';
export const labelStopped = 'No partition is left for the new data';
export const labelStoppedHelp =
  'The nightly partitioning does not run anymore: the new data piles up in a single partition that cannot be cleaned. Look for an error in its log:';
export const labelStorage = 'Storage';
export const labelStoredInTables = '{{total}} tables';
export const labelTable = 'Table';
export const labelToday = 'Today';
export const labelTodayInProgress = 'Today, in progress';
export const labelTotalSize = 'Total size';
export const labelUnused = 'Unused';
export const labelUnusedSpace = 'Allocated on the disk and not used: {{size}}';
export const labelUpcoming = 'Ready for the next days';
export const labelUpToDate = 'Up to date';
