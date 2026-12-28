import { TabPanel } from '@mui/lab';
import { FormControlLabel } from '@mui/material';

import { Switch } from '@centreon/ui/components';

import { getIn, useFormikContext } from 'formik';
import type { ChangeEvent, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { AgentConfigurationForm, CMAConfiguration } from '../../models';
import {
  labelByAgent,
  labelByAgentTooltip,
  labelByPoller,
  labelByPollerTooltip,
  labelEnable
} from '../../translatedLabels';
import { emptyHost } from '../defaultValues';
import StoredErrors from '../StoredErrors';
import AgentInitiated from './AgentInitiated';
import ConnectionTab from './ConnectionTab';
import HostConfigurations from './HostConfigurations/HostConfigurations';
import Tabs from './Tabs';

const connections = [
  {
    Content: AgentInitiated,
    label: labelByAgent,
    name: 'agentInitiated',
    tooltipLabel: labelByAgentTooltip,
    value: 'agent'
  },
  {
    Content: HostConfigurations,
    label: labelByPoller,
    name: 'pollerInitiated',
    tooltipLabel: labelByPollerTooltip,
    value: 'poller'
  }
] as const;

const ConnectionInitiated = (): ReactElement => {
  const { t } = useTranslation();

  const { errors, setFieldValue, touched, values } =
    useFormikContext<AgentConfigurationForm>();

  const configuration = values.configuration as CMAConfiguration;

  const hasHostErrors =
    !!getIn(errors, 'configuration.hosts') &&
    !!getIn(touched, 'configuration.hosts');

  const isOnlyByPoller =
    configuration.pollerInitiated && !configuration.agentInitiated;

  const toggleConnection =
    (name: (typeof connections)[number]['name']) =>
    ({ target }: ChangeEvent<HTMLInputElement>): void => {
      const isEnabled = target.checked;

      // The hosts only exist for the poller to connect to: one to fill in to
      // start with, none once it no longer does. A single update, so the form
      // is validated on the configuration as a whole.
      setFieldValue('configuration', {
        ...configuration,
        ...(name === 'pollerInitiated' && {
          hosts: isEnabled ? [emptyHost] : []
        }),
        [name]: isEnabled
      });
    };

  return (
    <>
      <StoredErrors />
      <Tabs
        defaultTab={isOnlyByPoller ? 'poller' : 'agent'}
        tabs={connections.map(({ label, name, tooltipLabel, value }) => ({
          ariaLabel: t(label),
          label: (
            <ConnectionTab
              hasError={name === 'pollerInitiated' && hasHostErrors}
              isEnabled={configuration[name]}
              label={label}
              tooltipLabel={tooltipLabel}
            />
          ),
          value
        }))}
      >
        {connections.map(({ Content, name, value }) => (
          <TabPanel
            className="bg-background-default p-4"
            key={value}
            value={value}
          >
            <FormControlLabel
              className="mb-4 ml-0 gap-4"
              control={
                <Switch
                  checked={configuration[name]}
                  color="success"
                  data-testid={`enable_${value}`}
                  // Hosts the user cannot see rely on it.
                  disabled={
                    name === 'pollerInitiated' &&
                    configuration.pollerInitiated &&
                    !!configuration.hiddenHostsCount
                  }
                  onChange={toggleConnection(name)}
                  size="small"
                />
              }
              label={t(labelEnable)}
              labelPlacement="start"
            />
            {configuration[name] && <Content />}
          </TabPanel>
        ))}
      </Tabs>
    </>
  );
};

export default ConnectionInitiated;
