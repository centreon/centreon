import { containsRoute } from '../components/NavigationMenu';
import { adaptNavigation, defaultGroupLabel } from './adaptNavigation';
import { getSelectedRoute } from './getSelectedRoute';
import icons from './icons';
import type { Page } from './models';

const legacyPage = (page: string, label: string, show = true): Page => ({
  is_react: false,
  label,
  options: null,
  page,
  show,
  url: './include/page.php'
});

const pages: Array<Page> = [
  {
    children: [
      {
        groups: [],
        is_react: true,
        label: 'Resources Status',
        options: null,
        page: '200',
        show: true,
        url: '/monitoring/resources'
      },
      {
        groups: [
          {
            children: [
              { ...legacyPage('20201', 'Services'), options: '&o=svc' }
            ],
            label: defaultGroupLabel
          },
          {
            children: [
              legacyPage('20204', 'Services Grid'),
              legacyPage('20299', 'Hidden details', false)
            ],
            label: 'By Status'
          },
          {
            children: [legacyPage('20298', 'Only hidden', false)],
            label: 'Empty'
          }
        ],
        is_react: false,
        label: 'Status Details',
        options: null,
        page: '202',
        show: true,
        url: null
      },
      {
        groups: [],
        is_react: true,
        label: 'Poller Wizard',
        options: null,
        page: '203',
        show: false,
        url: '/poller-wizard/1'
      }
    ],
    icon: 'monitoring',
    is_react: false,
    label: 'Monitoring',
    page: '2',
    show: true,
    url: null
  },
  {
    children: [
      {
        groups: [],
        is_react: true,
        label: 'Dashboards',
        options: 'beta',
        page: '104',
        show: true,
        url: '/home/dashboards'
      }
    ],
    icon: 'home',
    is_react: false,
    label: 'Home',
    page: '1',
    show: true,
    url: null
  },
  {
    children: [],
    icon: 'reporting',
    is_react: true,
    label: 'Not reachable',
    page: '3',
    show: true,
    url: null
  }
];

describe('adaptNavigation', () => {
  it('maps the topology tree to the menu hierarchy', () => {
    expect(adaptNavigation({ pages })).toEqual([
      {
        Icon: icons.monitoring,
        id: '2',
        label: 'Monitoring',
        nonDisplayedRoutes: ['/poller-wizard/1'],
        route: '/monitoring/resources',
        subRoutes: [
          {
            id: '200',
            label: 'Resources Status',
            nonDisplayedRoutes: ['/main.php?p=2'],
            route: '/monitoring/resources'
          },
          {
            groups: [
              {
                label: undefined,
                subRoutes: [
                  {
                    id: '20201',
                    label: 'Services',
                    nonDisplayedRoutes: ['/main.php?p=202'],
                    route: '/main.php?p=20201&o=svc'
                  }
                ]
              },
              {
                label: 'By Status',
                subRoutes: [
                  {
                    id: '20204',
                    label: 'Services Grid',
                    route: '/main.php?p=20204'
                  }
                ]
              }
            ],
            id: '202',
            label: 'Status Details',
            nonDisplayedRoutes: ['/main.php?p=20299', '/main.php?p=20298'],
            route: '/main.php?p=20201&o=svc'
          }
        ]
      },
      {
        Icon: icons.home,
        id: '1',
        label: 'Home',
        route: '/home/dashboards',
        subRoutes: [
          {
            badge: 'beta',
            id: '104',
            label: 'Dashboards',
            nonDisplayedRoutes: ['/main.php?p=1'],
            route: '/home/dashboards'
          }
        ]
      }
    ]);
  });

  it('translates the labels, the group headers and the badges', () => {
    const [monitoring, home] = adaptNavigation({
      pages,
      translate: (label) => `translated ${label}`
    });

    expect(monitoring.label).toBe('translated Monitoring');
    expect(monitoring.subRoutes?.[1].groups?.[1].label).toBe(
      'translated By Status'
    );
    expect(monitoring.subRoutes?.[1].groups?.[0].label).toBeUndefined();
    expect(home.subRoutes?.[0].badge).toBe('translated beta');
  });
});

