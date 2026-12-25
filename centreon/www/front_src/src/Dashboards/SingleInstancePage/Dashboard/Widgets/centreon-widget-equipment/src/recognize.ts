import type { EquipmentType } from './equipmentTypes';
import type { Host, MonitoredService } from './models';

type Rule = [EquipmentType, RegExp];

// What is monitored tells more than a name: the services keep the prefix of
// the monitoring connector that created them.
const serviceRules: Array<Rule> = [
  ['vcenter', /^(datacenter|vcenter|vcsa)\b/i],
  ['esx', /^esx/i],
  ['vm', /^vm\b/i],
  ['pod', /^(docker|containers?|pods?|kubernetes|k8s)\b/i],
  ['accessPoint', /^(ssid|wi-?fi|wireless|wlan)\b/i],
  ['firewall', /^(vpn|ipsec|firewall)\b/i],
  ['router', /^(bgp|ospf|hsrp|vrrp)\b/i]
];

const words: Array<[EquipmentType, Array<string>]> = [
  ['vcenter', ['vcenter', 'vcsa']],
  ['esx', ['esx', 'esxi']],
  ['firewall', ['fw', 'firewall', 'fortigate', 'stormshield', 'pfsense']],
  ['router', ['rtr', 'router', 'routeur', 'gw', 'gateway']],
  ['switch', ['sw', 'swi', 'switch', 'catalyst', 'nexus']],
  ['accessPoint', ['ap', 'wifi', 'wlan', 'unifi']],
  ['antenna', ['antenna', 'antenne', 'bts']],
  ['pod', ['pod', 'k8s', 'kube']],
  ['vm', ['vm']],
  ['server', ['srv', 'server', 'serveur']],
  ['loadBalancer', ['lb', 'haproxy', 'bigip', 'loadbalancer']],
  ['storage', ['nas', 'san', 'netapp', 'synology', 'qnap']],
  ['ups', ['ups', 'onduleur']],
  ['rack', ['rack']],
  ['database', ['db', 'sql', 'mysql', 'mariadb', 'postgres', 'oracle']],
  ['laptop', ['laptop', 'notebook', 'macbook']],
  ['desktop', ['pc', 'desktop', 'workstation', 'imac']],
  ['printer', ['prn', 'printer', 'imprimante']],
  ['ipPhone', ['phone', 'ipphone', 'voip']],
  ['camera', ['cam', 'camera', 'cctv']],
  ['plc', ['plc', 'automate', 'simatic']],
  ['pump', ['pump', 'pompe']],
  ['tank', ['tank', 'cuve', 'silo']],
  ['environmentSensor', ['sensor', 'sonde', 'capteur', 'thermometer']],
  ['evCharger', ['evse', 'charger', 'wallbox']],
  ['truck', ['truck', 'camion', 'lorry']],
  ['car', ['car', 'vehicle', 'voiture']],
  ['ship', ['ship', 'boat', 'vessel', 'bateau', 'navire']],
  ['paymentTerminal', ['pos', 'tpe']],
  ['atm', ['atm', 'dab']]
];

// "sw-core-01" and "sw01" both give "sw"; "k8s" is kept whole.
const getWords = (text: string): Array<string> =>
  text
    .toLowerCase()
    .split(/[^a-z0-9]+/)
    .flatMap((word) => [word, word.replace(/\d+$/, '')]);

const recognizeByText = (text: string): EquipmentType | undefined => {
  const found = getWords(text);

  return words.find(([, names]) =>
    names.some((name) => found.includes(name))
  )?.[0];
};

export const recognizeType = (
  host: Host,
  services: Array<MonitoredService>
): EquipmentType =>
  serviceRules.find(([, rule]) =>
    services.some(({ name }) => rule.test(name))
  )?.[0] ??
  recognizeByText(host.name) ??
  recognizeByText(`${host.alias ?? ''} ${host.iconName ?? ''}`) ??
  (services.some(({ name }) => /^(cpu|memory|disk|storage|swap)/i.test(name))
    ? 'server'
    : 'other');
