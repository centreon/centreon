import { SnackbarProvider, TestQueryProvider } from '@centreon/ui';

import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';

import type { Dashboard } from '../../../api/models';
import { labelDelete, labelDuplicate } from '../../../translatedLabels';
import {
  labelMoreActions,
  labelShareWithContacts
} from '../DashboardListing/translatedLabels';
import DashboardCardActions from './DashboardCardActions';

const renderActions = ({
  canEdit,
  isFavorite = false
}: {
  canEdit: boolean;
  isFavorite?: boolean;
}): void => {
  render(
    <MemoryRouter>
      <SnackbarProvider>
        <TestQueryProvider>
          <div className="group">
            <button type="button">Tile</button>
            <DashboardCardActions
              canEdit={canEdit}
              dashboard={{ id: 1, isFavorite, name: 'Network' } as Dashboard}
              isFetchingListing={false}
            />
          </div>
        </TestQueryProvider>
      </SnackbarProvider>
    </MemoryRouter>
  );
};

const favoriteName = 'FavoriteIconButton';

describe('Dashboard card actions', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('only offers the favorite to a user who cannot edit the dashboard', () => {
    renderActions({ canEdit: false });

    expect(screen.getByLabelText(favoriteName)).toBeInTheDocument();
    expect(
      screen.queryByLabelText(labelShareWithContacts)
    ).not.toBeInTheDocument();
    expect(screen.queryByLabelText(labelMoreActions)).not.toBeInTheDocument();
  });

  it('shows the actions once the keyboard is inside the tile', async () => {
    renderActions({ canEdit: true });

    const share = screen.getByLabelText(labelShareWithContacts);
    expect(share).not.toBeVisible();

    await userEvent.tab();

    await waitFor(() => expect(share).toBeVisible());
  });

  it('keeps the heart of a favorite visible', () => {
    renderActions({ canEdit: true, isFavorite: true });

    expect(screen.getByLabelText(favoriteName)).toBeVisible();
    expect(screen.getByLabelText(labelShareWithContacts)).not.toBeVisible();
  });

  it('opens the other actions of the dashboard', async () => {
    renderActions({ canEdit: true });

    await userEvent.click(screen.getByLabelText(labelMoreActions));

    expect(await screen.findByText(labelDuplicate)).toBeVisible();
    expect(screen.getByText(labelDelete)).toBeVisible();
  });
});
