import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';

import type { LineChartData } from '../common/models';
import { successThresholds } from '../common/testUtils';
import dataLastWeek from '../mockedData/lastWeek.json';
import { Text } from './Text';

interface Value {
  text: string;
  unit: string;
  value: number;
}

interface Size {
  height: number;
  width: number;
}

const values: Array<Value> = [
  { text: '0.41 s', unit: 's', value: 0.41 },
  { text: '99.95%', unit: '%', value: 99.95 },
  { text: '12.35 ms', unit: 'ms', value: 12.35 },
  { text: '1.23 KiB/s', unit: 'B/s', value: 1260 }
];

const sizes: Array<Size & { label: string }> = [
  { height: 150, label: 'small', width: 200 },
  // The content of the default 4×2 Single Metric widget on a 1920px screen.
  { height: 100, label: 'default', width: 290 },
  { height: 200, label: 'medium', width: 450 },
  { height: 400, label: 'large', width: 900 }
];

const getData = ({ unit, value }: Omit<Value, 'text'>): LineChartData => {
  const data = dataLastWeek as unknown as LineChartData;
  const [metric, ...metrics] = data.metrics;

  return {
    ...data,
    metrics: [{ ...metric, data: [value], unit }, ...metrics]
  };
};

const initialize = ({
  height,
  width,
  unit,
  value
}: Size & Omit<Value, 'text'>): void => {
  render(
    // Mirrors the scrollable content of a dashboard widget.
    <div data-testid="widget" style={{ height, overflow: 'auto', width }}>
      <Text
        baseColor="#000"
        data={getData({ unit, value })}
        labels={{ critical: 'Critical', warning: 'Warning' }}
        minThresholds="8px"
        prefThresholds={11}
        thresholds={successThresholds}
      />
    </div>
  );
};

const expectNoOverflow = (element: HTMLElement): void => {
  expect(element.scrollWidth).toBeLessThanOrEqual(element.clientWidth);
  expect(element.scrollHeight).toBeLessThanOrEqual(element.clientHeight);
};

const expectWithin = (element: HTMLElement, container: HTMLElement): void => {
  const inner = element.getBoundingClientRect();
  const outer = container.getBoundingClientRect();

  expect(inner.left).toBeGreaterThanOrEqual(outer.left);
  expect(inner.right).toBeLessThanOrEqual(outer.right);
  expect(inner.top).toBeGreaterThanOrEqual(outer.top);
  expect(inner.bottom).toBeLessThanOrEqual(outer.bottom);
};

const getFontSize = (element: HTMLElement): number =>
  Number.parseFloat(getComputedStyle(element).fontSize);

describe('Text', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe.each(sizes)('in a $label widget ($width×$height)', (size) => {
    it.each(values)(
      'fits $text on one line, with its thresholds',
      ({ text, unit, value }) => {
        initialize({ ...size, unit, value });

        const widget = screen.getByTestId('widget');
        const valueText = screen.getByText(text);

        expectNoOverflow(widget);
        expectNoOverflow(screen.getByTestId('single-metric-value'));
        expectNoOverflow(valueText);
        expectWithin(valueText, widget);

        [/^(Warning: )?0\.5/, /^(Critical: )?1\.5/].forEach((label) => {
          const threshold = screen.getByText(label);

          expectNoOverflow(threshold);
          expectWithin(threshold, widget);
        });
      }
    );
  });

  it.each(values)(
    'displays $text much larger than 40px in a large widget',
    ({ text, unit, value }) => {
      initialize({ height: 400, unit, value, width: 900 });

      expect(getFontSize(screen.getByText(text))).toBeGreaterThanOrEqual(100);
    }
  );

  it('caps the value size at 150px', () => {
    initialize({ height: 1000, unit: 's', value: 0.41, width: 1500 });

    expect(getFontSize(screen.getByText('0.41 s'))).toBe(150);
  });
});
