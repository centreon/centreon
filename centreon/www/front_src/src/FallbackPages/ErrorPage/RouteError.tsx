import type { ReactElement } from 'react';
import { useRouteError } from 'react-router';

import UnexpectedError from './UnexpectedError';

// The error boundary of the root route: the last resort when the application
// shell itself fails. It is bundled with the router, so that it renders even
// when the lazy chunks of the application cannot be loaded.
const RouteError = (): ReactElement => {
  const error = useRouteError();

  return <UnexpectedError error={error} fullPage />;
};

export default RouteError;
