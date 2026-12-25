import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { equipmentTypes } from '../equipmentTypes';
import type { EquipmentType } from '../models';
import {
  labelEquipmentError,
  labelNoEquipment,
  labelNotOnPublicPages,
  labelPartialData
} from '../translatedLabels';
import {
  accessPointHost,
  allHosts,
  antennaHost,
  esxHost,
  firewallHost,
  firstWaveHosts,
  otherHost,
  podHost,
  podWithContainersHost,
  routerHost,
  secondWaveHosts,
  serverHost,
  switchHost,
  vcenterHost,
  vmHost
} from './fixtures';
import initialize from './initialize';

const findEquipment = async (name: string): Promise<HTMLElement> =>
  screen.findByRole('link', { name: new RegExp(`^${name},`) });

const getConditions = (container: HTMLElement, part: string): Array<string> =>
  within(container)
    .getAllByTestId(part)
    .map((element) => element.dataset.condition ?? '');

describe('Equipment widget', () => {
  it('draws each host as the equipment it is, sorted by type', async () => {
    const { container } = initialize({ hosts: allHosts });

    await findEquipment('sw-core-01');

    expect(
      [...container.querySelectorAll<HTMLElement>('[data-type]')].map(
        ({ dataset }) => dataset.type
      )
    ).toEqual([
      'router',
      'firewall',
      'switch',
      'server',
      'vcenter',
      'esx',
      'pod',
      'pod',
      'other',
      'accessPoint',
      'antenna',
      'vm',
      'vm'
    ]);
  });

  it('colours only the ports that the monitoring names', async () => {
    initialize({ hosts: [switchHost] });

    const ports = getConditions(await findEquipment('sw-core-01'), 'port');

    expect(ports).toHaveLength(48);
    expect(ports[17]).toBe('critical');
    expect(ports[1]).toBe('warning');
    expect(ports.filter((condition) => condition === 'ok')).toHaveLength(46);
  });

  it('draws no port when none is monitored', async () => {
    initialize({ equipmentType: 'switch', hosts: [otherHost] });

    const equipment = await findEquipment('192.168.68.58');

    expect(equipment).toHaveAccessibleName(/, Switch, OK$/);
    expect(within(equipment).queryByTestId('port')).not.toBeInTheDocument();
  });

  it('gives a port the state of its own service', async () => {
    initialize({ hosts: [routerHost] });

    expect(getConditions(await findEquipment('rtr-par-01'), 'port')).toEqual([
      'ok',
      'ok',
      'ok',
      'warning'
    ]);
  });

  it('fills the disks and the gauges of a server', async () => {
    initialize({ hosts: [serverHost] });

    const equipment = await findEquipment('srv-db-01');

    expect(getConditions(equipment, 'disk')).toEqual([
      'ok',
      'warning',
      'ok',
      'critical',
      'ok'
    ]);
    expect(within(equipment).getByText('71%')).toBeVisible();
    expect(within(equipment).getByText('83%')).toBeVisible();
  });

  it('shows the machines of an ESX host and the datastores of a vCenter', async () => {
    initialize({ hosts: [esxHost, vcenterHost] });

    const esx = await findEquipment('esx-par-01');
    const vcenter = await findEquipment('vcenter-demo');

    expect(within(esx).getAllByTestId('vm-on')).toHaveLength(7);
    expect(within(esx).getAllByTestId('vm-off')).toHaveLength(2);
    expect(within(esx).getAllByTestId('port')).toHaveLength(2);
    expect(within(esx).getByText('33%')).toBeVisible();
    expect(getConditions(vcenter, 'datastore')).toEqual([
      'ok',
      'ok',
      'ok',
      'warning',
      'ok'
    ]);
  });

  it('shows the containers, counted or named', async () => {
    initialize({ hosts: [podHost, podWithContainersHost] });

    expect(
      getConditions(await findEquipment('mac-mini-docker'), 'container')
    ).toHaveLength(25);
    expect(
      getConditions(await findEquipment('cart-7f9c'), 'container')
    ).toEqual(['ok', 'ok', 'warning']);
  });

  it('tells the figure that matters', async () => {
    initialize({ hosts: [accessPointHost, antennaHost, firewallHost] });

    expect(await findEquipment('wifi-hall-02')).toHaveTextContent('42 clients');
    expect(await findEquipment('antenna-roof')).toHaveTextContent('-61 dBm');
    expect(await findEquipment('fw-par-01')).toHaveTextContent(
      '48210 sessions'
    );
  });

  it('stops the waves of an access point that is down', async () => {
    initialize({ hosts: [{ ...accessPointHost, severity: 1 }] });

    const equipment = await findEquipment('wifi-hall-02');

    expect(equipment).toHaveAccessibleName(/, Critical, Down$/);
    expect(within(equipment).queryByTestId('wave')).not.toBeInTheDocument();
  });

  it('tells a handled problem apart', async () => {
    initialize({
      hosts: [
        {
          ...switchHost,
          services: [
            {
              ...switchHost.services?.[0],
              acknowledged: true,
              name: 'Interfaces'
            }
          ]
        }
      ]
    });

    const equipment = await findEquipment('sw-core-01');

    expect(equipment).toHaveAccessibleName(/, Acknowledged,/);
    expect(getConditions(equipment, 'port')[17]).toBe('acknowledged');
  });

  it('lists the services, the problems first, and links to Resources Status', async () => {
    initialize({ hosts: [serverHost] });

    const equipment = await findEquipment('srv-db-01');
    await userEvent.hover(equipment);

    const tooltip = await screen.findByRole('tooltip');
    expect(
      within(tooltip)
        .getAllByRole('listitem')
        .map(({ textContent }) => textContent)
    ).toEqual(['DisksCritical', 'MemoryWarning', 'CpuOK']);
    expect(equipment).toHaveAttribute(
      'href',
      expect.stringContaining('/monitoring/resources?details=')
    );
  });

  it('has no link in the preview', async () => {
    initialize({ hosts: [vmHost(20, 'web-01')], isFromPreview: true });

    expect(
      await screen.findByRole('img', { name: /^web-01, Virtual machine, OK$/ })
    ).toBeVisible();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
  });

  it('reads the services and metrics of the hosts found, and only theirs', async () => {
    const { requests } = initialize({ hosts: [esxHost, switchHost] });

    await findEquipment('esx-par-01');

    expect(requests.hosts[0].searchParams.get('hostgroup_names')).toBe(
      '["Paris"]'
    );
    expect(requests.hosts[0].searchParams.has('search')).toBe(false);
    expect(requests.services[0].searchParams.get('search')).toBe(
      '{"$and":[{"parent_id":{"$in":[6,1]}}]}'
    );
    expect(requests.metrics[0].searchParams.get('search')).toBe(
      '{"$and":[{"host.id":{"$in":[6,1]}}]}'
    );
  });

  it('tells how many hosts are not shown', async () => {
    initialize({ hosts: [otherHost], total: 75 });

    await findEquipment('192.168.68.58');

    expect(screen.getByText('74 other hosts are not shown')).toBeVisible();
    expect(screen.queryByText(labelPartialData)).not.toBeInTheDocument();
  });

  it('says when there is no host, or when they cannot be read', async () => {
    const { requests, unmount } = initialize({ hosts: [] });

    expect(await screen.findByText(labelNoEquipment)).toBeVisible();
    expect(requests.services).toHaveLength(0);
    unmount();

    initialize({ statusCode: 500 });

    expect(await screen.findByText(labelEquipmentError)).toBeVisible();
  });

  it('asks for nothing on a public page', async () => {
    const { requests } = initialize({
      hosts: [switchHost],
      isOnPublicPage: true
    });

    expect(await screen.findByText(labelNotOnPublicPages)).toBeVisible();
    await waitFor(() => expect(requests.hosts).toHaveLength(0));
  });

  it('recognizes and sums up the equipment of the first wave', async () => {
    const { container } = initialize({ hosts: firstWaveHosts });

    await findEquipment('lb-web-01');

    expect(
      [...container.querySelectorAll<HTMLElement>('[data-type]')].map(
        ({ dataset }) => dataset.type
      )
    ).toEqual([
      'loadBalancer',
      'database',
      'storage',
      'ups',
      'rack',
      'desktop',
      'laptop',
      'printer',
      'ipPhone',
      'camera',
      'plc',
      'pump',
      'tank',
      'evCharger',
      'environmentSensor',
      'car',
      'truck',
      'ship',
      'paymentTerminal',
      'atm',
      'other'
    ]);
    expect(
      container.querySelectorAll('[data-testid="state-light"]')
    ).toHaveLength(firstWaveHosts.length);
    expect(await findEquipment('pump-03')).toHaveAccessibleName(
      'pump-03, Pump, OK, 4.2 bar'
    );
    expect(await findEquipment('car-18')).toHaveAccessibleName(
      'car-18, Car, OK, 62%'
    );
    expect(await findEquipment('phone-2041')).toHaveAccessibleName(
      'phone-2041, IP phone, OK, Ping 4 ms'
    );
  });

  it('draws what is measured, at fault only where the monitoring says so', async () => {
    initialize({ hosts: firstWaveHosts });

    const ups = await findEquipment('ups-par-01');
    const sensor = await findEquipment('sensor-cold-01');
    const printer = await findEquipment('printer-02');

    expect(getConditions(await findEquipment('lb-web-01'), 'member')).toEqual([
      'ok',
      'ok',
      'critical',
      'ok'
    ]);
    expect(
      getConditions(await findEquipment('plc-line-02'), 'light').filter(
        (condition) => condition === 'critical'
      )
    ).toHaveLength(1);
    expect(getConditions(await findEquipment('rack-a3'), 'unit')).toHaveLength(
      6
    );
    expect(within(ups).getByText('62%')).toBeVisible();
    expect(within(ups).getByText('31 min')).toBeVisible();
    expect(within(sensor).getByText('7.8 °C')).toBeVisible();
    expect(within(sensor).getByText('61%')).toBeVisible();
    expect(within(printer).getAllByTestId('level')).toHaveLength(4);
  });

  it('never draws an element as more severe than its service', async () => {
    const [disks] = (serverHost.services ?? []).slice(-1);
    initialize({
      hosts: [
        {
          ...serverHost,
          services: [{ ...disks, information: 'WARNING', severity: 2 }]
        }
      ]
    });

    expect(getConditions(await findEquipment('srv-db-01'), 'disk')).toEqual([
      'ok',
      'warning',
      'ok',
      'warning',
      'ok'
    ]);
  });

  it('invents no value for an equipment that measures none', async () => {
    const { unmount } = initialize({
      equipmentType: 'tank',
      hosts: [otherHost]
    });
    let equipment = await findEquipment('192.168.68.58');

    expect(equipment).toHaveAccessibleName(/, Tank, OK$/);
    expect(within(equipment).queryByTestId('level')).not.toBeInTheDocument();
    expect(equipment.querySelector('text')).toBeNull();
    unmount();

    initialize({ equipmentType: 'ups', hosts: [otherHost] });
    equipment = await findEquipment('192.168.68.58');

    expect(within(equipment).queryByTestId('battery')).not.toBeInTheDocument();
  });

  it('turns off the screen of a terminal that is down', async () => {
    initialize({ hosts: firstWaveHosts });

    expect(
      within(await findEquipment('pos-store-03')).getByTestId('power')
    ).toBeVisible();
  });

  it('draws a host as the type chosen for it, before the one for all', async () => {
    initialize({
      equipmentType: 'server',
      hosts: [switchHost, otherHost],
      hostTypes: { 1: 'ship' }
    });

    expect(await findEquipment('sw-core-01')).toHaveAccessibleName(/, Ship,/);
    expect(await findEquipment('192.168.68.58')).toHaveAccessibleName(
      /, Server,/
    );
  });

  it('recognizes the type again when the one saved is not known', async () => {
    initialize({
      hosts: [switchHost],
      hostTypes: { 1: 'submarine' as EquipmentType }
    });

    expect(await findEquipment('sw-core-01')).toHaveAccessibleName(/, Switch,/);
  });

  it('recognizes and draws the equipment of the second wave', async () => {
    const { container } = initialize({ hosts: secondWaveHosts });

    await findEquipment('wan-lyon');

    expect(
      [...container.querySelectorAll<HTMLElement>('[data-type]')].map(
        ({ dataset }) => dataset.type
      )
    ).toEqual([
      'internetLink',
      'website',
      'tapeLibrary',
      'smartphone',
      'displayScreen',
      'operatorPanel',
      'robotArm',
      'conveyor',
      'motor',
      'valve',
      'oven',
      'windTurbine',
      'solarPanels',
      'generator',
      'transformer',
      'electricalPanel',
      'energyMeter',
      'airConditioner',
      'elevator',
      'accessDoor',
      'smokeDetector',
      'streetLight',
      'bus',
      'forklift',
      'train',
      'plane',
      'drone',
      'trafficLight',
      'refrigeratedDisplay',
      'patientMonitor'
    ]);
    expect(
      container.querySelectorAll('[data-testid="state-light"]')
    ).toHaveLength(secondWaveHosts.length);
    expect(await findEquipment('turbine-04')).toHaveAccessibleName(
      'turbine-04, Wind turbine, OK, 1.8 MW'
    );
    expect(
      within(await findEquipment('turbine-04')).getByText('11 m/s')
    ).toBeVisible();
    expect(
      within(await findEquipment('monitor-icu-04')).getByText('91%')
    ).toBeVisible();
  });

  it('shows which breaker, panel or tape the monitoring tells about', async () => {
    initialize({ hosts: secondWaveHosts });

    const breakers = getConditions(await findEquipment('tgbt-b2'), 'breaker');
    const panels = getConditions(await findEquipment('solar-roof-02'), 'panel');

    expect(breakers).toHaveLength(18);
    expect(breakers.indexOf('critical')).toBe(9);
    expect(panels).toHaveLength(12);
    expect(panels.indexOf('critical')).toBe(6);
    expect(
      within(await findEquipment('tape-lib-01')).getAllByTestId('tape')
    ).toHaveLength(27);
  });

  it('draws smoke only when the monitoring found some', async () => {
    const [smokeDetector] = secondWaveHosts.filter(
      ({ name }) => name === 'smoke-f2-08'
    );
    const { unmount } = initialize({ hosts: [smokeDetector] });

    expect(
      within(await findEquipment('smoke-f2-08')).getAllByTestId('smoke')
    ).toHaveLength(3);
    unmount();

    initialize({
      hosts: [{ ...smokeDetector, services: [{ name: 'Smoke' }] }]
    });

    expect(
      within(await findEquipment('smoke-f2-08')).queryByTestId('smoke')
    ).not.toBeInTheDocument();
  });

  it.each(equipmentTypes)(
    'writes no value on a %s that measures none, up or down',
    async (equipmentType) => {
      const { unmount } = initialize({ equipmentType, hosts: [otherHost] });

      expect(
        within(await findEquipment('192.168.68.58')).queryByTestId('plate')
      ).not.toBeInTheDocument();
      unmount();

      initialize({ equipmentType, hosts: [{ ...otherHost, severity: 1 }] });

      expect(await findEquipment('192.168.68.58')).toHaveAccessibleName(
        /Critical, Down$/
      );
    }
  );
});
