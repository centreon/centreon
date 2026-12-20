import { isEmpty, isNil } from 'ramda';
import { isRouteErrorResponse } from 'react-router';

// What the technical details show: the error and its message, never its
// stack.
export const getErrorDetails = (error: unknown): string => {
  if (isRouteErrorResponse(error)) {
    return `${error.status} ${error.statusText}`.trim();
  }

  if (error instanceof Error) {
    return isEmpty(error.message)
      ? error.name
      : `${error.name}: ${error.message}`;
  }

  return String(error);
};

// The application root: the user's default page is opened from there.
export const getHomePageHref = (): string => {
  const basename = document
    .getElementsByTagName('base')[0]
    ?.getAttribute('href');

  return isNil(basename) || isEmpty(basename) ? '/' : basename;
};

// The page reload, behind an object so that tests can stub it: the browser
// does not let `window.location.reload` be redefined.
export const pageReloader = {
  reload: (): void => {
    window.location.reload();
  }
};
