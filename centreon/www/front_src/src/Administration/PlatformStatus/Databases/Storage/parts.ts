import type { StoragePart } from '../storage';
import {
  labelAvailability,
  labelConfiguration,
  labelEventLogs,
  labelHostAvailability,
  labelMetrics,
  labelOtherTables,
  labelServiceAvailability
} from '../translatedLabels';

export const mainColor = 'bg-[#257de0] dark:bg-[#338ced]';

// Told apart by people who do not see every color, in this order, on both
// themes.
export const partColors: Record<StoragePart, string> = {
  availability: 'bg-[#00b894] dark:bg-[#00a888]',
  configuration: 'bg-[#6a4ce2] dark:bg-[#9887ef]',
  logs: 'bg-[#f47230] dark:bg-[#e76624]',
  metrics: mainColor,
  other: 'bg-[#f2a600] dark:bg-[#d28e05]'
};

export const partLabels: Record<StoragePart, string> = {
  availability: labelAvailability,
  configuration: labelConfiguration,
  logs: labelEventLogs,
  metrics: labelMetrics,
  other: labelOtherTables
};

// what the tables that keep the history hold
export const tableLabels: Record<string, string> = {
  data_bin: labelMetrics,
  log_archive_host: labelHostAvailability,
  log_archive_service: labelServiceAvailability,
  logs: labelEventLogs
};
