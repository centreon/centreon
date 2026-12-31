import { MenuSkeleton, PageSkeleton } from '@centreon/ui';

import { importRemote } from '@module-federation/utilities';
import { isEmpty, isNil } from 'ramda';
import { lazy, ReactNode, Suspense, useMemo } from 'react';

import { store } from '../../Main/Provider';
import { StyleMenuSkeleton } from '../models';
import ErrorBoundary from './ErrorBoundary';
import FederatedComponentFallback from './FederatedComponentFallback';

interface RemoteProps {
  children?: ReactNode;
  component: string;
  isFederatedComponent?: boolean;
  isFederatedWidget?: boolean;
  moduleFederationName: string;
  moduleName: string;
  remoteEntry: string;
  remoteUrl?: string;
  styleMenuSkeleton?: StyleMenuSkeleton;
}

interface RemoteErrorBoundaryProps {
  children: JSX.Element;
  isFederatedComponent?: boolean;
}

// The error of a page reaches the boundary around the pages, which knows how to
// recover from a new version. A component only gives up its own place.
const RemoteErrorBoundary = ({
  children,
  isFederatedComponent
}: RemoteErrorBoundaryProps): JSX.Element =>
  isFederatedComponent ? (
    <ErrorBoundary fallback={<FederatedComponentFallback />}>
      {children}
    </ErrorBoundary>
  ) : (
    children
  );

export const Remote = ({
  component,
  remoteEntry,
  remoteUrl,
  moduleName,
  moduleFederationName,
  isFederatedComponent,
  isFederatedWidget,
  styleMenuSkeleton,
  children,
  ...props
}: RemoteProps): JSX.Element => {
  const prefix = isFederatedWidget ? 'widgets' : 'modules';

  const Component = useMemo(
    () =>
      lazy(() =>
        importRemote({
          bustRemoteEntryCache: false,
          module: component,
          remoteEntryFileName: remoteEntry,
          scope: moduleFederationName,
          url: remoteUrl ?? `./${prefix}/${moduleName}/static`
        })
      ),
    [component, moduleName, remoteEntry, moduleFederationName, remoteUrl]
  );

  if (!isNil(styleMenuSkeleton) && !isEmpty(styleMenuSkeleton)) {
    const { height, width, className } = styleMenuSkeleton;

    return (
      <RemoteErrorBoundary isFederatedComponent={isFederatedComponent}>
        <Suspense
          fallback={
            isFederatedComponent ? (
              <MenuSkeleton
                className={className}
                height={height}
                width={width}
              />
            ) : (
              <PageSkeleton />
            )
          }
        >
          {children ? (
            <Component {...props} store={store}>
              {children}
            </Component>
          ) : (
            <Component {...props} store={store} />
          )}
        </Suspense>
      </RemoteErrorBoundary>
    );
  }

  return (
    <RemoteErrorBoundary isFederatedComponent={isFederatedComponent}>
      <Suspense
        fallback={isFederatedComponent ? <MenuSkeleton /> : <PageSkeleton />}
      >
        {children ? (
          <Component store={store} {...props}>
            {children}
          </Component>
        ) : (
          <Component store={store} {...props} />
        )}
      </Suspense>
    </RemoteErrorBoundary>
  );
};
