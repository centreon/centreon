import { federatedModulesAtom } from '@centreon/ui-context';

import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';
import { lazy, type ReactElement, useEffect } from 'react';
import { Link, MemoryRouter, useLocation, useSearchParams } from 'react-router';

import type Navigation from '../../Navigation/models';
import navigationAtom from '../../Navigation/navigationAtoms';
import internalPagesRoutes from '../../reactRoutes';
import ReactRouter from '.';

const searchPagePath = '/monitoring/search';
const otherPagePath = '/monitoring/other';

const labelOpenTheOtherPage = 'Open the other page';
const labelLastDay = 'Last day';
const labelOtherPage = 'Other page';

type Page = () => ReactElement;

// A page that keeps its period in its address, and writes the default one when
// there is none.
const SearchPage = lazy(
  async (): Promise<{ default: Page }> => ({
    default: (): ReactElement => {
      const [parameters, setParameters] = useSearchParams();
      const period = parameters.get('period');

      useEffect(() => {
        if (!period) {
          setParameters({ period: 'hour' }, { replace: true });
        }
      }, [period]);

      return <p>Period: {period}</p>;
    }
  })
);

const OtherPage = lazy(
  async (): Promise<{ default: Page }> => ({
    default: (): ReactElement => <p>{labelOtherPage}</p>
  })
);

const testRoutes = [
  { comp: SearchPage, path: searchPagePath },
  { comp: OtherPage, path: otherPagePath }
];

const navigation: Navigation = {
  result: testRoutes.map(({ path }) => ({
    is_react: true,
    label: path,
    page: path,
    url: path
  })),
  status: true
};

const Address = (): ReactElement => {
  const { pathname, search } = useLocation();

  return <output>{`${pathname}${search}`}</output>;
};

const renderApplication = (): void => {
  const store = createStore();
  store.set(navigationAtom, navigation);
  store.set(federatedModulesAtom, []);

  render(
    <Provider store={store}>
      <MemoryRouter initialEntries={[searchPagePath]}>
        <Link to={otherPagePath}>{labelOpenTheOtherPage}</Link>
        <Link to={`${searchPagePath}?period=day`}>{labelLastDay}</Link>
        <Address />
        <ReactRouter />
      </MemoryRouter>
    </Provider>
  );
};

describe('Router of the pages', () => {
  beforeAll(() => {
    internalPagesRoutes.push(...testRoutes);
  });

  afterAll(() => {
    internalPagesRoutes.splice(
      internalPagesRoutes.length - testRoutes.length,
      testRoutes.length
    );
  });

  it('leaves a page that keeps its state in its address', async () => {
    renderApplication();
    expect(await screen.findByText('Period: hour')).toBeInTheDocument();

    await userEvent.click(
      screen.getByRole('link', { name: labelOpenTheOtherPage })
    );

    expect(await screen.findByText(labelOtherPage)).toBeInTheDocument();
    // The former page fades out, then goes.
    await waitFor(() =>
      expect(screen.queryByText(/^Period/)).not.toBeInTheDocument()
    );
    expect(screen.getByRole('status')).toHaveTextContent(otherPagePath);
    expect(screen.getByText(labelOtherPage)).toBeInTheDocument();
  });

  it('gives a change of the query string to the page shown', async () => {
    renderApplication();
    await screen.findByText('Period: hour');

    await userEvent.click(screen.getByRole('link', { name: labelLastDay }));

    expect(await screen.findByText('Period: day')).toBeInTheDocument();
  });
});
