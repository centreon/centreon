import { Method, TestQueryProvider } from '@centreon/ui';
import { isOnPublicPageAtom } from '@centreon/ui-context';

import { createStore, Provider } from 'jotai';
import { BrowserRouter } from 'react-router';

import { Data, FormThreshold } from '../../models';
import { labelPreviewRemainsEmpty } from '../../translatedLabels';
import { getPublicWidgetEndpoint } from '../../utils';
import Widget from '.';
import { metricsTopEndpoint } from './api/endpoint';
import { TopBottomSettings } from './models';

interface Props {
  data?: Data;
  isPublic?: boolean;
  topBottomSettings?: TopBottomSettings;
  viewport?: [number, number];
  topMetricsPath?: string;
}

const defaultSettings = {
  numberOfValues: 10,
  order: 'top',
  showLabels: true
} as const;

const widgetData: Data = {
  metrics: [
    {
      id: 2,
      name: 'C:#storage',
      unit: 'B'
    }
  ],
  resources: [
    {
      resources: [
        {
          id: 1,
          name: 'HG1'
        }
      ],
      resourceType: 'host-group'
    },
    {
      resources: [
        {
          id: 1,
          name: 'H1'
        }
      ],
      resourceType: 'host'
    }
  ]
};

const metaServiceData: Data = {
  metrics: [
    {
      id: 1,
      name: 'free',
      unit: ''
    }
  ],
  resources: [
    {
      resources: [
        {
          id: 1,
          name: 'M1'
        }
      ],
      resourceType: 'meta-service'
    }
  ]
};

const widgetDataRegex: Data = {
  metrics: [
    {
      id: 2,
      name: 'C:#storage',
      unit: 'B'
    }
  ],
  resources: [
    {
      resources: '^Loa',
      resourceType: 'service'
    },
    {
      resources: [
        {
          id: 1,
          name: 'H1'
        }
      ],
      resourceType: 'host'
    }
  ]
};

const getTopMetrics = (fixturePath) => {
  cy.fixture(fixturePath).then((topBottom) => {
    cy.interceptAPIRequest({
      alias: 'getTop',
      method: Method.GET,
      path: `${metricsTopEndpoint}**`,
      response: topBottom
    });
  });
};

const resolutionData = [
  { height: 590, width: 1024 },
  { height: 590, width: 600 },
  { height: 590, width: 350 }
];

const defaultThreshold: FormThreshold = {
  criticalType: 'default',
  customCritical: 0,
  customWarning: 0,
  enabled: true,
  warningType: 'default'
};

const linkToResourcePing1 =
  '/monitoring/resources?details=%7B%22id%22%3A%221%22%2C%22resourcesDetailsEndpoint%22%3A%22%2Fapi%2Flatest%2Fmonitoring%2Fresources%2Fhosts%2F1%2Fservices%2F1%22%2C%22selectedTimePeriodId%22%3A%22last_24_h%22%2C%22tab%22%3A%22details%22%2C%22tabParameters%22%3A%7B%7D%2C%22uuid%22%3A%22h1-s1%22%7D&filter=%7B%22criterias%22%3A%5B%7B%22name%22%3A%22resource_types%22%2C%22value%22%3A%5B%7B%22id%22%3A%22service%22%2C%22name%22%3A%22Service%22%7D%5D%7D%2C%7B%22name%22%3A%22name%22%2C%22value%22%3A%5B%7B%22id%22%3A%22%5C%5CbPing_1%5C%5Cb%22%2C%22name%22%3A%22Ping_1%22%7D%5D%7D%2C%7B%22name%22%3A%22h.name%22%2C%22value%22%3A%5B%7B%22id%22%3A%22%5C%5CbCentreon_server%5C%5Cb%22%2C%22name%22%3A%22Centreon_server%22%7D%5D%7D%2C%7B%22name%22%3A%22search%22%2C%22value%22%3A%22%22%7D%5D%7D&fromTopCounter=true';

