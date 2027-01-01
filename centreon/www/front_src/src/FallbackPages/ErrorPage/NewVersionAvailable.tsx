import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import ErrorPage from './ErrorPage';
import {
  labelANewVersionOfCentreonIsAvailable,
  labelReload,
  labelReloadToUseTheNewVersion
} from './translatedLabels';
import { pageReloader } from './utils';

interface Props {
  fullPage?: boolean;
}

// Shown when a chunk of the running build is missing and another automatic
// reload could loop.
const NewVersionAvailable = ({ fullPage }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <ErrorPage
      actions={
        <Button onClick={() => pageReloader.reload()}>{t(labelReload)}</Button>
      }
      fullPage={fullPage}
      message={t(labelReloadToUseTheNewVersion)}
      title={t(labelANewVersionOfCentreonIsAvailable)}
    />
  );
};

export default NewVersionAvailable;
