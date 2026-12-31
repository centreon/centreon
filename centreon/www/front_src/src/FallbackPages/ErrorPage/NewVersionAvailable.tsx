import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import ErrorDetails from './ErrorDetails';
import ErrorPage from './ErrorPage';
import {
  labelANewVersionOfCentreonIsAvailable,
  labelReload,
  labelReloadToUseTheNewVersion
} from './translatedLabels';
import { getErrorDetails, pageReloader } from './utils';

interface Props {
  error: unknown;
  fullPage?: boolean;
}

// Shown when a chunk of the running build is missing and the page was already
// reloaded automatically a moment ago. The details tell which file is missing,
// in case its module is broken.
const NewVersionAvailable = ({ error, fullPage }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <ErrorPage
      actions={
        <Button onClick={() => pageReloader.reload()}>{t(labelReload)}</Button>
      }
      fullPage={fullPage}
      message={t(labelReloadToUseTheNewVersion)}
      title={t(labelANewVersionOfCentreonIsAvailable)}
    >
      <ErrorDetails details={getErrorDetails(error)} />
    </ErrorPage>
  );
};

export default NewVersionAvailable;
