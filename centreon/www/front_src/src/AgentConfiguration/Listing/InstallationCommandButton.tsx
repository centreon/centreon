import CommandIcon from '@mui/icons-material/CodeOffTwoTone';

import { Button } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { ToolbarActionsProps } from '../../Configuration/models';
import { pollerToGenerateCommandAtom } from '../atoms';
import type { AgentConfigurationListing } from '../models';
import { labelCommand } from '../translatedLabels';

const InstallationCommandButton = ({
  rows
}: ToolbarActionsProps): ReactElement => {
  const { t } = useTranslation();

  const setPollerToGenerateCommand = useSetAtom(pollerToGenerateCommandAtom);

  // The command of the central when the listing shows it, of a poller to pick
  // otherwise.
  const openModal = (): void => {
    const central = (rows as unknown as Array<AgentConfigurationListing>)
      .flatMap(({ pollers }) => pollers)
      .find(({ isCentral }) => isCentral);

    setPollerToGenerateCommand(central ?? {});
  };

  return (
    <Button
      data-testid="display-installation-command-modal"
      icon={<CommandIcon />}
      iconVariant="start"
      onClick={openModal}
      size="medium"
    >
      {t(labelCommand)}
    </Button>
  );
};

export default InstallationCommandButton;
