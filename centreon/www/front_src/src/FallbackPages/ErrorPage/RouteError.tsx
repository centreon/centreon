import type { ReactElement } from 'react';
import { useRouteError } from 'react-router';

import AppError from './AppError';

// The error boundary of the root route: the last resort when the application
// shell itself fails.
const RouteError = (): ReactElement | null => {
  const error = useRouteError() as Error;

  return <AppError error={error} fullPage />;
};

export default RouteError;
