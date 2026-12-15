import CheckCircleIcon from '@mui/icons-material/CheckCircle';
import ErrorIcon from '@mui/icons-material/Error';
import { Button, CircularProgress, Tooltip, Typography } from '@mui/material';

import { useFormikContext } from 'formik';
import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { JSX, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { formStateAtom } from '../../ConfigurationBase/atoms';
import {
  type ConnectionTestResult,
  connectionTestResultDecoder,
  testConnectionEndpoint
} from '../api';
import useProviderCall from '../api/useProviderCall';
import { AiProviderType } from '../models';
import {
  labelConnectionFailed,
  labelConnectionSucceeded,
  labelConnectionSucceededWithModel,
  labelTestConnection,
  labelTestConnectionHint,
  labelTestingConnection
} from '../translatedLabels';
import { isApiTokenOptional, isSameEndpoint } from '../utils';

interface FormValues {
  apiToken?: string | null;
  removeApiToken?: boolean;
  defaultModel?: string | null;
  endpointUrl?: string | null;
  type?: AiProviderType | null;
}

interface TestedResult extends ConnectionTestResult {
  // the inputs the result was obtained with
  inputs: string;
}

const getInputs = ({
  apiToken,
  defaultModel,
  endpointUrl,
  removeApiToken,
  type
}: FormValues): string =>
  JSON.stringify([
    type,
    endpointUrl,
    apiToken,
    Boolean(removeApiToken),
    defaultModel
  ]);

const getSuccessLabel = ({ model }: ConnectionTestResult): string =>
  model ? labelConnectionSucceededWithModel : labelConnectionSucceeded;

const TestConnectionButton = (): JSX.Element => {
  const { t } = useTranslation();
  const { values, initialValues } = useFormikContext<FormValues>();
  const { mode, id } = useAtomValue(formStateAtom);

  const { call, isCalling: isTesting } = useProviderCall({
    decoder: connectionTestResultDecoder,
    endpoint: testConnectionEndpoint
  });
  const [testedResult, setTestedResult] = useState<TestedResult | null>(null);

  const isEditing = equals(mode, 'edit');
  const hasTypedToken = Boolean(values.apiToken);
  // the stored token is only reused against the endpoint it was configured for
  const canUseStoredToken =
    isEditing && isSameEndpoint(values.endpointUrl, initialValues.endpointUrl);
  // an OpenAI-compatible server may need no token
  const canTest =
    Boolean(values.defaultModel) &&
    (hasTypedToken || canUseStoredToken || isApiTokenOptional(values.type));

  // a result only holds for the inputs it was obtained with: it is hidden as
  // soon as one of them changes, including while the test is running
  const inputs = getInputs(values);
  const result = equals(testedResult?.inputs, inputs) ? testedResult : null;

  const test = async (): Promise<void> => {
    setTestedResult(null);

    const { data, error } = await call({
      default_model: values.defaultModel,
      type: values.type,
      ...(hasTypedToken ? { api_token: values.apiToken } : {}),
      ...(values.endpointUrl ? { endpoint_url: values.endpointUrl } : {}),
      // the stored token is not used once its removal is pending
      ...(isEditing && id && !values.removeApiToken ? { provider_id: id } : {})
    });

    setTestedResult({
      ...(data ?? { message: error, success: false }),
      inputs
    });
  };

  return (
    <div className="flex flex-col gap-1">
      <div className="flex items-center gap-2">
        <Tooltip title={t(labelTestConnectionHint)}>
          <span>
            <Button
              data-testid={labelTestConnection}
              disabled={!canTest || isTesting}
              onClick={test}
              size="small"
              variant="outlined"
            >
              {isTesting ? t(labelTestingConnection) : t(labelTestConnection)}
            </Button>
          </span>
        </Tooltip>
        {isTesting && <CircularProgress size={16} />}
        {result?.success && (
          <Typography
            className="flex items-center gap-1"
            color="success.main"
            variant="body2"
          >
            <CheckCircleIcon fontSize="small" />
            {t(getSuccessLabel(result), {
              interpolation: { escapeValue: false },
              model: result.model
            })}
          </Typography>
        )}
        {result && !result.success && (
          <Typography
            className="flex items-center gap-1"
            color="error.main"
            variant="body2"
          >
            <ErrorIcon fontSize="small" />
            {result.message || t(labelConnectionFailed)}
          </Typography>
        )}
      </div>
    </div>
  );
};

export default TestConnectionButton;
