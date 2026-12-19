import { handleHiddenConditions } from '../../../AddEditWidget/WidgetProperties/handleHiddenConditions';
import properties from '../properties.json';

// The options as the widget form reads them from the JSON file.
const widgetProperties = properties.options as unknown as Parameters<
  typeof handleHiddenConditions
>[0]['widgetProperties'];

const getDisplayedOptions = (displayType: string): Array<string> =>
  handleHiddenConditions({
    featureFlags: null,
    modules: {},
    values: { options: { displayType } },
    widgetProperties
  }).map(([name]) => name);

describe('Single metric properties', () => {
  it('keeps the text display as the default display', () => {
    expect(properties.options.displayType.defaultValue).toBe('text');
  });

  it('offers the text with graph display', () => {
    expect(
      properties.options.displayType.options.map(({ id, label }) => ({
        id,
        label
      }))
    ).toEqual([
      { id: 'text', label: 'Text' },
      { id: 'gauge', label: 'Gauge' },
      { id: 'bar', label: 'Bar' },
      { id: 'sparkline', label: 'Text with graph' }
    ]);
  });

  it('shows the time period for the text with graph display', () => {
    expect(getDisplayedOptions('sparkline')).toContain('timeperiod');
  });

  it.each(['text', 'gauge', 'bar'])(
    'hides the time period for the %s display',
    (displayType) => {
      expect(getDisplayedOptions(displayType)).toEqual([
        'displayType',
        'threshold',
        'refreshInterval',
        'valueFormat'
      ]);
    }
  );

  it('reads the last hour by default', () => {
    expect(properties.options.timeperiod.defaultValue).toEqual({
      end: null,
      start: null,
      timePeriodType: 1
    });
  });
});
