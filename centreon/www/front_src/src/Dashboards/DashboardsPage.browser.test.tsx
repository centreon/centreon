import { TestQueryProvider } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter } from 'react-router';

import { dashboardsEndpoint } from './api/endpoints';
import { viewModeAtom } from './components/DashboardLibrary/DashboardListing/atom';
import { ViewMode } from './components/DashboardLibrary/DashboardListing/models';
import { DashboardsPage } from './DashboardsPage';

const dashboards = Array.from({ length: 30 }, (_, index) => ({
  created_at: '2023-12-19T23:31:04+00:00',
  created_by: { id: 1, name: 'Admin' },
  description: null,
  id: index + 1,
  is_favorite: false,
  name: `Dashboard ${index + 1}`,
  own_role: 'editor',
  shares: { contact_groups: [], contacts: [] },
  thumbnail: null,
  updated_at: '2023-12-19T23:31:13+00:00',
  updated_by: { id: 1, name: 'Admin' }
}));

interface InitializeProps {
  height: number;
  viewMode: ViewMode;
  width: number;
}

// The page in a frame of the size of the viewport.
const initialize = ({ height, viewMode, width }: InitializeProps): void => {
  interceptAPIRequest({
    alias: 'getDashboards',
    method: Method.GET,
    path: `${dashboardsEndpoint}?**`,
    response: {
      meta: { limit: 30, page: 1, search: {}, sort_by: {}, total: 30 },
      result: dashboards
    }
  });

  const store = createStore();
  store.set(viewModeAtom, viewMode);
  store.set(userAtom, {
    alias: 'admin',
    dashboard: {
      createDashboards: true,
      globalUserRole: 'administrator',
      manageAllDashboards: true,
      viewDashboards: true
    },
    locale: 'en',
    name: 'admin',
    themeMode: 'light',
    timezone: 'Europe/Paris'
  } as never);

  render(
    <div
      data-testid="frame"
      style={{ height, left: 0, position: 'fixed', top: 0, width }}
    >
      <TestQueryProvider>
        <Provider store={store}>
          <MemoryRouter>
            <DashboardsPage />
          </MemoryRouter>
        </Provider>
      </TestQueryProvider>
    </div>
  );
};

const getScrollingAncestor = (element: HTMLElement): HTMLElement | null => {
  const parent = element.parentElement;

  if (!parent) {
    return null;
  }

  const { overflowY } = getComputedStyle(parent);

  return ['auto', 'scroll'].includes(overflowY) &&
    parent.scrollHeight > parent.clientHeight
    ? parent
    : getScrollingAncestor(parent);
};

const getSearchField = (): HTMLElement =>
  screen
    .getByPlaceholderText('Search')
    .closest('.MuiInputBase-root') as HTMLElement;

const getCenter = (element: HTMLElement): number => {
  const { left, right } = element.getBoundingClientRect();

  return (left + right) / 2;
};

const viewports = [
  { height: 900, width: 1440 },
  { height: 1080, width: 1920 }
];

beforeAll(() => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
});

