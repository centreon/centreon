import { useFetchQuery } from '@centreon/ui';

import { useAtom } from 'jotai';
import { equals, isNotNil, pick } from 'ramda';
import { useState } from 'react';

import { installationCommandDecoder } from '../../api/decoders';
import { getInstallationCommandEndpoint } from '../../api/endpoints';
import { pollerToGenerateCommandAtom } from '../../atoms';
import type { InstallationCommand, NamedEntity } from '../../models';

export enum Os {
  windows = 'windows',
  linux = 'linux'
}

interface UseInstallationCommandState {
  changePoller: (_: unknown, poller: NamedEntity | null) => void;
  close: () => void;
  command?: string;
  isOpen: boolean;
  os: Os;
  poller: Partial<NamedEntity> | null;
  setOs: (os: Os) => void;
}

export const useInstallationCommand = (): UseInstallationCommandState => {
  const [poller, setPoller] = useAtom(pollerToGenerateCommandAtom);
  const [os, setOs] = useState(Os.windows);

  const { data } = useFetchQuery<InstallationCommand>({
    decoder: installationCommandDecoder,
    getEndpoint: () => getInstallationCommandEndpoint(poller?.id as number),
    getQueryKey: () => ['installation-command', poller?.id],
    queryOptions: {
      enabled: isNotNil(poller?.id),
      suspense: false
    }
  });

  return {
    changePoller: (_, newPoller) =>
      setPoller(newPoller && pick(['id', 'name'], newPoller)),
    close: () => setPoller(null),
    command: equals(os, Os.windows)
      ? data?.windowsScriptCommand
      : data?.linuxScriptCommand,
    isOpen: isNotNil(poller),
    os,
    poller,
    setOs
  };
};
