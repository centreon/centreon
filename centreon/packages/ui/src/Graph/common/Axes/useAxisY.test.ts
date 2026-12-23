import { renderHook } from '@testing-library/react';
import { getTicks, scaleLinear } from '@visx/scale';

import useAxisY from './useAxisY';

const getTickFormat = ({
  isLegendDisplayed = true,
  unit
}: {
  isLegendDisplayed?: boolean;
  unit: string;
}): ((value: unknown) => string) =>
  renderHook(() =>
    useAxisY({
      data: {
        axisYLeft: { unit },
        baseAxis: 1000,
        isLegendDisplayed,
        lines: []
      },
      isHorizontal: true
    })
  ).result.current.axisLeft.tickFormat;

const getTickLabels = ({
  domain,
  unit = ''
}: {
  domain: [number, number];
  unit?: string;
}): Array<string> => {
  const scale = scaleLinear<number>({ domain, range: [300, 0] });

  const { numTicks, tickFormat } = renderHook(() =>
    useAxisY({
      data: {
        axisYLeft: { unit },
        baseAxis: 1000,
        isLegendDisplayed: false,
        lines: []
      },
      graphHeight: 300,
      isHorizontal: true,
      leftScale: scale
    })
  ).result.current.axisLeft;

  return getTicks(scale, numTicks).map(tickFormat);
};

const expectUnique = (labels: Array<string>): void => {
  expect(new Set(labels).size).toBe(labels.length);
};

describe('useAxisY tick format', () => {
  it('keeps the magnitude prefix of a value without unit', () => {
    expect(getTickFormat({ unit: '' })(1500)).toBe('1.5k');
  });

  it('leaves a bare unit to the legend and keeps the magnitude prefix', () => {
    expect(getTickFormat({ unit: 'ms' })(1500)).toBe('1.5k');
    expect(getTickFormat({ unit: '%' })(50)).toBe('50');
  });

  it('keeps the unit when the legend is hidden', () => {
    expect(getTickFormat({ isLegendDisplayed: false, unit: 'ms' })(1500)).toBe(
      '1.5k ms'
    );
    expect(getTickFormat({ isLegendDisplayed: false, unit: '%' })(50)).toBe(
      '50%'
    );
  });

  it('keeps significant decimals for a value below 1 without axis', () => {
    expect(getTickFormat({ unit: '' })(0.04)).toBe('0.04');
    expect(getTickFormat({ unit: '' })(12.34)).toBe('12.3');
  });
});

describe('useAxisY tick decimals', () => {
  it('distinguishes the ticks of a narrow range above 1', () => {
    const labels = getTickLabels({ domain: [1, 1.1] });

    expectUnique(labels);
    expect(labels).toEqual([
      '1',
      '1.01',
      '1.02',
      '1.03',
      '1.04',
      '1.05',
      '1.06',
      '1.07',
      '1.08',
      '1.09',
      '1.1'
    ]);
  });

  it('distinguishes the ticks of a range around 1', () => {
    const labels = getTickLabels({ domain: [0.9, 1.2] });

    expectUnique(labels);
    expect(labels).toContain('0.98');
    expect(labels).toContain('1');
    expect(labels).toContain('1.02');
  });

  it('distinguishes abbreviated ticks', () => {
    const labels = getTickLabels({ domain: [2000, 2100] });

    expectUnique(labels);
    expect(labels).toEqual([
      '2k',
      '2.01k',
      '2.02k',
      '2.03k',
      '2.04k',
      '2.05k',
      '2.06k',
      '2.07k',
      '2.08k',
      '2.09k',
      '2.1k'
    ]);
  });

  it('distinguishes the ticks of a range below 1', () => {
    const labels = getTickLabels({ domain: [0, 0.05] });

    expectUnique(labels);
    expect(labels).toEqual([
      '0',
      '0.005',
      '0.01',
      '0.015',
      '0.02',
      '0.025',
      '0.03',
      '0.035',
      '0.04',
      '0.045',
      '0.05'
    ]);
  });

  it('displays no decimal when the ticks are integers', () => {
    expect(getTickLabels({ domain: [0, 100] })).toEqual([
      '0',
      '10',
      '20',
      '30',
      '40',
      '50',
      '60',
      '70',
      '80',
      '90',
      '100'
    ]);
  });

  it('distinguishes negative ticks', () => {
    expect(getTickLabels({ domain: [-1, 1] })).toEqual([
      '-1',
      '-0.8',
      '-0.6',
      '-0.4',
      '-0.2',
      '0',
      '0.2',
      '0.4',
      '0.6',
      '0.8',
      '1'
    ]);

    const labels = getTickLabels({ domain: [-2100, -2000] });

    expectUnique(labels);
    expect(labels).toContain('-2.05k');
  });

  it('distinguishes percentages and binary prefixed ticks', () => {
    const percentages = getTickLabels({ domain: [99, 99.5], unit: '%' });

    expectUnique(percentages);
    expect(percentages).toContain('99.05%');

    const bytes = getTickLabels({ domain: [0, 2048], unit: 'B' });

    expectUnique(bytes);
    expect(bytes).toContain('1.2 KiB');
  });
});
