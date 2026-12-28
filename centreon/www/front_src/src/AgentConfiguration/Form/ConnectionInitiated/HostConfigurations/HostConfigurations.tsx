import DeleteOutline from '@mui/icons-material/DeleteOutline';
import { Divider, FormHelperText, Typography } from '@mui/material';

import { IconButton } from '@centreon/ui/components';

import { useField } from 'formik';
import { append, remove } from 'ramda';
import { Fragment, type ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { HostConfiguration as HostConfigurationModel } from '../../../models';
import {
  labelDelete,
  labelHiddenHosts,
  labelMonitoredHosts
} from '../../../translatedLabels';
import { emptyHost } from '../../defaultValues';
import Title from '../Title';
import AddButton from './AddButton';
import HostConfiguration from './HostConfiguration';

const HostConfigurations = (): ReactElement => {
  const { t } = useTranslation();

  const [{ value: hosts }, { error }, { setValue }] = useField<
    Array<HostConfigurationModel>
  >('configuration.hosts');
  const [{ value: hiddenHostsCount = 0 }] = useField<number | undefined>(
    'configuration.hiddenHostsCount'
  );

  return (
    <div className="flex flex-col">
      <Title label={labelMonitoredHosts} />
      {hiddenHostsCount > 0 && (
        <Typography className="mb-4" variant="body2">
          {t(labelHiddenHosts, { count: hiddenHostsCount })}
        </Typography>
      )}
      {hosts.map((host, index) => (
        <Fragment key={index.toString()}>
          {index > 0 && <Divider className="my-4 border-dashed" />}
          <div className="flex items-start gap-2">
            <HostConfiguration host={host} index={index} />
            <IconButton
              aria-label={t(labelDelete)}
              className="hover:text-error-main"
              data-testid={`delete-host-configuration-${index}`}
              disabled={hosts.length === 1 && !hiddenHostsCount}
              icon={<DeleteOutline fontSize="small" />}
              onClick={() => setValue(remove(index, 1, hosts))}
              size="small"
            />
          </div>
        </Fragment>
      ))}
      {/* The error of the list itself: those of a host are on its fields. */}
      {typeof error === 'string' && (
        <FormHelperText className="mb-2 text-center" error>
          {error}
        </FormHelperText>
      )}
      <AddButton onAddItem={() => setValue(append(emptyHost, hosts))} />
    </div>
  );
};

export default HostConfigurations;
