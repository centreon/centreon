import { getMissingMetricIds } from './useChartData';

describe('getMissingMetricIds', () => {
  it('reads the ids the API reports as not found', () => {
    expect(
      getMissingMetricIds('[metric_id] Metrics not found: 12, 130.\n')
    ).toEqual([12, 130]);
  });

  it('reads nothing from any other message', () => {
    expect(
      getMissingMetricIds('[end] The end must be after the start.')
    ).toEqual([]);
    expect(getMissingMetricIds(undefined)).toEqual([]);
  });
});
