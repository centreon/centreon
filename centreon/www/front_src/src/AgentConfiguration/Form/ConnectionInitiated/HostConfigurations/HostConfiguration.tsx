import {
  type SelectEntry,
  SingleConnectedAutocompleteField,
  TextField
} from '@centreon/ui';

import { useField, useFormikContext } from 'formik';
import { equals } from 'ramda';
import type { ChangeEvent, ReactElement, SyntheticEvent } from 'react';
import { useTranslation } from 'react-i18next';

import { listTokensDecoder } from '../../../api/decoders';
import { getHostsEndpoint, getTokensEndpoint } from '../../../api/endpoints';
import {
  type AgentConfigurationForm,
  ConnectionMode,
  type HostConfiguration as HostConfigurationModel
} from '../../../models';
import { hasCertificates } from '../../../options';
import {
  labelCACommonName,
  labelCaCertificate,
  labelDNSIP,
  labelSelectExistingCMAToken,
  labelSelectHost
} from '../../../translatedLabels';
import { defaultCMAPort } from '../../defaultValues';
import { portRegex } from '../../useValidationSchema';
import CertificateField from '../CertificateField';
import PortField from '../PortField';
import RedirectToTokensPage from '../RedirectToTokensPage';

interface Props {
  host: HostConfigurationModel;
  index: number;
}

const HostConfiguration = ({ host, index }: Props): ReactElement => {
  const { t } = useTranslation();

  const { values, setFieldTouched, setFieldValue } =
    useFormikContext<AgentConfigurationForm>();

  const hostName = `configuration.hosts.${index}`;
  const [, idMeta] = useField<number>(`${hostName}.id`);
  const [, addressMeta] = useField<string>(`${hostName}.address`);
  const [, tokenMeta] = useField<HostConfigurationModel['token']>(
    `${hostName}.token`
  );

  const touch = (field: string): void => {
    setFieldTouched(`${hostName}.${field}`, true, false);
  };

  const selectHost = (
    _: SyntheticEvent,
    { address, id, name }: SelectEntry & { address: string }
  ): void => {
    touch('address');
    touch('port');
    setFieldValue(hostName, {
      ...host,
      address,
      id,
      name,
      port: defaultCMAPort
    });
  };

  // A pasted `address:port` fills in both fields.
  const changeAddress = ({ target }: ChangeEvent<HTMLInputElement>): void => {
    const port = target.value.match(portRegex)?.[0];

    touch('address');

    if (!port) {
      setFieldValue(`${hostName}.address`, target.value);

      return;
    }

    touch('port');
    setFieldValue(hostName, {
      ...host,
      address: target.value.slice(0, -port.length),
      port: Number(port.slice(1))
    });
  };

  const changeToken = (
    _: SyntheticEvent,
    token: HostConfigurationModel['token']
  ): void => {
    touch('token');
    setFieldValue(`${hostName}.token`, token);
  };

  return (
    <div className="grid flex-1 grid-cols-1 gap-4 @[600px]:grid-cols-2 @[1100px]:grid-cols-3">
      <SingleConnectedAutocompleteField
        error={idMeta.touched ? idMeta.error : undefined}
        field="name"
        getEndpoint={getHostsEndpoint as never}
        label={t(labelSelectHost)}
        onChange={selectHost as never}
        required
        value={host.id ? { id: host.id, name: host.name ?? '' } : null}
      />
      <TextField
        dataTestId={labelDNSIP}
        error={addressMeta.touched ? addressMeta.error : undefined}
        fullWidth
        label={t(labelDNSIP)}
        onChange={changeAddress}
        required
        textFieldSlotsAndSlotProps={{
          slotProps: { htmlInput: { 'aria-label': t(labelDNSIP) } }
        }}
        value={host.address}
      />
      <PortField fieldName={`${hostName}.port`} />
      <div>
        <SingleConnectedAutocompleteField
          dataTestId={labelSelectExistingCMAToken}
          decoder={listTokensDecoder}
          disableClearable={false}
          error={tokenMeta.touched ? tokenMeta.error : undefined}
          field="token_name"
          getEndpoint={getTokensEndpoint as never}
          label={t(labelSelectExistingCMAToken)}
          onChange={changeToken as never}
          required
          value={(host.token ?? null) as SelectEntry | null}
        />
        <RedirectToTokensPage />
      </div>
      {hasCertificates(values.connectionMode) && (
        <CertificateField
          fieldName={`${hostName}.pollerCaCertificate`}
          label={labelCaCertificate}
        />
      )}
      {equals(values.connectionMode?.id, ConnectionMode.insecure) && (
        <CertificateField
          fieldName={`${hostName}.pollerCaName`}
          label={labelCACommonName}
        />
      )}
    </div>
  );
};

export default HostConfiguration;
