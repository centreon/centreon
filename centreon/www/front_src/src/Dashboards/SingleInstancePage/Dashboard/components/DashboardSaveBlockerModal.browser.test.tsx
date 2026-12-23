import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';

import { isRedirectionBlockedAtom } from '../atoms';
import { labelSave } from '../translatedLabels';
import DashboardSaveBlockerModal from './DashboardSaveBlockerModal';

const { proceedNavigation, saveDashboard } = rs.hoisted(() => ({
  proceedNavigation: rs.fn(),
  saveDashboard: rs.fn()
}));

rs.mock('../hooks/useDashboardSaveBlocker', () => ({
  default: () => ({ blockNavigation: rs.fn(), proceedNavigation })
}));

rs.mock('../hooks/useSaveDashboard', () => ({
  default: () => ({ saveDashboard })
}));

describe('Dashboard save blocker modal', () => {
  it('leaves the page once the dashboard is captured', async () => {
    let endCapture = (): void => undefined;
    saveDashboard.mockReturnValue(
      new Promise<void>((resolve) => {
        endCapture = resolve;
      })
    );
    const store = createStore();
    store.set(isRedirectionBlockedAtom, true);

    render(
      <Provider store={store}>
        <DashboardSaveBlockerModal />
      </Provider>
    );

    await userEvent.click(screen.getByRole('button', { name: labelSave }));

    expect(saveDashboard).toHaveBeenCalledTimes(1);
    expect(proceedNavigation).not.toHaveBeenCalled();

    endCapture();

    await waitFor(() => expect(proceedNavigation).toHaveBeenCalledTimes(1));
  });
});
