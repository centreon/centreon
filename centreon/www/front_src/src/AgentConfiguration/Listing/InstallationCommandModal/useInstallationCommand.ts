import { useAtom } from 'jotai';
import { isNotNil, pick } from 'ramda';
import { useState } from 'react';

import { pollerToGenerateCommandAtom } from '../../atoms';
import type { NamedEntity } from '../../models';

export enum Os {
  windows = 'windows',
  linux = 'linux'
}

interface UseInstallationCommandState {
  changePoller: (_: unknown, poller: NamedEntity | null) => void;
  close: () => void;
  isOpen: boolean;
  os: Os;
  poller: Partial<NamedEntity> | null;
  setOs: (os: Os) => void;
}

export const useInstallationCommand = (): UseInstallationCommandState => {
  const [poller, setPoller] = useAtom(pollerToGenerateCommandAtom);
  const [os, setOs] = useState(Os.windows);

  return {
    changePoller: (_, newPoller) =>
      setPoller(newPoller && pick(['id', 'name'], newPoller)),
    close: () => setPoller(null),
    isOpen: isNotNil(poller),
    os,
    poller,
    setOs
  };
};
