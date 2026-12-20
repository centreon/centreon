import type { LineChartData } from '@centreon/ui';

import {
  byteOrderMark,
  canExportCsv,
  toCsv,
  toCsvFileName,
  toNumberCell,
  toTextCell
} from './csv';

const series = ({
  data,
  legend,
  unit
}: {
  data: Array<number | null>;
  legend: string;
  unit: string;
}): LineChartData['metrics'][number] =>
  ({ data, legend, unit }) as LineChartData['metrics'][number];

const chart = (
  metrics: Array<LineChartData['metrics'][number]>,
  times: Array<string>
): LineChartData => ({ global: { base: 1000, title: '' }, metrics, times });

describe('toTextCell', () => {
  it('leaves plain text as it is', () => {
    expect(toTextCell('traffic_in (b/s)')).toBe('traffic_in (b/s)');
  });

  it('quotes a cell holding the separator, a quote or a line break, doubling its quotes', () => {
    expect(toTextCell('a;b')).toBe('"a;b"');
    expect(toTextCell('say "hi"')).toBe('"say ""hi"""');
    expect(toTextCell('two\nlines')).toBe('"two\nlines"');
  });

  it.each(['=1+1', '+1', '-1', '@SUM(A1)', '\tcmd'])(
    'keeps %j from being read as a formula',
    (value) => {
      expect(toTextCell(value)).toBe(`'${value}`);
    }
  );

  it('neutralizes a leading carriage return, then quotes it', () => {
    expect(toTextCell('\r=1')).toBe(`"'\r=1"`);
  });

  it.each([
    ['traffic,+1+1', `"traffic,'+1+1"`],
    ['a,=1,-2', `"a,'=1,'-2"`],
    ['a;@SUM(A1)', `"a;'@SUM(A1)"`],
    ['=1;+1', `"'=1;'+1"`]
  ])(
    'keeps each part of %j a spreadsheet may split on "," or ";" as text, quoted',
    (value, cell) => {
      expect(toTextCell(value)).toBe(cell);
    }
  );

  it('quotes a cell holding a comma, as RFC 4180 says', () => {
    expect(toTextCell('in, out')).toBe('"in, out"');
  });
});

describe('toNumberCell', () => {
  it('writes numbers with a dot, no thousands separator and no prefix', () => {
    expect(toNumberCell(1234567.5)).toBe('1234567.5');
    expect(toNumberCell(-3.25)).toBe('-3.25');
    expect(toNumberCell(0)).toBe('0');
  });

  it('leaves a missing value empty', () => {
    expect(toNumberCell(null)).toBe('');
    expect(toNumberCell(undefined)).toBe('');
    expect(toNumberCell(Number.NaN)).toBe('');
  });
});

describe('toCsv', () => {
  it('writes the time, then one column per series in the order of the chart, with its unit', () => {
    const csv = toCsv(
      chart(
        [
          series({ data: [1.5, null], legend: 'traffic_in', unit: 'b/s' }),
          series({ data: [-2, 3000], legend: '=out', unit: '' })
        ],
        ['2026-12-10T08:00:00.000Z', '2026-12-10T09:00:00+01:00']
      )
    );

    expect(csv).toBe(
      `${byteOrderMark}${[
        "Time;traffic_in (b/s);'=out",
        '2026-12-10T08:00:00.000Z;1.5;-2',
        '2026-12-10T08:00:00.000Z;;3000',
        ''
      ].join('\r\n')}`
    );
  });

  it('throws on a time that cannot be read, naming its row', () => {
    expect(() =>
      toCsv(
        chart(
          [series({ data: [1, 2, 3], legend: 'rta', unit: 'ms' })],
          ['2026-12-10T08:00:00.000Z', 'not a time', '2026-12-10T10:00:00.000Z']
        )
      )
    ).toThrow('The time of row 1 cannot be read: not a time');
  });

  it('starts with a UTF-8 byte order mark, for Excel to read accented names and units', () => {
    const csv = toCsv(
      chart([series({ data: [], legend: 'température', unit: '°C' })], [])
    );

    expect(csv.charCodeAt(0)).toBe(0xfeff);
    expect([...new TextEncoder().encode(csv).slice(0, 3)]).toEqual([
      0xef, 0xbb, 0xbf
    ]);
    expect(csv.slice(1)).toBe('Time;température (°C)\r\n');
  });

  it('writes the header alone when there is no time', () => {
    expect(
      toCsv(chart([series({ data: [], legend: 'rta', unit: 'ms' })], []))
    ).toBe(`${byteOrderMark}Time;rta (ms)\r\n`);
  });
});

describe('canExportCsv', () => {
  const drawn = {
    chartData: chart(
      [series({ data: [1], legend: 'rta', unit: 'ms' })],
      ['2026-12-10T08:00:00.000Z']
    ),
    isLoading: false,
    metrics: [
      {
        hostId: 1,
        hostName: 'web-01',
        id: 1,
        name: 'rta',
        performanceServiceId: 1,
        serviceId: 1,
        serviceName: 'Ping',
        unit: 'ms'
      }
    ]
  };

  it('allows the export of a chart drawn over at least one time', () => {
    expect(canExportCsv(drawn)).toBe(true);
  });

  it.each([
    ['while it loads', { isLoading: true }],
    ['when it could not be drawn', { error: 'Bad gateway' }],
    ['when none of its metrics is left', { metrics: [] }],
    ['before it has data', { chartData: undefined }],
    [
      'when it has no time over the period',
      {
        chartData: chart([series({ data: [], legend: 'rta', unit: 'ms' })], [])
      }
    ],
    [
      'when a time cannot be read',
      {
        chartData: chart(
          [series({ data: [1, 2], legend: 'rta', unit: 'ms' })],
          ['2026-12-10T08:00:00.000Z', 'not a time']
        )
      }
    ]
  ])('refuses the export %s', (_case, change) => {
    expect(canExportCsv({ ...drawn, ...change })).toBe(false);
  });
});

describe('toCsvFileName', () => {
  it('names the file after the host, the service and the period, in safe characters', () => {
    expect(
      toCsvFileName({
        end: '2026-12-10T08:00:00.000Z',
        hostName: 'web-01',
        serviceName: 'Disk C:\\ /data',
        start: '2026-12-09T08:00:00.000Z'
      })
    ).toBe('web-01_Disk-C-data_20261209T080000Z_20261210T080000Z.csv');
  });

  it('keeps letters of any script, and never starts with a dot', () => {
    expect(
      toCsvFileName({
        end: '2026-12-10T08:00:00.000Z',
        hostName: '../hôte',
        serviceName: '***',
        start: '2026-12-09T08:00:00.000Z'
      })
    ).toBe('hôte_service_20261209T080000Z_20261210T080000Z.csv');
  });
});