const initializeComponent = ({
  topBottomSettings = defaultSettings,
  isPublic = false,
  data = widgetData,
  topMetricsPath = 'Widgets/Graph/topBottom.json',
  viewport = [1280, 800]
}: Props): void => {
  const store = createStore();
  store.set(isOnPublicPageAtom, isPublic);

  cy.viewport(...viewport);

  getTopMetrics(topMetricsPath);

  cy.interceptAPIRequest({
    alias: 'getPublicWidget',
    method: Method.GET,
    path: `./api/latest${getPublicWidgetEndpoint({
      dashboardId: 1,
      playlistHash: 'hash',
      widgetId: '1'
    })}`,
    response: data
  });

  cy.mount({
    Component: (
      <div style={{ height: '400px', width: '100%' }}>
        <TestQueryProvider>
          <Provider store={store}>
            <BrowserRouter>
              <Widget
                dashboardId={1}
                globalRefreshInterval={{
                  interval: 30,
                  type: 'global'
                }}
                id="1"
                panelData={data}
                panelOptions={{
                  refreshInterval: 'custom',
                  refreshIntervalCustom: 30,
                  threshold: defaultThreshold,
                  topBottomSettings,
                  valueFormat: 'human'
                }}
                playlistHash="hash"
                refreshCount={0}
              />
            </BrowserRouter>
          </Provider>
        </TestQueryProvider>
      </div>
    )
  });
};

const initializeEmptyComponent = (): void => {
  const store = createStore();

  cy.viewport('macbook-13');

  cy.mount({
    Component: (
      <TestQueryProvider>
        <div style={{ height: '400px', width: '100%' }}>
          <BrowserRouter>
            <Widget
              globalRefreshInterval={{
                interval: 30,
                type: 'global'
              }}
              panelData={{}}
              panelOptions={{
                refreshInterval: 'custom',
                refreshIntervalCustom: 30,
                threshold: defaultThreshold,
                topBottomSettings: defaultSettings,
                valueFormat: 'human'
              }}
              refreshCount={0}
              store={store}
            />
          </BrowserRouter>
        </div>
      </TestQueryProvider>
    )
  });
};

describe('Public widget', () => {
  it('sends a request to the public API when the widget is displayed in a public page', () => {
    initializeComponent({ isPublic: true });

    cy.waitForRequest('@getPublicWidget');
  });
});

