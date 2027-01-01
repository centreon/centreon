import { SnackbarProvider } from '@centreon/ui';
import { federatedModulesAtom } from '@centreon/ui-context';

import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { lazy, type ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { Link, MemoryRouter, useLocation } from 'react-router';

import ReactRouter from '../../../components/ReactRouter';
import { Remote } from '../../../federatedModules/Load';
import type { FederatedModule } from '../../../federatedModules/models';
import { labelCannotLoadModule } from '../../../federatedModules/translatedLabels';
import type Navigation from '../../../Navigation/models';
import navigationAtom from '../../../Navigation/navigationAtoms';
import internalPagesRoutes from '../../../reactRoutes';
import { lastAutomaticReloadKey } from '../chunkLoadError';
import {
  labelANewVersionOfCentreonIsAvailable,
  labelCopyTheErrorDetails,
  labelErrorDetailsCopied,
  labelFailedToCopyTheErrorDetails,
  labelGoToTheHomePage,
  labelReload,
  labelReloadThePage,
  labelSomethingWentWrong,
  labelTechnicalDetails,
  labelThisPageCouldNotBeDisplayed
} from '../translatedLabels';
import { pageReloader } from '../utils';

const brokenPagePath = '/monitoring/broken';
const outdatedPagePath = '/monitoring/outdated';
const workingPagePath = '/monitoring/working';
const modulePagePath = '/monitoring/module';
const brokenFormPagePath = '/monitoring/broken-form';
const pageThrowingNothingPath = '/monitoring/nothing';

const labelWorkingPage = 'Working page';
const labelOpenTheWorkingPage = 'Open the working page';
const labelListing = 'Listing';
const labelBackToTheListing = 'Back to the listing';
const errorMessage = 'Cannot read properties of undefined';

type Page = () => ReactElement;

// The pages are lazy, as every page of the application.
const BrokenPage = lazy(
  async (): Promise<{ default: Page }> => ({
    default: (): ReactElement => {
      throw new TypeError(errorMessage);
    }
  })
);

// A lazy page whose chunk is gone, as after a deployment.
const OutdatedPage = lazy(
  (): Promise<{ default: Page }> =>
    Promise.reject(
      Object.assign(new Error('Loading chunk 6357 failed.'), {
        name: 'ChunkLoadError'
      })
    )
);

const WorkingPage = lazy(
  async (): Promise<{ default: Page }> => ({
    default: (): ReactElement => <p>{labelWorkingPage}</p>
  })
);

const showListing = rs.fn();

// A listing whose form, opened by the query string, fails.
const BrokenFormPage = lazy(
  async (): Promise<{ default: Page }> => ({
    default: (): ReactElement => {
      if (useLocation().search.includes('mode=edit')) {
        throw new TypeError(errorMessage);
      }

      showListing();

      return <p>{labelListing}</p>;
    }
  })
);

// React components can throw anything, even nothing.
const PageThrowingNothing = lazy(
  async (): Promise<{ default: Page }> => ({
    default: (): ReactElement => {
      throw null;
    }
  })
);

const testRoutes = [
  { comp: BrokenPage, path: brokenPagePath },
  { comp: OutdatedPage, path: outdatedPagePath },
  { comp: WorkingPage, path: workingPagePath },
  { comp: BrokenFormPage, path: brokenFormPagePath },
  { comp: PageThrowingNothing, path: pageThrowingNothingPath }
];

// A module loaded before its update.
const outdatedModule = {
  federatedComponentsConfiguration: [],
  federatedPages: [{ component: './Page', route: modulePagePath }],
  moduleFederationName: 'outdatedModule',
  moduleName: 'outdated-module',
  remoteEntry: 'remoteEntry.0123.js'
} as unknown as FederatedModule;

const loadOutdatedModule = (): void => {
  Object.assign(window, {
    outdatedModule: {
      get: () =>
        Promise.reject(
          Object.assign(new Error('Loading chunk 42 failed.'), {
            name: 'ChunkLoadError'
          })
        )
    }
  });
};

const navigation: Navigation = {
  result: [...testRoutes, { path: modulePagePath }].map(({ path }) => ({
    is_react: true,
    label: path,
    page: path,
    url: path
  })),
  status: true
};

// The header and the menu stay outside the page area that ReactRouter
// renders.
const renderApplication = (path: string): void => {
  const store = createStore();
  store.set(navigationAtom, navigation);
  store.set(federatedModulesAtom, [outdatedModule]);

  render(
    <SnackbarProvider>
      <Provider store={store}>
        <MemoryRouter initialEntries={[path]}>
          <header>
            <Link to={workingPagePath}>{labelOpenTheWorkingPage}</Link>
            <Link to={brokenFormPagePath}>{labelBackToTheListing}</Link>
          </header>
          <ReactRouter />
        </MemoryRouter>
      </Provider>
    </SnackbarProvider>
  );
};

describe('Page error boundary', () => {
  beforeAll(async () => {
    await i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
    internalPagesRoutes.push(...testRoutes);
  });

  afterAll(() => {
    internalPagesRoutes.splice(
      internalPagesRoutes.length - testRoutes.length,
      testRoutes.length
    );
  });

  beforeEach(() => {
    expect.hasAssertions();
    showListing.mockReset();
  });

  it('shows an error page in the page area when a page fails, with the header still there', async () => {
    renderApplication(brokenPagePath);

    const errorPage = await screen.findByRole('region', {
      name: labelSomethingWentWrong
    });

    expect(errorPage).toHaveTextContent(labelThisPageCouldNotBeDisplayed);
    expect(
      screen.getByRole('button', { name: labelReloadThePage })
    ).toBeVisible();
    expect(
      screen.getByRole('link', { name: labelGoToTheHomePage })
    ).toHaveAttribute('href', '/');
    expect(screen.getByRole('banner')).toBeVisible();
    expect(
      screen.getByRole('link', { name: labelOpenTheWorkingPage })
    ).toBeVisible();
  });

  it('shows the error message in the collapsed technical details, never the stack', async () => {
    renderApplication(brokenPagePath);

    const details = await screen.findByText(`TypeError: ${errorMessage}`);

    expect(details).not.toBeVisible();
    expect(
      screen.getByRole('button', { name: labelTechnicalDetails })
    ).toHaveAttribute('aria-expanded', 'false');

    await userEvent.click(
      screen.getByRole('button', { name: labelTechnicalDetails })
    );

    await waitFor(() => expect(details).toBeVisible());
    expect(details.textContent).toBe(`TypeError: ${errorMessage}`);
    expect(
      screen.getByRole('button', { name: labelCopyTheErrorDetails })
    ).toBeVisible();
  });

  it.each([
    ['copied', labelErrorDetailsCopied, () => Promise.resolve()],
    [
      'not copied',
      labelFailedToCopyTheErrorDetails,
      () => Promise.reject(new Error('Not allowed'))
    ]
  ])('tells when the technical details are %s', async (_, message, copy) => {
    const writeText = rs
      .spyOn(navigator.clipboard, 'writeText')
      .mockImplementation(copy);
    renderApplication(brokenPagePath);

    await userEvent.click(
      await screen.findByRole('button', { name: labelTechnicalDetails })
    );
    await userEvent.click(
      await screen.findByRole('button', { name: labelCopyTheErrorDetails })
    );

    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(writeText).toHaveBeenCalledWith(`TypeError: ${errorMessage}`);
  });

  it('reloads the page when the reload button is clicked', async () => {
    const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
      // The test page must stay.
    });
    renderApplication(brokenPagePath);

    await userEvent.click(
      await screen.findByRole('button', { name: labelReloadThePage })
    );

    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('clears the error when the user navigates to another page', async () => {
    renderApplication(brokenPagePath);

    await screen.findByRole('region', { name: labelSomethingWentWrong });

    await userEvent.click(
      screen.getByRole('link', { name: labelOpenTheWorkingPage })
    );

    await waitFor(() =>
      expect(screen.getByText(labelWorkingPage)).toBeVisible()
    );
    await waitFor(() =>
      expect(
        screen.queryByRole('region', { name: labelSomethingWentWrong })
      ).not.toBeInTheDocument()
    );
  });

  it('clears the error when only the query string of the page changes', async () => {
    renderApplication(`${brokenFormPagePath}?mode=edit`);

    await screen.findByRole('region', { name: labelSomethingWentWrong });

    await userEvent.click(
      screen.getByRole('link', { name: labelBackToTheListing })
    );

    await waitFor(() => expect(screen.getByText(labelListing)).toBeVisible());
    expect(
      screen.queryByRole('region', { name: labelSomethingWentWrong })
    ).not.toBeInTheDocument();
  });

  it('does not run a failed page again while it fades out', async () => {
    renderApplication(`${brokenFormPagePath}?mode=edit`);
    await screen.findByRole('region', { name: labelSomethingWentWrong });

    await userEvent.click(
      screen.getByRole('link', { name: labelOpenTheWorkingPage })
    );

    await waitFor(() =>
      expect(screen.getByText(labelWorkingPage)).toBeVisible()
    );
    await waitFor(() =>
      expect(
        screen.queryByRole('region', { name: labelSomethingWentWrong })
      ).not.toBeInTheDocument()
    );
    expect(showListing).not.toHaveBeenCalled();
  });

  it('shows the error page when nothing is thrown', async () => {
    renderApplication(pageThrowingNothingPath);

    expect(
      await screen.findByRole('region', { name: labelSomethingWentWrong })
    ).toBeInTheDocument();
  });

  it('reloads the page once when the chunk of a page cannot be loaded', async () => {
    const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
      // The test page must stay.
    });
    renderApplication(outdatedPagePath);

    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(
      Number(window.sessionStorage.getItem(lastAutomaticReloadKey))
    ).toBeGreaterThan(0);
    expect(
      screen.queryByRole('region', { name: labelSomethingWentWrong })
    ).not.toBeInTheDocument();
  });

  it('reloads the page once when the page of a module cannot be loaded', async () => {
    const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
      // The test page must stay.
    });
    loadOutdatedModule();
    renderApplication(modulePagePath);

    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(screen.getByRole('banner')).toBeVisible();
  });

  it.each([
    ['with', { height: 30, width: 30 }],
    ['without', undefined]
  ])(
    'keeps the rest of the page when a component %s a skeleton cannot be loaded',
    async (_, styleMenuSkeleton) => {
      const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
        // The test page must stay.
      });
      loadOutdatedModule();
      render(
        <>
          <p>{labelWorkingPage}</p>
          <Remote
            component="./Component"
            isFederatedComponent
            moduleFederationName={outdatedModule.moduleFederationName}
            moduleName={outdatedModule.moduleName}
            remoteEntry={outdatedModule.remoteEntry}
            styleMenuSkeleton={styleMenuSkeleton}
          />
        </>
      );

      expect(await screen.findByText(labelCannotLoadModule)).toBeVisible();
      expect(screen.getByText(labelWorkingPage)).toBeVisible();
      expect(reload).not.toHaveBeenCalled();
    }
  );

  it('tells that a new version is available when the page was just reloaded automatically', async () => {
    const reload = rs.spyOn(pageReloader, 'reload').mockImplementation(() => {
      // The test page must stay.
    });
    window.sessionStorage.setItem(lastAutomaticReloadKey, String(Date.now()));
    renderApplication(outdatedPagePath);

    // The page fades in.
    await waitFor(() =>
      expect(
        screen.getByRole('region', {
          name: labelANewVersionOfCentreonIsAvailable
        })
      ).toBeVisible()
    );
    expect(reload).not.toHaveBeenCalled();
    expect(
      screen.queryByRole('region', { name: labelSomethingWentWrong })
    ).not.toBeInTheDocument();
    expect(screen.getByRole('banner')).toBeVisible();

    expect(screen.getByText(labelTechnicalDetails)).toBeVisible();
    expect(
      screen.getByText('ChunkLoadError: Loading chunk 6357 failed.')
    ).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: labelReload }));

    expect(reload).toHaveBeenCalledTimes(1);
  });
});