describe('Dashboards library height', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  viewports.forEach(({ height, width }) => {
    [ViewMode.Cards, ViewMode.List].forEach((viewMode) => {
      it(`fills the page down to 20px from the bottom in ${viewMode} view at ${width}x${height}`, async () => {
        initialize({ height, viewMode, width });

        expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

        await waitFor(() => {
          const listing = document.querySelector(
            '[data-testid="frame"] #page-body > div'
          ) as HTMLElement;

          expect(height - listing.getBoundingClientRect().bottom).toBe(20);
        });

        // The page itself never scrolls.
        expect(document.querySelector('#page-body')?.scrollHeight).toBe(
          document.querySelector('#page-body')?.clientHeight
        );
      });
    });
  });

  [
    { height: 900, width: 1440 },
    { height: 768, width: 1366 }
  ].forEach(({ height, width }) => {
    [ViewMode.Cards, ViewMode.List].forEach((viewMode) => {
      it(`scrolls the ${viewMode} view inside its area down to the last dashboard at ${width}x${height}`, async () => {
        initialize({ height, viewMode, width });

        expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

        let scrollArea: HTMLElement | null = null;

        await waitFor(() => {
          scrollArea = getScrollingAncestor(screen.getByText('Dashboard 30'));

          expect(scrollArea).not.toBeNull();
          expect(
            document.querySelector('#page-body')?.contains(scrollArea)
          ).toBe(true);
        });

        const area = scrollArea as unknown as HTMLElement;
        area.scrollTop = area.scrollHeight;

        await waitFor(() => {
          expect(
            screen.getByText('Dashboard 30').getBoundingClientRect().bottom
          ).toBeLessThanOrEqual(area.getBoundingClientRect().bottom);
        });
      });
    });
  });

  it('separates the header from the listing with the page divider', async () => {
    initialize({ height: 900, viewMode: ViewMode.Cards, width: 1440 });

    expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

    const header = document.querySelector('#header') as HTMLElement;
    const headerRow = header.firstElementChild as HTMLElement;
    const title = screen.getByLabelText('page header title');
    const listing = document.querySelector(
      '[data-testid="frame"] #page-body > div'
    ) as HTMLElement;

    const { borderBottomColor, borderBottomStyle, borderBottomWidth } =
      getComputedStyle(headerRow);

    expect([borderBottomWidth, borderBottomStyle, borderBottomColor]).toEqual([
      '1px',
      'solid',
      'rgb(227, 227, 227)'
    ]);
    // 8px between the content and the line, as above the content.
    expect(
      headerRow.getBoundingClientRect().top - header.getBoundingClientRect().top
    ).toBe(8);
    expect(
      headerRow.getBoundingClientRect().bottom -
        1 -
        title.getBoundingClientRect().bottom
    ).toBeGreaterThanOrEqual(8);
    // 12px between the line and the toolbar, then between the toolbar and
    // the cards.
    const add = screen.getByTestId('create-dashboard');
    const firstCard = document.querySelector(
      '[data-item-title]'
    ) as HTMLElement;

    // Within a pixel: the toolbar is centered on the pagination row.
    expect(
      Math.abs(
        add.getBoundingClientRect().top -
          headerRow.getBoundingClientRect().bottom -
          12
      )
    ).toBeLessThanOrEqual(1);
    expect(
      Math.abs(
        firstCard.getBoundingClientRect().top -
          add.getBoundingClientRect().bottom -
          12
      )
    ).toBeLessThanOrEqual(1);
    expect(listing).toBeVisible();
  });

  [1280, 1440, 1920].forEach((width) => {
    it(`centers the search on the toolbar at ${width}px`, async () => {
      initialize({ height: 900, viewMode: ViewMode.Cards, width });

      expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

      const search = getSearchField();
      const listing = document.querySelector(
        '[data-testid="frame"] #page-body > div'
      ) as HTMLElement;

      expect(
        Math.abs(getCenter(search) - getCenter(listing))
      ).toBeLessThanOrEqual(1);
    });
  });

  it('keeps the search clear of the side groups at 1280px', async () => {
    initialize({ height: 800, viewMode: ViewMode.Cards, width: 1280 });

    expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

    const search = getSearchField().getBoundingClientRect();
    const leftGroup = (
      screen.getByTestId('create-dashboard').parentElement as HTMLElement
    ).getBoundingClientRect();
    const pagination = screen.getByText(/of 30/).getBoundingClientRect();

    expect(search.left).toBeGreaterThan(leftGroup.right);
    expect(search.right).toBeLessThan(pagination.left);
  });

  it('lays the library on the paper background', async () => {
    initialize({ height: 900, viewMode: ViewMode.Cards, width: 1440 });

    expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();
    expect(
      getComputedStyle(document.querySelector('#page') as HTMLElement)
        .backgroundColor
    ).toBe('rgb(255, 255, 255)');
  });

  const overlaps = (first: DOMRect, second: DOMRect): boolean =>
    first.left < second.right &&
    second.left < first.right &&
    first.top < second.bottom &&
    second.top < first.bottom;

  it('keeps the toolbar usable on a narrow page', async () => {
    initialize({ height: 800, viewMode: ViewMode.Cards, width: 800 });

    expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

    const search = getSearchField().getBoundingClientRect();
    const leftGroup = (
      screen.getByTestId('create-dashboard').parentElement as HTMLElement
    ).getBoundingClientRect();
    const pagination = screen.getByText(/of 30/).getBoundingClientRect();

    expect(search.width).toBeGreaterThanOrEqual(200);
    expect(overlaps(search, leftGroup)).toBe(false);
    expect(overlaps(search, pagination)).toBe(false);
  });

  [
    { columns: 5, width: 1440 },
    { columns: 3, width: 800 }
  ].forEach(({ columns, width }) => {
    it(`displays ${columns} cards per row at ${width}px`, async () => {
      initialize({ height: 800, viewMode: ViewMode.Cards, width });

      expect(await screen.findByText('Dashboard 30')).toBeInTheDocument();

      const cards = Array.from(
        document.querySelectorAll<HTMLElement>('[data-item-title]')
      );
      const firstRowTop = cards[0].getBoundingClientRect().top;

      expect(
        cards.filter((card) => card.getBoundingClientRect().top === firstRowTop)
      ).toHaveLength(columns);
    });
  });
});
