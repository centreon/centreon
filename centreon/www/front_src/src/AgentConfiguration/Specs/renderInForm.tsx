import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import { Formik, type FormikErrors, type FormikTouched } from 'formik';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router';

import {
  hostsConfigurationEndpoint,
  listTokensEndpoint
} from '../api/endpoints';
import type { AgentConfigurationForm } from '../models';

interface Props {
  children: ReactElement;
  errors?: FormikErrors<AgentConfigurationForm>;
  touched?: FormikTouched<AgentConfigurationForm>;
  // The parts of the form the component reads.
  values: object;
}

// What a component of the form reads: the form, the router, the hosts and the
// tokens to pick.
export const renderInForm = ({
  children,
  errors,
  touched,
  values
}: Props): void => {
  interceptAPIRequest({
    alias: 'getTokens',
    method: Method.GET,
    path: `**${listTokensEndpoint}?**`,
    response: {
      meta: { limit: 10, page: 1, total: 1 },
      result: [{ creator: { id: 1, name: 'Admin' }, name: 'new-token' }]
    }
  });
  interceptAPIRequest({
    alias: 'getHosts',
    method: Method.GET,
    path: `**${hostsConfigurationEndpoint}?**`,
    response: {
      meta: { limit: 10, page: 1, total: 1 },
      result: [{ address: '127.0.0.2', id: 1, name: 'central' }]
    }
  });

  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  render(
    <MemoryRouter>
      <QueryClientProvider client={queryClient}>
        <Formik
          initialErrors={errors as never}
          initialTouched={touched as never}
          initialValues={values}
          onSubmit={() => undefined}
        >
          {children}
        </Formik>
      </QueryClientProvider>
    </MemoryRouter>
  );
};

export const getInput = (label: string): HTMLInputElement =>
  screen.getByRole('textbox', { name: label });

export const queryInput = (label: string): HTMLElement | null =>
  screen.queryByRole('textbox', { name: label });
