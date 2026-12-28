import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import ConfigurationBase from '../Configuration/ConfigurationBase';
import { ResourceType, type SubItems } from '../Configuration/models';
import {
  filtersAtom,
  isWelcomePageDisplayedAtom,
  selectedColumnIdsAtom
} from './atoms';
import { useColumns } from './Columns/useColumns';
import DeletePollerLink from './Dialogs/DeletePollerLink';
import { getDefaultValues } from './Form/defaultValues';
import { useFormInputs } from './Form/useFormInputs';
import { useValidationSchema } from './Form/useValidationSchema';
import InstallationCommandButton from './Listing/InstallationCommandButton';
import InstallationCommandModal from './Listing/InstallationCommandModal';
import type { Filters } from './models';
import {
  labelAddAgentConfiguration,
  labelAgents,
  labelAgentsDescription,
  labelCollapse,
  labelExpand,
  labelWelcomeDescription,
  labelWelcomeToTheAgentsConfigurationPage
} from './translatedLabels';
import { useActions } from './useActions';
import { useAgentConfigurations } from './useAgentConfigurations';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const AgentConfigurationPage = (): ReactElement => {
  const { t } = useTranslation();

  const actions = useActions();
  const columns = useColumns();
  const { api, filtersConfiguration } = useAgentConfigurations();
  const { groups, inputs } = useFormInputs();
  const validationSchema = useValidationSchema();
  const defaultValues = useMemo(() => getDefaultValues(t), [t]);

  const subItems: SubItems = useMemo(
    () => ({
      canCheckSubItems: false,
      enable: true,
      getRowProperty: () => 'pollers',
      labelCollapse: t(labelCollapse),
      labelExpand: t(labelExpand)
    }),
    [t]
  );

  return (
    <>
      <ConfigurationBase<Filters>
        actions={actions}
        api={api}
        columns={columns}
        columnsAtomKey={columnsAtomKey}
        defaultSelectedColumnIds={defaultSelectedColumnIds}
        filtersAtom={filtersAtom}
        filtersAtomKey={filtersAtomKey}
        filtersConfiguration={filtersConfiguration}
        filtersInitialValues={filtersInitialValues}
        filtersPanelWidth="full"
        form={{ defaultValues, groups, inputs, validationSchema }}
        formVariant="panel"
        isWelcomePageDisplayedAtom={isWelcomePageDisplayedAtom}
        labels={{
          description: t(labelAgentsDescription),
          title: t(labelAgents),
          welcomePage: {
            actions: {
              create: t(labelAddAgentConfiguration)
            },
            description: t(labelWelcomeDescription),
            title: t(labelWelcomeToTheAgentsConfigurationPage)
          }
        }}
        resourceType={ResourceType.AgentConfiguration}
        selectedColumnIdsAtom={selectedColumnIdsAtom}
        subItems={subItems}
        ToolbarActions={InstallationCommandButton}
      />
      <DeletePollerLink />
      <InstallationCommandModal />
    </>
  );
};

export default AgentConfigurationPage;
