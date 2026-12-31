// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { TextDecoder, TextEncoder } from 'node:util';

import {
  RenderResult,
  render,
  screen,
  waitFor
} from '@centreon/ui/test/testRenderer';
import { federatedModulesAtom } from '@centreon/ui-context';

import { createStore, Provider } from 'jotai';
import { BrowserRouter } from 'react-router';

import { labelYouAreNotAllowedToSeeThisPage } from '../../FallbackPages/NotAllowedPage/translatedLabels';
import { labelThisPageCouldNotBeFound } from '../../FallbackPages/NotFoundPage/translatedLabels';
import { retrievedFederatedModule } from '../../federatedModules/mocks';
import {
  retrievedNavigation,
  retrievedNavigationWithAnEmptySet
} from '../../Navigation/mocks';
import navigationAtom from '../../Navigation/navigationAtoms';
import ReactRouter from '.';

Object.assign(global, { TextDecoder, TextEncoder });

const labelResourceStatus = 'Resource Status page';
const labelAboutPage = 'About page';

jest.mock('../../Resources', () => {
  const Resources = (): JSX.Element => <p>{labelResourceStatus}</p>;

  return {
    __esModule: true,
    default: Resources
  };
});

jest.mock('../../About/About', () => {
  const { useSearchParams } = jest.requireActual('react-router');

  const About = (): JSX.Element => {
    const [searchParams] = useSearchParams();
    const id = searchParams.get('id');

    return <p>{id ? `${labelAboutPage} id=${id}` : labelAboutPage}</p>;
  };

  return {
    __esModule: true,
    default: About
  };
});

const renderReactRouter = (navigation = retrievedNavigation): RenderResult => {
  const store = createStore();
  store.set(navigationAtom, navigation);
  store.set(federatedModulesAtom, [retrievedFederatedModule]);

  return render(
    <BrowserRouter>
      <Provider store={store}>
        <ReactRouter />
      </Provider>
    </BrowserRouter>
  );
};

describe('React Router', () => {
  afterEach(() => {
    window.history.pushState({}, '', '/');
  });

  it('displays the page when the page exists and the user is allowed', async () => {
    window.history.pushState({}, '', '/monitoring/resources');

    renderReactRouter();

    await waitFor(() => {
      expect(screen.getByText(labelResourceStatus)).toBeInTheDocument();
    });
  });

  it('displays the fallback page with an error message when the page is not found', async () => {
    window.history.pushState({}, '', '/not-found');

    renderReactRouter();

    await waitFor(() => {
      expect(
        screen.getByText(labelThisPageCouldNotBeFound)
      ).toBeInTheDocument();
    });

    expect(screen.getByText('404')).toBeInTheDocument();
    expect(
      screen.getByText('This page could not be found')
    ).toBeInTheDocument();
  });

  it('displays the fallback page with an error message when the user is not allowed', async () => {
    window.history.pushState({}, '', '/monitoring/resources');

    renderReactRouter(retrievedNavigationWithAnEmptySet);

    await waitFor(() => {
      expect(
        screen.getByText(labelYouAreNotAllowedToSeeThisPage)
      ).toBeInTheDocument();
    });

    expect(screen.getByText('Lost in space?')).toBeInTheDocument();
    expect(
      screen.getByText('You are not allowed to see this page')
    ).toBeInTheDocument();
  });

  it('displays the about page even when the user has no allowed page', async () => {
    window.history.pushState({}, '', '/administration/about');

    renderReactRouter(retrievedNavigationWithAnEmptySet);

    await waitFor(() => {
      expect(screen.getByText(labelAboutPage)).toBeInTheDocument();
    });
  });

  it('gives the page the query string of the URL it was loaded with', async () => {
    window.history.pushState({}, '', '/administration/about?id=12&mode=edit');

    renderReactRouter(retrievedNavigationWithAnEmptySet);

    await waitFor(() => {
      expect(screen.getByText(`${labelAboutPage} id=12`)).toBeInTheDocument();
    });
  });
});
