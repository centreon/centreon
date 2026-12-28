import { Checkbox, FormControlLabel } from '@mui/material';

import {
  MultiConnectedAutocompleteField,
  type SelectEntry
} from '@centreon/ui';

import { useField, useFormikContext } from 'formik';
import { propEq, reject } from 'ramda';
import type { ReactElement, SyntheticEvent } from 'react';
import { useTranslation } from 'react-i18next';

import { twoColumnsFromNarrow } from '../../../Configuration/ResourceForm/grid';
import { listTokensDecoder } from '../../api/decoders';
import { getTokensEndpoint } from '../../api/endpoints';
import type { AgentConfigurationForm, Token } from '../../models';
import { hasCertificates } from '../../options';
import {
  labelCaCertificate,
  labelCMAauthenticationToken,
  labelCreateHostAutomatically,
  labelOTLPReceiver,
  labelPrivateKey,
  labelPublicCertificate,
  labelSelectExistingCMATokens
} from '../../translatedLabels';
import CertificateField from './CertificateField';
import PortField from './PortField';
import RedirectToTokensPage from './RedirectToTokensPage';
import Title from './Title';

const AgentInitiated = (): ReactElement => {
  const { t } = useTranslation();

  const { values } = useFormikContext<AgentConfigurationForm>();

  const [createHostAuto, , createHostAutoHelpers] = useField<
    boolean | undefined
  >('configuration.createHostAuto');
  const [tokens, tokensMeta, tokensHelpers] = useField<
    Array<Token> | null | undefined
  >('configuration.tokens');

  const changeTokens = (
    _: SyntheticEvent,
    selectedTokens: Array<SelectEntry>
  ): void => {
    tokensHelpers.setTouched(true, false);
    tokensHelpers.setValue(selectedTokens as unknown as Array<Token>);
  };

  const deleteToken = (_: SyntheticEvent, { id }: Token): void => {
    tokensHelpers.setTouched(true, false);
    tokensHelpers.setValue(reject(propEq(id, 'id'), tokens.value ?? []));
  };

  // Spread: the connected field takes them, but its type does not know them.
  const tokenChips = {
    chipProps: { color: 'primary', onDelete: deleteToken }
  };

  return (
    <div className="flex flex-col gap-4">
      <FormControlLabel
        control={
          <Checkbox
            checked={!!createHostAuto.value}
            data-testid={labelCreateHostAutomatically}
            onChange={({ target }) =>
              createHostAutoHelpers.setValue(target.checked)
            }
          />
        }
        label={t(labelCreateHostAutomatically)}
      />
      <div>
        <Title label={labelOTLPReceiver} />
        <div className={`grid gap-y-4 ${twoColumnsFromNarrow}`}>
          <PortField fieldName="configuration.port" />
          {hasCertificates(values.connectionMode) && (
            <>
              <CertificateField
                fieldName="configuration.otelPublicCertificate"
                label={labelPublicCertificate}
              />
              <CertificateField
                fieldName="configuration.otelCaCertificate"
                label={labelCaCertificate}
              />
              <CertificateField
                fieldName="configuration.otelPrivateKey"
                label={labelPrivateKey}
              />
            </>
          )}
        </div>
      </div>
      <div>
        <Title label={labelCMAauthenticationToken} />
        <MultiConnectedAutocompleteField
          {...tokenChips}
          dataTestId={labelSelectExistingCMATokens}
          decoder={listTokensDecoder}
          disableClearable={false}
          error={tokensMeta.touched ? tokensMeta.error : undefined}
          field="token_name"
          getEndpoint={getTokensEndpoint as never}
          label={t(labelSelectExistingCMATokens)}
          limitTags={15}
          onChange={changeTokens as never}
          required
          value={(tokens.value ?? []) as unknown as Array<SelectEntry>}
        />
        <RedirectToTokensPage />
      </div>
    </div>
  );
};

export default AgentInitiated;
