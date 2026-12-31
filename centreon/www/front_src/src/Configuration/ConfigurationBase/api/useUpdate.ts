// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { Method, ResponseError, useMutationQuery } from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import { useAtomValue } from 'jotai';

import { configurationAtom } from '../atoms';
import { conflictStatus } from './conflict';

interface UseUpdateProps {
  updateMutation: (
    id: number
  ) => (
    payload: Record<string, string | Array<number> | object | null>
  ) => Promise<object | ResponseError>;
}

const useUpdate = (): UseUpdateProps => {
  const configuration = useAtomValue(configurationAtom);

  const getEndpoint = configuration?.api?.endpoints?.update;
  const method = configuration?.api?.methods?.update as Method;

  const queryClient = useQueryClient();
  const writeBaseEndpoint = configuration?.api?.writeBaseEndpoint;

  const { mutateAsync } = useMutationQuery({
    baseEndpoint: writeBaseEndpoint,
    getEndpoint,
    // The form reports those on its fields.
    httpCodesBypassErrorSnackbar: [
      ...(configuration?.api?.fieldErrorStatuses ?? []),
      ...(configuration?.api?.conflictField ? [conflictStatus] : [])
    ],
    method: method || Method.PUT,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['listResources'] });
      queryClient.resetQueries({ queryKey: ['getDetails'] });
    }
  });
  const updateMutation = (id: number) => (payload) => {
    return mutateAsync({ _meta: { id }, payload });
  };

  return {
    updateMutation
  };
};

export default useUpdate;
