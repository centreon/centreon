import { act, type RenderHookResult, renderHook } from '@testing-library/react';
import type { ReactNode } from 'react';
import { MemoryRouter, useNavigate } from 'react-router';

import useApp from './useApp';

const mockSendRequest = jest.fn();

jest.mock('@centreon/ui', () => ({
  getData: jest.fn(),
  useRequest: () => ({ sendRequest: mockSendRequest }),
  useSnackbar: () => ({ showErrorMessage: jest.fn() })
}));

// The React routes of the menu, by their topology page, as the menu loads
// them.
jest.mock('../Navigation/useNavigation', () => ({
  __esModule: true,
  default: () => ({
    getNavigation: jest.fn(),
    reactRoutes: {
      '/administration/sessions': '504',
      '/home/dashboards': '104'
    }
  })
}));

jest.mock('./usePendo', () => ({ __esModule: true, default: jest.fn() }));

const keepAliveEndpoint =
  './api/internal.php?object=centreon_keepalive&action=keepAlive';
const keepAliveInterval = 15_000;

// The keep-alive requests sent so far, by their endpoint.
const getKeepAlives = (): Array<string> =>
  mockSendRequest.mock.calls
    .map(([{ endpoint }]) => endpoint as string)
    .filter((endpoint) => endpoint.startsWith(keepAliveEndpoint));

const renderApp = (
  pathname: string
): RenderHookResult<ReturnType<typeof useNavigate>, unknown> =>
  renderHook(
    () => {
      useApp();

      return useNavigate();
    },
    {
      wrapper: ({ children }: { children: ReactNode }) => (
        <MemoryRouter initialEntries={[pathname]}>{children}</MemoryRouter>
      )
    }
  );

describe('the keep-alive of the app', () => {
  beforeEach(() => {
    jest.useFakeTimers();
    mockSendRequest.mockReset();
    mockSendRequest.mockResolvedValue({});
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  it('sends the topology page of a React page, at once and at every tick', () => {
    renderApp('/administration/sessions');

    expect(getKeepAlives()).not.toHaveLength(0);
    expect(getKeepAlives()).toEqual(
      getKeepAlives().map(() => `${keepAliveEndpoint}&page=504`)
    );
    const sentAtLoad = getKeepAlives().length;

    act(() => {
      jest.advanceTimersByTime(keepAliveInterval);
    });

    expect(getKeepAlives()).toHaveLength(sentAtLoad + 1);
    expect(getKeepAlives().at(-1)).toBe(`${keepAliveEndpoint}&page=504`);
  });

  it('sends the new page at once when the React page changes, and at the next ticks', () => {
    const { result } = renderApp('/administration/sessions');
    const sentBefore = getKeepAlives().length;

    act(() => {
      result.current('/home/dashboards');
    });

    // before any tick: the page is not 15 seconds late
    expect(getKeepAlives()).toHaveLength(sentBefore + 1);
    expect(getKeepAlives().at(-1)).toBe(`${keepAliveEndpoint}&page=104`);

    act(() => {
      jest.advanceTimersByTime(keepAliveInterval);
    });

    // the interval reads the page of now, not the one it was set up with
    expect(getKeepAlives()).toHaveLength(sentBefore + 2);
    expect(getKeepAlives().at(-1)).toBe(`${keepAliveEndpoint}&page=104`);
  });

  it('sends no page from a legacy page, whose header records it', () => {
    const { result } = renderApp('/administration/sessions');
    const sentBefore = getKeepAlives().length;

    act(() => {
      result.current('/main.php?p=60301');
    });

    // nothing to send at once: no page to record
    expect(getKeepAlives()).toHaveLength(sentBefore);

    act(() => {
      jest.advanceTimersByTime(keepAliveInterval);
    });

    expect(getKeepAlives()).toHaveLength(sentBefore + 1);
    expect(getKeepAlives().at(-1)).toBe(keepAliveEndpoint);
  });

  it('sends no page when the app opens on a legacy page', () => {
    renderApp('/main.php?p=60301');

    act(() => {
      jest.advanceTimersByTime(keepAliveInterval);
    });

    expect(getKeepAlives()).not.toHaveLength(0);
    expect(getKeepAlives()).toEqual(
      getKeepAlives().map(() => keepAliveEndpoint)
    );
  });
});
