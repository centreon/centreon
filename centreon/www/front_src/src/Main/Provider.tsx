// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { Module } from '@centreon/ui';

import { ReactQueryDevtools } from '@tanstack/react-query-devtools';
import { createStore } from 'jotai';
import { not, startsWith, tail } from 'ramda';
import { useEffect } from 'react';
import { createBrowserRouter, RouterProvider } from 'react-router';

import { rootRoute } from './routes';

export const store = createStore();

const Provider = (): JSX.Element | null => {
  const basename =
    (document
      .getElementsByTagName('base')[0]
      ?.getAttribute('href') as string) || '';

  const pathStartsWithBasename = startsWith(basename, window.location.pathname);

  useEffect(() => {
    if (pathStartsWithBasename) {
      return;
    }

    const path = tail(window.location.pathname);
    window.location.href = `${basename}${path}`;
  }, []);

  const router = createBrowserRouter([rootRoute], {
    basename
  });

  if (not(pathStartsWithBasename)) {
    return null;
  }

  return (
    <Module maxSnackbars={2} seedName="centreon" store={store}>
      <RouterProvider router={router} />
      <ReactQueryDevtools />
    </Module>
  );
};

export default Provider;