describe('getSelectedRoute', () => {
  const routes = adaptNavigation({ pages });

  it.each([
    [
      'a React page by its path',
      '/monitoring/resources',
      '',
      '/monitoring/resources'
    ],
    [
      'a React page nested under a menu path',
      '/home/dashboards/library/1',
      '',
      '/home/dashboards'
    ],
    ['a non-displayed React page', '/poller-wizard/1', '', '/poller-wizard/1'],
    [
      'a legacy page by its page number',
      '/main.php',
      '?p=20201&o=svc&id=3',
      '/main.php?p=20201&o=svc'
    ],
    [
      'a non-displayed legacy page',
      '/main.php',
      '?p=20299',
      '/main.php?p=20299'
    ],
    ['a legacy top-level parent', '/main.php', '?p=2', '/main.php?p=2'],
    ['a legacy parent', '/main.php', '?p=202', '/main.php?p=202'],
    ['nothing for an unknown legacy page', '/main.php', '?p=99999', undefined],
    ['nothing for a legacy URL without page', '/main.php', '', undefined],
    ['nothing for an unknown React page', '/unknown', '', undefined],
    [
      'nothing for a path that only shares a prefix with a menu path',
      '/home/dashboardsX',
      '',
      undefined
    ]
  ])('finds %s', (_, pathname, search, expectedRoute) => {
    expect(getSelectedRoute({ pathname, routes, search })).toBe(expectedRoute);
  });

  it('highlights the first page of a legacy parent, which renders it', () => {
    const [monitoring] = routes;
    const statusDetails = monitoring.subRoutes?.[1];
    const services = statusDetails?.groups?.[0].subRoutes[0];
    const servicesGrid = statusDetails?.groups?.[1].subRoutes[0];
    const selectedRoute = getSelectedRoute({
      pathname: '/main.php',
      routes,
      search: '?p=202'
    });

    expect(services && containsRoute(services, selectedRoute)).toBe(true);
    expect(servicesGrid && containsRoute(servicesGrid, selectedRoute)).toBe(
      false
    );
    expect(statusDetails && containsRoute(statusDetails, selectedRoute)).toBe(
      true
    );
  });

  it.each([
    [
      'the entry with the same options',
      '?p=20201&o=b',
      '/main.php?p=20201&o=b'
    ],
    ['the first entry without options', '?p=20201', '/main.php?p=20201&o=a'],
    [
      'the first entry for other options',
      '?p=20201&o=c',
      '/main.php?p=20201&o=a'
    ]
  ])('finds %s among the entries of a legacy page', (_, search, expected) => {
    const samePageRoutes = [
      { label: 'A', route: '/main.php?p=20201&o=a' },
      { label: 'B', route: '/main.php?p=20201&o=b' }
    ];

    expect(
      getSelectedRoute({
        pathname: '/main.php',
        routes: samePageRoutes,
        search
      })
    ).toBe(expected);
  });

  it('prefers the longest menu path prefixing the location', () => {
    const nestedRoutes = [
      {
        label: 'Home',
        route: '/home',
        subRoutes: [{ label: 'Dashboards', route: '/home/dashboards' }]
      }
    ];

    expect(
      getSelectedRoute({
        pathname: '/home/dashboards/1',
        routes: nestedRoutes,
        search: ''
      })
    ).toBe('/home/dashboards');
  });
});

describe('adaptNavigation edge cases', () => {
  it('drops a hidden top-level page', () => {
    expect(
      adaptNavigation({
        pages: [{ ...legacyPage('5', 'Hidden', false), children: [] }]
      })
    ).toEqual([]);
  });

  it('keeps the whole subtree of a hidden parent as non-displayed routes', () => {
    const [administration] = adaptNavigation({
      pages: [
        {
          children: [
            legacyPage('501', 'Parameters'),
            {
              ...legacyPage('502', 'Hidden parent', false),
              groups: [
                {
                  children: [legacyPage('50201', 'Hidden child')],
                  label: 'Main Menu'
                } as Page
              ]
            }
          ],
          is_react: false,
          label: 'Administration',
          options: null,
          page: '5',
          show: true,
          url: null
        } as unknown as Page
      ]
    });

    expect(administration.subRoutes).toEqual([
      {
        id: '501',
        label: 'Parameters',
        nonDisplayedRoutes: ['/main.php?p=5'],
        route: '/main.php?p=501'
      }
    ]);
    expect(administration.nonDisplayedRoutes).toEqual([
      '/main.php?p=502',
      '/main.php?p=50201'
    ]);
  });

  it('keeps the own URL of a React parent, so its unlisted pages do not highlight its first leaf', () => {
    const [home] = adaptNavigation({
      pages: [
        {
          children: [
            {
              groups: [],
              is_react: true,
              label: 'Dashboards',
              options: null,
              page: '104',
              show: true,
              url: '/home/dashboards'
            }
          ],
          is_react: true,
          label: 'Home',
          options: null,
          page: '1',
          show: true,
          url: '/home'
        } as Page
      ]
    });
    const [dashboards] = home.subRoutes ?? [];
    const selectedRoute = getSelectedRoute({
      pathname: '/home/unlisted-page',
      routes: [home],
      search: ''
    });

    expect(home.nonDisplayedRoutes).toEqual(['/home']);
    expect(dashboards).not.toHaveProperty('nonDisplayedRoutes');
    expect(selectedRoute).toBe('/home');
    expect(containsRoute(dashboards, selectedRoute)).toBe(false);
  });

  it('omits the icon of an unknown icon key', () => {
    const [page] = adaptNavigation({
      pages: [{ ...legacyPage('7', 'Custom'), icon: 'unknown-icon' } as Page]
    });

    expect(page).not.toHaveProperty('Icon');
  });
});
