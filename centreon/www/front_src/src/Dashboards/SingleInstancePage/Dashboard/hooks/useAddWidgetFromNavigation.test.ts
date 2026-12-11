import type { FederatedWidgetProperties } from '../../../../federatedModules/models';
import { getDefaultOptions } from './useAddWidgetFromNavigation';

describe('getDefaultOptions', () => {
  it('takes the default of every option, in categories with and without groups', () => {
    const properties = {
      categories: {
        Display: {
          elements: {
            displayType: { defaultValue: 'line', type: 'displayType' }
          },
          groups: [{ id: 'main', name: 'Main' }]
        },
        Legend: {
          showLegend: { defaultValue: true, type: 'switch' }
        }
      },
      moduleName: 'centreon-widget-graph',
      options: {
        refreshInterval: { defaultValue: 'default', type: 'refresh-interval' }
      }
    } as unknown as FederatedWidgetProperties;

    expect(getDefaultOptions(properties)).toEqual({
      displayType: 'line',
      refreshInterval: 'default',
      showLegend: true
    });
  });
});
