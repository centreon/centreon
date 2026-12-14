import { renderHook } from '@testing-library/react';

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

  it('keeps the ticks of a small range distinct', () => {
    const tickFormat = getTickFormat({ unit: '' });

    expect([0, 0.01, 0.02, 0.05].map(tickFormat)).toEqual([
      '0',
      '0.01',
      '0.02',
      '0.05'
    ]);
    expect(tickFormat(0.125)).toBe('0.13');
    expect(tickFormat(12.34)).toBe('12.3');
  });
});
