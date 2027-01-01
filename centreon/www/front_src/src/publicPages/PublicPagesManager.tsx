import { FallbackPage } from '@centreon/ui';

import { Suspense } from 'react';
import { useTranslation } from 'react-i18next';

import NotFoundPage from '../FallbackPages/NotFoundPage';
import ErrorBoundary from '../federatedModules/Load/ErrorBoundary';
import { MainLoaderWithoutTranslation } from '../Main/MainLoader';
import {
  labelPageCannotBeLoaded,
  labelSomethingWentWrong
} from './translatedLabels';
import { usePageResolver } from './usePageResolver';

const PublicPagesManager = (): JSX.Element => {
  const { t } = useTranslation();
  const { matchedRoute, parameters } = usePageResolver();

  if (!matchedRoute) {
    return <NotFoundPage />;
  }
  const Component = matchedRoute[1];

  return (
    <ErrorBoundary
      fallback={
        <FallbackPage
          message={t(labelPageCannotBeLoaded)}
          title={t(labelSomethingWentWrong)}
        />
      }
    >
      <Suspense fallback={<MainLoaderWithoutTranslation />}>
        <Component routeParameters={parameters} />
      </Suspense>
    </ErrorBoundary>
  );
};

export default PublicPagesManager;
