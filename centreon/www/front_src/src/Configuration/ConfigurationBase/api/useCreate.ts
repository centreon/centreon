import { Method, ResponseError, useMutationQuery } from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import { useAtomValue } from 'jotai';

import { configurationAtom } from '../atoms';
import { conflictStatus } from './conflict';

interface UseCreateProps {
  createMutation: (
    payload: Record<string, string | Array<number> | object | null>
  ) => Promise<object | ResponseError>;
}

const useCreate = (): UseCreateProps => {
  const configuration = useAtomValue(configurationAtom);

  const endpoint = configuration?.api?.endpoints?.create as string;

  const queryClient = useQueryClient();
  const writeBaseEndpoint = configuration?.api?.writeBaseEndpoint;

  const { mutateAsync } = useMutationQuery({
    baseEndpoint: writeBaseEndpoint,
    getEndpoint: () => endpoint,
    // The form reports those on its fields.
    httpCodesBypassErrorSnackbar: [
      ...(configuration?.api?.fieldErrorStatuses ?? []),
      ...(configuration?.api?.conflictField ? [conflictStatus] : [])
    ],
    method: Method.POST,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['listResources'] });
      queryClient.resetQueries({ queryKey: ['getDetails'] });
    }
  });
  const createMutation = (
    payload: Record<string, string | Array<number> | object | null>
  ) => {
    return mutateAsync({
      payload
    });
  };

  return {
    createMutation
  };
};

export default useCreate;
