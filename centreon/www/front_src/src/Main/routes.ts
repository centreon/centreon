import { lazy } from 'react';
import type { NonIndexRouteObject } from 'react-router';

import AuthenticationDenied from '../FallbackPages/AuthenticationDenied';
import RouteError from '../FallbackPages/ErrorPage/RouteError';
import routeMap from '../reactRoutes/routeMap';

const LoginPage = lazy(() => import('../Login'));
const ResetPasswordPage = lazy(() => import('../ResetPassword'));
const AppPage = lazy(() => import('./InitializationPage'));
const PublicPagesManager = lazy(
  () => import('../publicPages/PublicPagesManager')
);
const Main = lazy(() => import('.'));

export const rootRoute: NonIndexRouteObject = {
  Component: Main,
  children: [
    {
      Component: AuthenticationDenied,
      path: routeMap.authenticationDenied
    },
    {
      Component: LoginPage,
      path: routeMap.login
    },
    {
      Component: ResetPasswordPage,
      path: routeMap.resetPassword
    },
    {
      Component: PublicPagesManager,
      path: routeMap.publicPages
    },
    {
      Component: AppPage,
      path: '*'
    }
  ],
  // Statically imported: it must render when the lazy chunks above fail.
  ErrorBoundary: RouteError,
  path: '/'
};
