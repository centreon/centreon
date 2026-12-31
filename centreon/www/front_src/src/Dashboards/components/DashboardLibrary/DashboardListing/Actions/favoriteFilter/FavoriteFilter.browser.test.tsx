import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';

import { labelFavoriteFilter } from '../../../../../translatedLabels';
import { onlyFavoriteDashboardsAtom } from './atoms';
import FavoriteFilter from './FavorieFilter';

describe('Favorite filter', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('tells whether only the favorite dashboards are shown', async () => {
    const store = createStore();
    render(
      <Provider store={store}>
        <FavoriteFilter />
      </Provider>
    );

    const button = screen.getByRole('button', { name: labelFavoriteFilter });

    expect(button).toHaveAttribute('aria-pressed', 'false');

    await userEvent.click(button);

    expect(button).toHaveAttribute('aria-pressed', 'true');
    expect(store.get(onlyFavoriteDashboardsAtom)).toBe(true);
  });
});
