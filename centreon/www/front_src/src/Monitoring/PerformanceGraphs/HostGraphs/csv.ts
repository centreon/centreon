/**
 * The CSV export of a chart, built from the series it draws: `;`-separated as the legacy Centreon exports, quoted as
 * RFC 4180 says, one row per time, after a UTF-8 byte order mark.
 */
import type { LineChartData } from '@centreon/ui';

import type { HostGraphData } from './useHostGraphData';

const separator = ';';
const lineBreak = '\r\n';
/** Without it, Excel reads the file in the legacy code page of the system: "°C" or accented names come out garbled. */
export const byteOrderMark = '\uFEFF';

/**
 * What a spreadsheet may read as the start of a formula: at the start of the cell, or after a "," or ";" it may split
 * the cell on, as Excel does on "," in some locales.
 */
const formulaStart = /(^|[,;])([=+\-@\t\r])/g;

/**
 * A cell of text: a `'` before each formula start keeps every part a spreadsheet may split it into as text, then
 * quoted as RFC 4180 says when it holds a separator, a quote or a line break.
 */
export const toTextCell = (value: string): string => {
  const text = value.replace(formulaStart, "$1'$2");

  return /[",;\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
};

/** A value as a spreadsheet reads a number, with a dot and no thousands separator; empty when missing. */
export const toNumberCell = (value: number | null | undefined): string =>
  typeof value === 'number' && Number.isFinite(value) ? String(value) : '';

/** The header of a series: its legend, then its unit if it has one, as in "traffic_in (b/s)". */
const toColumnName = ({
  legend,
  unit
}: {
  legend: string;
  unit: string;
}): string => (unit ? `${legend} (${unit})` : legend);

/** The time of a row as a date; null when it cannot be read. */
const toDate = (time: string): Date | null => {
  const date = new Date(time);

  return Number.isNaN(date.getTime()) ? null : date;
};

/**
 * "Time" in ISO 8601 UTC, written as is since it holds no formula start, then one column per series in the order of
 * the chart. Throws on a time that cannot be read, naming its row, rather than leave the row out.
 */
export const toCsv = ({ metrics, times }: LineChartData): string => {
  const header = ['Time', ...metrics.map(toColumnName)].map(toTextCell);
  const rows = times.map((time, index) => {
    const date = toDate(time);
    if (!date) {
      throw new Error(`The time of row ${index} cannot be read: ${time}`);
    }

    return [
      date.toISOString(),
      ...metrics.map(({ data }) => toNumberCell(data[index]))
    ];
  });

  return `${byteOrderMark}${[header, ...rows].map((row) => row.join(separator)).join(lineBreak)}${lineBreak}`;
};

/**
 * Whether a chart has something to export: drawn over at least one time, since a file of a header alone would read as
 * an export that lost the data, and only over times toCsv can write.
 */
export const canExportCsv = ({
  chartData,
  error,
  isLoading,
  metrics
}: Pick<
  HostGraphData,
  'chartData' | 'error' | 'isLoading' | 'metrics'
>): boolean => {
  const times = chartData?.times ?? [];

  return (
    !isLoading &&
    !error &&
    metrics.length > 0 &&
    times.length > 0 &&
    times.every((time) => toDate(time) !== null)
  );
};

/**
 * Letters and digits of any script, dots and dashes; any other run becomes one dash, and leading or trailing dots and
 * dashes are trimmed.
 */
const toFileNamePart = (value: string): string =>
  value
    .normalize('NFKC')
    .replace(/[^\p{L}\p{N}.-]+/gu, '-')
    .replace(/^[.-]+|[.-]+$/g, '');

/** A date as 20261210T080000Z: sortable, and free of the ":" some systems refuse in file names. */
const toFileNameDate = (date: string): string =>
  new Date(date)
    .toISOString()
    .replace(/\.\d{3}Z$/, 'Z')
    .replace(/[-:]/g, '');

/** "<host>_<service>_<start>_<end>.csv", each part kept to characters safe in a file name. */
export const toCsvFileName = ({
  end,
  hostName,
  serviceName,
  start
}: {
  end: string;
  hostName: string;
  serviceName: string;
  start: string;
}): string =>
  `${[
    toFileNamePart(hostName) || 'host',
    toFileNamePart(serviceName) || 'service',
    toFileNameDate(start),
    toFileNameDate(end)
  ].join('_')}.csv`;
