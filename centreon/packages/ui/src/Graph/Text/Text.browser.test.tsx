import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';

import type { LineChartData } from '../common/models';
import { successThresholds } from '../common/testUtils';
import dataLastWeek from '../mockedData/lastWeek.json';
import { Text } from './Text';

const initialize = (width: number): void => {
  render(
    <div style={{ height: 300, width }}>
      <Text
        baseColor="#000"
        data={dataLastWeek as unknown as LineChartData}
        labels={{ critical: 'Critical', warning: 'Warning' }}
        thresholds={successThresholds}
      />
    </div>
  );
};

const getValueFontSize = (): number =>
  Number.parseFloat(getComputedStyle(screen.getByText('0.41 s')).fontSize);

describe('Text', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('sizes the value from the widget width', () => {
    initialize(200);

    // 52% of the width.
    expect(getValueFontSize()).toBeCloseTo(104, 0);
  });

  it('caps the value size at 150px on wide widgets', () => {
    initialize(600);

    expect(getValueFontSize()).toBe(150);
  });
});
