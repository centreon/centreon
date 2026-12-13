import { rs } from '@rstest/core';
import {
  interceptAPIRequest,
  interceptRequest,
  waitForRequest
} from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { HttpResponse } from 'msw';

import SnackbarProvider from '../../Snackbar/SnackbarProvider';
import TestQueryProvider from '../TestQueryProvider';
import useMutationQuery, { Method, type UseMutationQueryProps } from '.';

interface Payload {
  a: string;
  b: number;
  c: Array<string>;
}

type MutationProps = Omit<
  UseMutationQueryProps<Payload, unknown>,
  'getEndpoint'
>;

const TestComponent = (props: MutationProps): JSX.Element => {
  const mutation = useMutationQuery<Payload, unknown>({
    ...props,
    getEndpoint: () => '/endpoint'
  });

  return (
    <button
      onClick={() =>
        mutation.mutateAsync({ payload: { a: 'a', b: 2, c: ['arr', 'ay'] } })
      }
      type="button"
    >
      Send
    </button>
  );
};

interface InitializeProps {
  isError?: boolean;
  mutationProps: MutationProps & {
    getEndpoint: () => string;
  };
}

const initialize = ({
  mutationProps,
  isError = false
}: InitializeProps): void => {
  interceptAPIRequest({
    alias: 'mutateEndpoint',
    method: mutationProps.method,
    path: './api/latest/endpoint',
    response: isError
      ? {
          message: 'custom error message'
        }
      : undefined,
    statusCode: isError ? 400 : 204
  });

  render(
    <SnackbarProvider>
      <TestQueryProvider>
        <TestComponent {...mutationProps} />
      </TestQueryProvider>
    </SnackbarProvider>
  );
};

const renderTestComponent = (props: MutationProps): void => {
  render(
    <SnackbarProvider>
      <TestQueryProvider>
        <TestComponent {...props} />
      </TestQueryProvider>
    </SnackbarProvider>
  );
};

