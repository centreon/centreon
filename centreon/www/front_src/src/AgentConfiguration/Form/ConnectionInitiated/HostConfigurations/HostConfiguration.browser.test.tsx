import { screen } from '@testing-library/react';

import { ConnectionMode } from '../../../models';
import {
  getInput,
  queryInput,
  renderInForm
} from '../../../Specs/renderInForm';
import {
  labelCACommonName,
  labelCaCertificate,
  labelDNSIP,
  labelPort,
  labelSelectExistingCMAToken
} from '../../../translatedLabels';
import HostConfiguration from './HostConfiguration';

const host = {
  address: '192.168.1.1',
  id: 1,
  name: 'test-host',
  pollerCaCertificate: '',
  pollerCaName: '',
  port: 8080,
  token: null
};

const initialize = (connectionMode: string = ConnectionMode.secure): void => {
  renderInForm({
    children: <HostConfiguration host={host} index={0} />,
    values: {
      configuration: { hosts: [host], pollerInitiated: true },
      connectionMode: { id: connectionMode, name: connectionMode }
    }
  });
};

describe('HostConfiguration', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('renders all required fields', () => {
    initialize();

    expect(getInput(labelDNSIP)).toBeRequired();
    expect(screen.getByTestId('portInput')).toBeRequired();
    expect(screen.getAllByText(labelPort)[0]).toBeVisible();
  });

  it('displays the correct host values', () => {
    initialize();

    expect(screen.getByDisplayValue('192.168.1.1')).toBeVisible();
    expect(screen.getByDisplayValue('8080')).toBeVisible();
  });

  it('shows certificate fields when connection mode is secure', () => {
    initialize();

    expect(getInput(labelCaCertificate)).toBeVisible();
    expect(screen.getAllByTestId(labelSelectExistingCMAToken)[0]).toBeVisible();
  });

  it('displays the host name correctly', () => {
    initialize();

    expect(screen.getByDisplayValue('test-host')).toBeVisible();
  });

  it('hides certificate fields when connection mode is not secure or insecure', () => {
    initialize('other');

    expect(queryInput(labelCaCertificate)).not.toBeInTheDocument();
    expect(queryInput(labelCACommonName)).not.toBeInTheDocument();
    expect(screen.getAllByTestId(labelSelectExistingCMAToken)[0]).toBeVisible();
  });
});
