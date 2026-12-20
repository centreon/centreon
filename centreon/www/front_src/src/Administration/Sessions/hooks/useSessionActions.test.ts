import { act, renderHook } from '@testing-library/react';

import {
  labelActionUnconfirmed,
  labelLdapSynchronizationRequested,
  labelUserDisconnected
} from '../translatedLabels';
import { useLogoutUser } from './useLogoutUser';
import { useRequestLdapSynchronization } from './useRequestLdapSynchronization';

const mockMutateAsync = jest.fn();
const mockUseMutationQuery = jest.fn();
const mockReload = jest.fn();
const mockShowErrorMessage = jest.fn();
const mockShowSuccessMessage = jest.fn();

jest.mock('@centreon/ui', () => ({
  Method: { DELETE: 'DELETE', POST: 'POST' },
  useMutationQuery: (props: unknown) => {
    mockUseMutationQuery(props);

    return {
      isMutating: false,
      mutateAsync: mockMutateAsync
    };
  },
  useSnackbar: () => ({
    showErrorMessage: mockShowErrorMessage,
    showSuccessMessage: mockShowSuccessMessage
  })
}));

jest.mock('react-i18next', () => ({
  useTranslation: () => ({ t: (label: string) => label })
}));

jest.mock('./useReloadSessions', () => ({
  useReloadSessions: () => mockReload
}));

// Each action as the dialogs run it: rendered first, then called.
const actions = [
  {
    name: 'logout',
    render: (): ((userId: number) => Promise<boolean>) =>
      renderHook(() => useLogoutUser()).result.current.logoutUser,
    successLabel: labelUserDisconnected
  },
  {
    name: 'LDAP synchronization',
    render: (): ((userId: number) => Promise<boolean>) =>
      renderHook(() => useRequestLdapSynchronization()).result.current
        .requestLdapSynchronization,
    successLabel: labelLdapSynchronizationRequested
  }
];

describe.each(actions)('the $name of a user', ({ render, successLabel }) => {
  beforeEach(() => {
    jest.clearAllMocks();
  });

  it('tells it done once the API confirms it, then reloads the sessions', async () => {
    mockMutateAsync.mockResolvedValue({ isError: false, message: '' });

    const run = render();
    let isDone = false;
    await act(async () => {
      isDone = await run(2);
    });

    expect(isDone).toBe(true);
    expect(mockMutateAsync).toHaveBeenCalledWith({ _meta: { userId: 2 } });
    expect(mockShowSuccessMessage).toHaveBeenCalledWith(successLabel);
    expect(mockShowErrorMessage).not.toHaveBeenCalled();
    expect(mockReload).toHaveBeenCalledTimes(1);
  });

  it('leaves a refusal to the snackbar of the mutation, then reloads the sessions', async () => {
    mockMutateAsync.mockResolvedValue({
      isError: true,
      message: 'Forbidden',
      statusCode: 403
    });

    const run = render();
    let isDone = true;
    await act(async () => {
      isDone = await run(2);
    });

    expect(isDone).toBe(false);
    expect(mockShowSuccessMessage).not.toHaveBeenCalled();
    expect(mockShowErrorMessage).not.toHaveBeenCalled();
    expect(mockReload).toHaveBeenCalledTimes(1);
    // the mutation shows the refusal: it is not among the bypassed statuses
    expect(
      mockUseMutationQuery.mock.lastCall?.[0].httpCodesBypassErrorSnackbar
    ).not.toContain(403);
  });

  it.each([0, 500, 502, 503, 504])(
    'tells an unconfirmed answer, %d, in one message: the mutation shows none',
    async (statusCode) => {
      mockMutateAsync.mockResolvedValue({
        isError: true,
        message: 'Failed',
        statusCode
      });

      const run = render();
      let isDone = true;
      await act(async () => {
        isDone = await run(2);
      });

      expect(isDone).toBe(false);
      expect(mockShowErrorMessage).toHaveBeenCalledTimes(1);
      expect(mockShowErrorMessage).toHaveBeenCalledWith(labelActionUnconfirmed);
      expect(
        mockUseMutationQuery.mock.lastCall?.[0].httpCodesBypassErrorSnackbar
      ).toContain(statusCode);
      expect(mockReload).toHaveBeenCalledTimes(1);
    }
  );

  it('tells it unconfirmed when the request fails, logs why, then reloads the sessions', async () => {
    const failure = new Error('network down');
    mockMutateAsync.mockRejectedValue(failure);
    const consoleError = jest
      .spyOn(console, 'error')
      .mockImplementation(() => undefined);

    const run = render();
    let isDone = true;
    await act(async () => {
      isDone = await run(2);
    });

    expect(isDone).toBe(false);
    expect(consoleError).toHaveBeenCalledWith(failure);
    expect(mockShowErrorMessage).toHaveBeenCalledWith(labelActionUnconfirmed);
    expect(mockShowSuccessMessage).not.toHaveBeenCalled();
    expect(mockReload).toHaveBeenCalledTimes(1);
    consoleError.mockRestore();
  });
});
