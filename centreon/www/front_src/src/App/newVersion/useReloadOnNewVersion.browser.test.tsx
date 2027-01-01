import {
  federatedModulesAtom,
  federatedWidgetsAtom
} from '@centreon/ui-context';

import { rs } from '@rstest/core';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@test-setup/render';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';
import { Link, MemoryRouter } from 'react-router';

import { checkInterval, useReloadOnNewVersion } from './useReloadOnNewVersion';

const moduleFile = './modules/centreon-map/static/moduleFederation.json';
const widgetFile =
  './widgets/centreon-widget-text/static/moduleFederation.json';

// The script of the application, as in the built page. Its type keeps the browser
// from running it.
const loadedScript = document.createElement('script');
loadedScript.type = 'text/plain';
loadedScript.setAttribute('src', './static/main.old.js');

const reload = rs.fn();
let queryClient: QueryClient;
let served: Record<string, string>;

const Application = (): ReactElement => {
  useReloadOnNewVersion(reload);

  return (
    <>
      <Link to="/hosts">Hosts</Link>
      <Link to="/services">Services</Link>
      <Link to="/services?page=2">Next</Link>
    </>
  );
};

const renderApplication = (): void => {
  const store = createStore();
  const extension = {
    federatedComponentsConfiguration: [],
    federatedPages: [],
    moduleFederationName: 'extension',
    remoteEntry: 'remoteEntry.old.js'
  };

  render(
    <QueryClientProvider client={queryClient}>
      <Provider store={store}>
        <MemoryRouter initialEntries={['/home']}>
          <Application />
        </MemoryRouter>
      </Provider>
    </QueryClientProvider>
  );

  // The application loads them after its first render.
  act(() => {
    store.set(federatedModulesAtom, [
      { ...extension, moduleName: 'centreon-map' },
      {
        ...extension,
        moduleName: 'remote-module',
        remoteUrl: 'https://example.com'
      }
    ]);
    store.set(federatedWidgetsAtom, [
      { ...extension, moduleName: 'centreon-widget-text' },
      // Built with the application.
      { ...extension, moduleName: 'centreon-widget-data', remoteEntry: '' }
    ]);
  });
};

const open = (name: string): Promise<void> =>
  userEvent.click(screen.getByRole('link', { name }));

const letTimePass = (duration = checkInterval): void => {
  const now = Date.now();
  rs.spyOn(Date, 'now').mockReturnValue(now + duration);
};

const waitForCheck = async (): Promise<void> => {
  await waitFor(() => expect(window.fetch).toHaveBeenCalledTimes(3));
  await new Promise((resolve) => setTimeout(resolve, 50));
};

const detectNewVersion = async (): Promise<void> => {
  renderApplication();
  served[moduleFile] = '{"remoteEntry":"remoteEntry.new.js"}';
  letTimePass();
  await open('Hosts');
  await waitForCheck();
};

