import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import i18next from 'i18next';
import { type ComponentType, lazy, type ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { createMemoryRouter, RouterProvider } from 'react-router';

import { rootRoute } from '../../../Main/routes';
import { lastAutomaticReloadKey } from '../chunkLoadError';
import {
  labelANewVersionOfCentreonIsAvailable,
  labelGoToTheHomePage,
  labelReloadThePage,
  labelSomethingWentWrong
} from '../translatedLabels';
import { pageReloader } from '../utils';

const labelCentreonLogo = 'Centreon Logo';

// The application shell, above every page, fails.
const BrokenShell = (): ReactElement => {
  throw new Error('The shell failed');
};

const OutdatedShell = lazy(
  (): Promise<{ default: ComponentType }> =>
    Promise.reject(
      new TypeError(
        'Failed to fetch dynamically imported module: https://centreon/static/main.js'
      )
    )
);

// The root route of the application, with its error boundary, around a shell
// that fails.
const renderRootRoute = (Component: ComponentType): void => {
  const router = createMemoryRouter([
    { ...rootRoute, Component, children: undefined }
  ]);

  render(<RouterProvider router={router} />);
};

describe('Root route error', () => {
  beforeAll(async () => {
    await i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
  });

  beforeEach(() => {
    expect.hasAssertions();
  });

  it('shows a full-page error page when the application shell fails', async () => {
    renderRootRoute(BrokenShell);

    expect(
      await screen.findByRole('region', { name: labelSomethingWentWrong })
    ).toBeVisible();
    expect(await screen.findByAltText(labelCentreonLogo)).toBeVisible();
    expect(
      screen.getByRole('button', { name: labelReloadThePage })
    ).toBeVisible();
    expect(
      screen.getByRole('link', { name: labelGoToTheHomePage })
    ).toHaveAttribute('href', '/');
  });

  it('reloads the page once when the chunk of the shell cannot be loaded', async () => {
    const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
      // The test page must stay.
    });
    renderRootRoute(OutdatedShell);

    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(
      screen.queryByRole('region', { name: labelSomethingWentWrong })
    ).not.toBeInTheDocument();
  });

  it('tells that a new version is available when the page was just reloaded automatically', async () => {
    const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
      // The test page must stay.
    });
    window.sessionStorage.setItem(lastAutomaticReloadKey, String(Date.now()));
    renderRootRoute(OutdatedShell);

    expect(
      await screen.findByRole('region', {
        name: labelANewVersionOfCentreonIsAvailable
      })
    ).toBeVisible();
    expect(reload).not.toHaveBeenCalled();
  });
});
