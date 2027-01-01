import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import ErrorDetails from './ErrorDetails';
import ErrorPage from './ErrorPage';
import {
  labelGoToTheHomePage,
  labelReloadThePage,
  labelSomethingWentWrong,
  labelThisPageCouldNotBeDisplayed
} from './translatedLabels';
import { getErrorDetails, getHomePageHref, pageReloader } from './utils';

interface Props {
  error: unknown;
  fullPage?: boolean;
}

const UnexpectedError = ({ error, fullPage }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <ErrorPage
      actions={
        <>
          <Button onClick={() => pageReloader.reload()}>
            {t(labelReloadThePage)}
          </Button>
          <Button href={getHomePageHref()} variant="secondary">
            {t(labelGoToTheHomePage)}
          </Button>
        </>
      }
      fullPage={fullPage}
      message={t(labelThisPageCouldNotBeDisplayed)}
      title={t(labelSomethingWentWrong)}
    >
      <ErrorDetails details={getErrorDetails(error)} />
    </ErrorPage>
  );
};

export default UnexpectedError;