describe('TopBottom', () => {
  it('handles regex resources when the appropriate data is provided', () => {
    initializeComponent({
      data: widgetDataRegex
    });

    cy.waitForRequest('@getTop').then(({ request }) => {
      expect(request.url.searchParams.get('search')).to.equal(
        '{"$and":[{"$and":[{"host.id":{"$in":[1]}}]},{"$and":[{"$or":[{"name":{"$rg":"^Loa"}}]}]}]}'
      );
    });
  });

  it('displays a message when the dataset is empty', () => {
    initializeEmptyComponent();
    cy.contains(labelPreviewRemainsEmpty).should('be.visible');

    cy.makeSnapshot();
  });

  it('displays the widget', () => {
    initializeComponent({});

    cy.waitForRequest('@getTop').then(({ request }) => {
      expect(request.url.search).to.equal(
        '?limit=10&sort_by=%7B%22current_value%22%3A%22ASC%22%7D&search=%7B%22%24and%22%3A%5B%7B%22hostgroup.id%22%3A%7B%22%24in%22%3A%5B1%5D%7D%7D%2C%7B%22host.id%22%3A%7B%22%24in%22%3A%5B1%5D%7D%7D%5D%7D&metric_name=C%3A%23storage'
      );
    });

    cy.contains('Centreon_server · Ping_1').should('be.visible');
    cy.contains('Centreon_server · Ping_2').should('be.visible');
    cy.contains('Centreon_server · Ping_3').should('be.visible');
    cy.contains('Centreon_server · Ping_4').should('be.visible');

    cy.contains('10 B').should('be.visible');
    cy.contains('20 B').should('be.visible');
    cy.contains('30 B').should('be.visible');
    cy.contains('40 B').should('be.visible');

    cy.makeSnapshot();
  });

  it('ranks the resources in the order of the response', () => {
    initializeComponent({});

    cy.waitForRequest('@getTop');

    cy.findAllByRole('listitem').each((line, index) => {
      cy.wrap(line).contains(`${index + 1}`);
      cy.wrap(line).contains(`Centreon_server · Ping_${index + 1}`);
    });
  });

  it('displays the detail of a threshold when its tick is hovered', () => {
    initializeComponent({});

    cy.waitForRequest('@getTop');

    cy.findAllByTestId('critical-line-100-tooltip').should('be.visible');
    cy.findAllByTestId('warning-line-80-tooltip').eq(0).trigger('mouseover');

    cy.contains('Warning threshold: 80 B').should('be.visible');
  });

  it('retrieves the top values when specific settings are set', () => {
    initializeComponent({
      topBottomSettings: {
        numberOfValues: 5,
        order: 'bottom',
        showLabels: true
      }
    });

    cy.waitForRequest('@getTop').then(({ request }) => {
      expect(request.url.search).to.equal(
        '?limit=5&sort_by=%7B%22current_value%22%3A%22DESC%22%7D&search=%7B%22%24and%22%3A%5B%7B%22hostgroup.id%22%3A%7B%22%24in%22%3A%5B1%5D%7D%7D%2C%7B%22host.id%22%3A%7B%22%24in%22%3A%5B1%5D%7D%7D%5D%7D&metric_name=C%3A%23storage'
      );
    });
  });

  it('does not display the labels when the corresponding setting is disabled', () => {
    initializeComponent({
      topBottomSettings: {
        numberOfValues: 5,
        order: 'bottom',
        showLabels: false
      },
      topMetricsPath: 'Widgets/Graph/topBottom.json'
    });

    cy.contains('Centreon_server · Ping_1').should('be.visible');
    cy.contains('Centreon_server · Ping_2').should('be.visible');
    cy.contains('Centreon_server · Ping_3').should('be.visible');
    cy.contains('Centreon_server · Ping_4').should('be.visible');

    cy.contains('10 B').should('not.exist');
    cy.contains('20 B').should('not.exist');
    cy.contains('30 B').should('not.exist');
    cy.contains('40 B').should('not.exist');

    cy.makeSnapshot();
  });

  it('navigates to the resource with predefined filters when the resource name is clicked', () => {
    initializeComponent({
      topBottomSettings: {
        numberOfValues: 5,
        order: 'bottom',
        showLabels: false
      }
    });

    cy.findByTestId('link to Ping_1').should(
      'have.attr',
      'href',
      linkToResourcePing1
    );
  });

  it('sends a request with meta-service when the corresponding data is provided', () => {
    initializeComponent({
      data: metaServiceData
    });

    cy.waitForRequest('@getTop').then(({ request }) => {
      const searchParameters = request.url.searchParams;

      expect(searchParameters.get('search')).to.equal(
        '{"$and":[{"metaservice.id":{"$in":[1]}}]}'
      );
      expect(searchParameters.get('metrics_names')).to.equal(null);
    });
  });
});

resolutionData.forEach(({ height, width }) => {
  describe('Responsiveness topBottom', () => {
    beforeEach(() => {
      cy.viewport(width, height);
    });

    it(`truncates a long resource name when screen resolution is ${width}px`, () => {
      initializeComponent({
        topMetricsPath: 'Widgets/Graph/topMetricsWithLongRSname.json',
        viewport: [width, height]
      });
      cy.waitForRequest('@getTop');
      cy.contains('Centreon_server · Ping_1').should('be.visible');
      cy.contains('Centreon_server · Ping_2').should('be.visible');
      cy.contains('Centreon_server · exmaple_200_chars_').should('be.visible');

      cy.contains('10 B').should('be.visible');
      cy.contains('20 B').should('be.visible');
      cy.contains('40 B').should('be.visible');

      cy.makeSnapshotWithCustomResolution({
        resolution: { height, width },
        title: `truncates a long resource name when screen resolution is ${width}px`
      });
    });

    it(`displays a single resource when screen resolution is ${width}px`, () => {
      initializeComponent({
        topMetricsPath: 'Widgets/Graph/topMetricsWithUniqueRS.json',
        viewport: [width, height]
      });
      cy.waitForRequest('@getTop');
      cy.contains('Centreon_server · Ping_1').should('be.visible');
      cy.contains('10 B').should('be.visible');

      cy.makeSnapshotWithCustomResolution({
        resolution: { height, width },
        title: `displays a single resource when screen resolution is ${width}px`
      });
    });
  });
});
