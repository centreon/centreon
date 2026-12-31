import {
  federatedModulesAtom,
  federatedWidgetsAtom
} from '@centreon/ui-context';

import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';
import { Link, MemoryRouter } from 'react-router';

import { checkInterval, useReloadOnNewVersion } from './useReloadOnNewVersion';

const moduleFile = './modules/centreon-map/static/moduleFederation.json';
const widgetFile =
  './widgets/centreon-widget-text/static/moduleFederation.json';

const reload = rs.fn();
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
  store.set(federatedModulesAtom, [
    { ...extension, moduleName: 'centreon-map' }
  ]);
  store.set(federatedWidgetsAtom, [
    { ...extension, moduleName: 'centreon-widget-text' },
    // Built with the application.
    { ...extension, moduleName: 'centreon-widget-data', remoteEntry: '' }
  ]);

  render(
    <Provider store={store}>
      <MemoryRouter initialEntries={['/home']}>
        <Application />
      </MemoryRouter>
    </Provider>
  );
};

const open = (name: string): Promise<void> =>
  userEvent.click(screen.getByRole('link', { name }));

const letTimePass = (duration = checkInterval): void => {
  const now = Date.now();
  rs.spyOn(Date, 'now').mockReturnValue(now + duration);
};

// The files are read one after the other: wait for the last answer.
const waitForCheck = async (): Promise<void> => {
  await waitFor(() => expect(window.fetch).toHaveBeenCalledTimes(3));
  await new Promise((resolve) => setTimeout(resolve, 50));
};

describe('New version of the platform', () => {
  beforeEach(() => {
    expect.hasAssertions();
    reload.mockReset();
    const entry = JSON.stringify({ remoteEntry: 'remoteEntry.old.js' });
    served = {
      './index.html': document.documentElement.outerHTML,
      [moduleFile]: entry,
      [widgetFile]: entry
    };
    rs.spyOn(window, 'fetch').mockImplementation(async (path) =>
      served[path as string]
        ? new Response(served[path as string])
        : new Response('', { status: 404 })
    );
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

  it('changes nothing when the version is the same', async () => {
    renderApplication();
    letTimePass();

    await open('Hosts');
    await waitForCheck();
    await open('Services');

    expect(reload).not.toHaveBeenCalled();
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
