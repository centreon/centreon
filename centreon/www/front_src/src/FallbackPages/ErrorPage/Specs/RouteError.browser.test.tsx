import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import i18next from 'i18next';
import type { ComponentType, ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { createMemoryRouter, RouterProvider } from 'react-router';

import { rootRoute } from '../../../Main/routes';
import {
  labelGoToTheHomePage,
  labelReloadThePage,
  labelSomethingWentWrong
} from '../translatedLabels';

const labelCentreonLogo = 'Centreon Logo';

// The application shell, above every page, fails.
const BrokenShell = (): ReactElement => {
  throw new Error('The shell failed');
};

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
});
