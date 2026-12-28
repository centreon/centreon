import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ConnectionMode } from '../../models';
import { getInput, renderInForm } from '../../Specs/renderInForm';
import {
  labelCaCertificate,
  labelPrivateKey,
  labelPublicCertificate,
  labelSelectExistingCMATokens
} from '../../translatedLabels';
import AgentInitiated from './AgentInitiated';

const getToken = (name: string): object => ({ creatorId: 1, id: name, name });

const initialize = (
  configuration: object = {},
  form: Pick<Parameters<typeof renderInForm>[0], 'errors' | 'touched'> = {}
): void => {
  renderInForm({
    children: <AgentInitiated />,
    values: {
      configuration: {
        otelCaCertificate: '',
        otelPrivateKey: '',
        otelPublicCertificate: '',
        port: 4317,
        tokens: [getToken('testName'), getToken('testName2')],
        ...configuration
      },
      connectionMode: { id: ConnectionMode.secure, name: 'TLS' }
    },
    ...form
  });
};

const certificateLabels = [
  labelPublicCertificate,
  labelCaCertificate,
  labelPrivateKey
];

const expectCertificates = (values: Array<string>): void => {
  expect(certificateLabels.map((label) => getInput(label).value)).toEqual(
    values
  );
};

const getTokensField = (): HTMLElement => screen.getByRole('combobox');

const queryToken = (name: string): HTMLElement | null =>
  screen.queryByTestId(`tag-option-chip-${name}`);

const deleteToken = (name: string): Promise<void> =>
  userEvent.click(
    within(queryToken(name) as HTMLElement).getByTestId('CancelIcon')
  );

describe('AgentInitiated', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('should render the component with initial values', () => {
    initialize();

    expectCertificates(['', '', '']);
    expect(getTokensField()).toBeVisible();
  });

  it('should display error messages when fields are touched and have errors', () => {
    const errors = {
      otelCaCertificate: 'CA certificate is required',
      otelPrivateKey: 'Private key is required',
      otelPublicCertificate: 'Public certificate is required',
      tokens: 'At least one token is required'
    };

    initialize(
      { tokens: [] },
      {
        errors: { configuration: errors } as never,
        touched: {
          configuration: {
            otelCaCertificate: true,
            otelPrivateKey: true,
            otelPublicCertificate: true,
            tokens: true
          }
        } as never
      }
    );

    Object.values(errors).forEach((error) => {
      expect(screen.getByText(error)).toBeVisible();
    });
  });

  it('should render with pre-filled certificate values', () => {
    const certificates = {
      otelCaCertificate: 'existing-ca.cert',
      otelPrivateKey: 'existing-private.key',
      otelPublicCertificate: 'existing-public.crt'
    };

    initialize(certificates);

    expectCertificates([
      certificates.otelPublicCertificate,
      certificates.otelCaCertificate,
      certificates.otelPrivateKey
    ]);
  });

  it('should handle empty tokens array', () => {
    initialize({ tokens: [] });

    expect(getTokensField()).toBeVisible();
    expect(screen.queryByTestId('CancelIcon')).not.toBeInTheDocument();
  });

  it('should render tokens field as required', () => {
    initialize();

    expect(
      screen.getByText(labelSelectExistingCMATokens, { selector: 'label' })
    ).toHaveTextContent('*');
  });

  it('should have correct aria-labels for accessibility', () => {
    initialize();

    certificateLabels.forEach((label) => {
      expect(getInput(label)).toHaveAttribute('aria-label', label);
    });
  });

  it('should handle null values for certificates', () => {
    initialize({
      otelCaCertificate: null,
      otelPrivateKey: null,
      otelPublicCertificate: null,
      tokens: null
    });

    expectCertificates(['', '', '']);
  });

  it('should update the public certificate field', async () => {
    initialize();

    await userEvent.type(getInput(labelPublicCertificate), 'test.cert');

    expectCertificates(['test.cert', '', '']);
  });

  it('should update the CA certificate field', async () => {
    initialize();

    await userEvent.type(getInput(labelCaCertificate), 'test_ca.cert');

    expectCertificates(['', 'test_ca.cert', '']);
  });

  it('should update the private key field', async () => {
    initialize();

    await userEvent.type(getInput(labelPrivateKey), 'test.key');

    expectCertificates(['', '', 'test.key']);
  });

  it('should clear certificate fields when empty string is entered', async () => {
    initialize({ otelPublicCertificate: 'existing-public.crt' });

    await userEvent.clear(getInput(labelPublicCertificate));

    expectCertificates(['', '', '']);
  });

  it('should handle CMA tokens selection and change', async () => {
    initialize();

    await userEvent.click(getTokensField());
    await waitForRequest('@getTokens');
    await userEvent.click(
      await screen.findByRole('option', { name: 'new-token' })
    );

    expect(queryToken('testName')).toBeVisible();
    expect(queryToken('new-token_1')).toBeVisible();
  });

  it('should handle token deletion', async () => {
    initialize();

    await deleteToken('testName');

    expect(queryToken('testName')).not.toBeInTheDocument();
    expect(queryToken('testName2')).toBeVisible();
  });

  it('should handle empty tokens when changing CMA tokens', async () => {
    initialize({ tokens: [] });

    await userEvent.click(getTokensField());
    await screen.findByRole('option', { name: 'new-token' });
    await userEvent.keyboard('{Escape}');

    expect(screen.queryByTestId('CancelIcon')).not.toBeInTheDocument();
  });

  it('should keep the selected tokens while another is searched', async () => {
    initialize();

    await userEvent.type(getTokensField(), 'test-token');
    expect(getTokensField()).toHaveValue('test-token');

    await userEvent.clear(getTokensField());
    expect(getTokensField()).toHaveValue('');
    expect(queryToken('testName')).toBeVisible();
  });

  it('should properly remove tokens when delete is clicked', async () => {
    initialize({
      tokens: ['token1', 'token2', 'token3'].map(getToken)
    });

    await deleteToken('token1');

    expect(queryToken('token1')).not.toBeInTheDocument();
    expect(queryToken('token2')).toHaveTextContent('token2');
    expect(queryToken('token3')).toHaveTextContent('token3');

    await deleteToken('token2');

    expect(queryToken('token2')).not.toBeInTheDocument();
    expect(queryToken('token3')).toBeVisible();
  });
});