describe('New version of the platform', () => {
  beforeEach(() => {
    expect.hasAssertions();
    reload.mockReset();
    queryClient = new QueryClient();
    document.head.append(loadedScript);
    const entry = JSON.stringify({ remoteEntry: 'remoteEntry.old.js' });
    served = {
      './index.html': document.documentElement.outerHTML,
      [moduleFile]: entry,
      [widgetFile]: entry
    };
    rs.spyOn(window, 'fetch').mockImplementation((address) => {
      const content = served[(address as string).replace(/\?t=\d+$/, '')];

      return Promise.resolve(
        content
          ? new Response(content)
          : new Response('<script src="./static/error.js"></script>', {
              status: 404
            })
      );
    });
  });

  afterEach(() => {
    loadedScript.remove();
  });

  it.each([
    [
      'the application',
      './index.html',
      '<html><body><script src="./static/main.new.js"></script></body></html>'
    ],
    ['a module', moduleFile, '{"remoteEntry":"remoteEntry.new.js"}'],
    ['a widget', widgetFile, '{"remoteEntry":"remoteEntry.new.js"}']
  ])(
    'loads the new version of %s at the next change of page only',
    async (_, file, content) => {
      renderApplication();
      served[file] = content;
      letTimePass();

      await open('Hosts');
      await waitForCheck();
      expect(reload).not.toHaveBeenCalled();

      await open('Services');
      expect(reload).toHaveBeenCalledTimes(1);
    }
  );

  it('checks when the tab is shown again, and keeps the page in use', async () => {
    renderApplication();
    served[moduleFile] = '{"remoteEntry":"remoteEntry.new.js"}';
    letTimePass();

    document.dispatchEvent(new Event('visibilitychange'));
    await waitForCheck();
    expect(reload).not.toHaveBeenCalled();

    await open('Hosts');
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('does not check while the tab is hidden', () => {
    renderApplication();
    letTimePass();
    rs.spyOn(Document.prototype, 'hidden', 'get').mockReturnValue(true);

    document.dispatchEvent(new Event('visibilitychange'));

    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('asks for the files at the addresses the application loads', async () => {
    renderApplication();
    letTimePass();

    await open('Hosts');
    await waitForCheck();

    const timestamp = `?t=${Date.now()}`;
    expect(rs.mocked(window.fetch).mock.calls.map(([path]) => path)).toEqual([
      './index.html',
      `${moduleFile}${timestamp}`,
      `${widgetFile}${timestamp}`
    ]);
  });

  it('changes nothing when the version is the same', async () => {
    renderApplication();
    letTimePass();

    await open('Hosts');
    await waitForCheck();
    await open('Services');

    expect(reload).not.toHaveBeenCalled();
    expect(window.fetch).toHaveBeenCalledTimes(3);
    expect(window.fetch).toHaveBeenCalledWith('./index.html', {
      cache: 'no-store'
    });
  });

  it('ignores the scripts added to the page by a proxy', async () => {
    renderApplication();
    served['./index.html'] += '<script src="/proxy/agent.js?id=42"></script>';
    letTimePass();

    await open('Hosts');
    await waitForCheck();
    await open('Services');

    expect(reload).not.toHaveBeenCalled();
  });

  it('keeps the page when only its parameters change', async () => {
    await detectNewVersion();

    await open('Services');
    expect(reload).toHaveBeenCalledTimes(1);

    await open('Next');
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('waits for the end of the full screen', async () => {
    await detectNewVersion();
    const fullscreenElement = rs
      .spyOn(Document.prototype, 'fullscreenElement', 'get')
      .mockReturnValue(document.body);

    await open('Services');
    expect(reload).not.toHaveBeenCalled();

    fullscreenElement.mockReturnValue(null);
    await open('Hosts');
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('waits for the end of a save', async () => {
    await detectNewVersion();
    let finishSave = (): void => undefined;
    const save = new Promise<void>((resolve) => {
      finishSave = resolve;
    });
    const saved = queryClient
      .getMutationCache()
      .build(queryClient, { mutationFn: () => save })
      .execute(undefined);

    await open('Services');
    expect(reload).not.toHaveBeenCalled();

    finishSave();
    await saved;
    await open('Hosts');
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('remembers a new version when the platform does not answer afterwards', async () => {
    await detectNewVersion();
    served = {};
    letTimePass();

    document.dispatchEvent(new Event('visibilitychange'));
    await open('Services');

    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('finds a new version when another file cannot be read', async () => {
    renderApplication();
    served = {
      [moduleFile]: '<html></html>',
      [widgetFile]: '{"remoteEntry":"remoteEntry.new.js"}'
    };
    letTimePass();

    await open('Hosts');
    await waitForCheck();
    await open('Services');

    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('does not take the answers of an update in progress for a new version', async () => {
    renderApplication();
    served = { [moduleFile]: '<html></html>' };
    letTimePass();

    await open('Hosts');
    await waitForCheck();
    await open('Services');

    expect(reload).not.toHaveBeenCalled();
  });

  it('does not check again within the interval', async () => {
    renderApplication();
    letTimePass(checkInterval - 1000);

    await open('Hosts');
    await open('Services');

    expect(window.fetch).not.toHaveBeenCalled();
  });
});