describe('useMutationQuery', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  afterEach(() => {
    rs.restoreAllMocks();
  });

  it('sends data to an endpoint', async () => {
    // The recorded request has no headers: they are read from the call to
    // `fetch` (the spy calls through).
    const fetch = rs.spyOn(window, 'fetch');

    initialize({
      mutationProps: {
        getEndpoint: () => '/endpoint',
        method: Method.POST
      }
    });

    await userEvent.click(screen.getByRole('button'));

    const { request } = await waitForRequest('@mutateEndpoint');

    expect(request.method).toBe('POST');
    expect(request.body).toEqual({ a: 'a', b: 2, c: ['arr', 'ay'] });
    expect(
      new Headers(fetch.mock.calls[0][1]?.headers).get('content-type')
    ).toBe('application/json');
  });

  it("shows an error from the API via the Snackbar and inside the browser's console when posting data to an endpoint", async () => {
    const consoleError = rs
      .spyOn(console, 'error')
      .mockImplementation(() => undefined);

    initialize({
      isError: true,
      mutationProps: {
        getEndpoint: () => '/endpoint',
        method: Method.POST
      }
    });

    await userEvent.click(screen.getByRole('button'));

    expect(await screen.findByText('custom error message')).toBeVisible();

    expect(consoleError).toHaveBeenCalledWith(
      'API Request: custom error message'
    );
  });

  it('does not show any message via the Snackbar when the httpCodesBypassErrorSnackbar is passed when posting data to an API', async () => {
    const consoleError = rs
      .spyOn(console, 'error')
      .mockImplementation(() => undefined);

    initialize({
      isError: true,
      mutationProps: {
        getEndpoint: () => '/endpoint',
        httpCodesBypassErrorSnackbar: [400],
        method: Method.POST
      }
    });

    await userEvent.click(screen.getByRole('button'));

    // The error is handled (and logged) once the answer is applied. The
    // snackbar would show in a later render: it is given 500 ms to appear.
    await waitFor(() => {
      expect(consoleError).toHaveBeenCalledWith(
        'API Request: custom error message'
      );
    });

    await expect(
      screen.findByText('custom error message', {}, { timeout: 500 })
    ).rejects.toThrow();
  });

  it('reports an error answered without a body as an error', async () => {
    rs.spyOn(console, 'error').mockImplementation(() => undefined);
    const onSuccess = rs.fn();
    const onError = rs.fn();

    interceptRequest(
      Method.POST,
      './api/latest/endpoint',
      () => new HttpResponse(null, { status: 503 }),
      'bodilessError'
    );
    render(
      <SnackbarProvider>
        <TestQueryProvider>
          <TestComponent
            defaultFailureMessage="the request failed"
            method={Method.POST}
            onError={onError}
            onSuccess={onSuccess}
          />
        </TestQueryProvider>
      </SnackbarProvider>
    );

    await userEvent.click(screen.getByRole('button'));

    await waitForRequest('@bodilessError');
    expect(await screen.findByText('the request failed')).toBeVisible();
    expect(onError).toHaveBeenCalled();
    expect(onSuccess).not.toHaveBeenCalled();
  });

  it('reports a write accepted without a body as a success', async () => {
    const onSuccess = rs.fn();

    interceptRequest(
      Method.POST,
      './api/latest/endpoint',
      () => new HttpResponse(null, { status: 202 }),
      'accepted'
    );
    render(
      <SnackbarProvider>
        <TestQueryProvider>
          <TestComponent method={Method.POST} onSuccess={onSuccess} />
        </TestQueryProvider>
      </SnackbarProvider>
    );

    await userEvent.click(screen.getByRole('button'));

    await waitForRequest('@accepted');
    await waitFor(() => {
      expect(onSuccess).toHaveBeenCalled();
    });
    expect(onSuccess.mock.calls[0][0]).toBeNull();
  });
  it.each([
    [Method.DELETE, 401],
    [Method.DELETE, 503],
    [Method.PUT, 401],
    [Method.PUT, 503],
    [Method.PATCH, 401],
    [Method.PATCH, 503]
  ])(
    'reports a %s answered %d without a body as an error',
    async (method, status) => {
      rs.spyOn(console, 'error').mockImplementation(() => undefined);
      const onSuccess = rs.fn();
      const onError = rs.fn();

      interceptRequest(
        method,
        './api/latest/endpoint',
        () => new HttpResponse(null, { status }),
        'bodilessError'
      );
      renderTestComponent({
        defaultFailureMessage: 'the request failed',
        method,
        onError,
        onSuccess
      });

      await userEvent.click(screen.getByRole('button'));

      await waitForRequest('@bodilessError');
      expect(await screen.findByText('the request failed')).toBeVisible();
      expect(onError).toHaveBeenCalled();
      expect(onError.mock.calls[0][0]).toMatchObject({
        isError: true,
        message: 'the request failed',
        statusCode: status
      });
      expect(onSuccess).not.toHaveBeenCalled();
    }
  );

  it('reports a delete answered 204 as a success', async () => {
    const onSuccess = rs.fn();
    const onError = rs.fn();

    interceptRequest(
      Method.DELETE,
      './api/latest/endpoint',
      () => new HttpResponse(null, { status: 204 }),
      'noContent'
    );
    renderTestComponent({ method: Method.DELETE, onError, onSuccess });

    await userEvent.click(screen.getByRole('button'));

    await waitForRequest('@noContent');
    await waitFor(() => {
      expect(onSuccess).toHaveBeenCalled();
    });
    expect(onSuccess.mock.calls[0][0]).toMatchObject({ isError: false });
    expect(onError).not.toHaveBeenCalled();
  });

  it.each([
    ['served as HTML', 'text/html'],
    ['wrongly served as JSON', 'application/json']
  ])(
    'reports a 502 whose body is a proxy page %s as an error',
    async (_, contentType) => {
      rs.spyOn(console, 'error').mockImplementation(() => undefined);
      const onSuccess = rs.fn();
      const onError = rs.fn();

      interceptRequest(
        Method.POST,
        './api/latest/endpoint',
        () =>
          new HttpResponse('<html><body>Bad Gateway</body></html>', {
            headers: { 'Content-Type': contentType },
            status: 502
          }),
        'badGateway'
      );
      renderTestComponent({
        defaultFailureMessage: 'the request failed',
        method: Method.POST,
        onError,
        onSuccess
      });

      await userEvent.click(screen.getByRole('button'));

      await waitForRequest('@badGateway');
      expect(await screen.findByText('the request failed')).toBeVisible();
      expect(onError.mock.calls[0][0]).toMatchObject({
        isError: true,
        statusCode: 502
      });
      expect(onSuccess).not.toHaveBeenCalled();
    }
  );

  it('reports the message of an error answered with a JSON body', async () => {
    rs.spyOn(console, 'error').mockImplementation(() => undefined);
    const onError = rs.fn();

    interceptRequest(
      Method.DELETE,
      './api/latest/endpoint',
      () =>
        HttpResponse.json(
          { code: 0, message: 'The engines could not be reached.' },
          { status: 503 }
        ),
      'jsonError'
    );
    renderTestComponent({
      defaultFailureMessage: 'the request failed',
      method: Method.DELETE,
      onError
    });

    await userEvent.click(screen.getByRole('button'));

    await waitForRequest('@jsonError');
    expect(
      await screen.findByText('The engines could not be reached.')
    ).toBeVisible();
    expect(onError.mock.calls[0][0]).toMatchObject({
      isError: true,
      message: 'The engines could not be reached.',
      statusCode: 503
    });
    expect(screen.queryByText('the request failed')).not.toBeInTheDocument();
  });
});
