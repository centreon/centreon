import { Typography } from '@mui/material';

import { useFetchQuery } from '@centreon/ui';

import { equals } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { installationCommandDecoder } from '../../api/decoders';
import { getInstallationCommandEndpoint } from '../../api/endpoints';
import type { InstallationCommand as InstallationCommandModel } from '../../models';
import { labelRunTheFollowingCommand } from '../../translatedLabels';
import { CommandLine } from './Components';
import { Os } from './useInstallationCommand';

interface Props {
  os: Os;
  pollerId: number;
}

// To be keyed by poller: `useFetchQuery` keeps the last answer it got.
const InstallationCommand = ({ os, pollerId }: Props): ReactElement | null => {
  const { t } = useTranslation();

  const { data } = useFetchQuery<InstallationCommandModel>({
    decoder: installationCommandDecoder,
    getEndpoint: () => getInstallationCommandEndpoint(pollerId),
    getQueryKey: () => ['installation-command', pollerId],
    queryOptions: { suspense: false }
  });

  const command = equals(os, Os.windows)
    ? data?.windowsScriptCommand
    : data?.linuxScriptCommand;

  if (!command) {
    return null;
  }

  return (
    <div className="flex flex-col gap-1">
      <Typography>{t(labelRunTheFollowingCommand)}</Typography>
      <CommandLine commandLine={command} />
    </div>
  );
};

export default InstallationCommand;
