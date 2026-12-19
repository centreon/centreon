/**
 * The CSV export of a chart, built from the series it draws: `;`-separated as the legacy Centreon exports, quoted as
 * RFC 4180 says, one row per time.
 */
import type { LineChartData } from '@centreon/ui';

const separator = ';';
const lineBreak = '\r\n';

/** What a spreadsheet may read as the start of a formula, in a cell of text. */
const formulaStart = /^[=+\-@\t\r]/;

/** A cell of text: a leading `'` keeps a spreadsheet from running it as a formula, then quoted if it needs to be. */
export const toTextCell = (value: string): string => {
  const text = formulaStart.test(value) ? `'${value}` : value;

  return /[";\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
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

/** "Time", then one column per series in the order of the chart; one row per time, in ISO 8601 UTC. */
export const toCsv = ({ metrics, times }: LineChartData): string => {
  const header = ['Time', ...metrics.map(toColumnName)].map(toTextCell);
  const rows = times.map((time, index) => [
    toTextCell(new Date(time).toISOString()),
    ...metrics.map(({ data }) => toNumberCell(data[index]))
  ]);

  return `${[header, ...rows].map((row) => row.join(separator)).join(lineBreak)}${lineBreak}`;
};

/** Letters and digits of any script, dots and dashes; anything else becomes a dash. */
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
