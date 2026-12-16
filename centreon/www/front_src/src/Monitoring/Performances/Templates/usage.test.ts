import i18next from 'i18next';

import { formatUsage, getDeleteWarning } from './usage';

const { t } = i18next;

beforeAll(() => i18next.init({ lng: 'en', resources: {} }));

describe('formatUsage', () => {
  it('names each kind of user, singular or plural, leaving out the absent ones', () => {
    expect(
      formatUsage({
        separator: ' · ',
        t,
        usage: { commands: 3, metaServices: 1, services: 12 }
      })
    ).toBe('12 services · 1 meta service · 3 commands');
    expect(
      formatUsage({
        separator: ', ',
        t,
        usage: { commands: 1, metaServices: 0, services: 1 }
      })
    ).toBe('1 service, 1 command');
  });

  it('has nothing to say of an unused template', () => {
    expect(
      formatUsage({
        separator: ' · ',
        t,
        usage: { commands: 0, metaServices: 0, services: 0 }
      })
    ).toBeNull();
  });
});

describe('getDeleteWarning', () => {
  const storage = {
    id: 2,
    isDefault: false,
    name: 'Storage',
    usage: { commands: 0, metaServices: 1, services: 12 }
  };

  it('adds up what uses the templates deleted, the default one left out', () => {
    expect(
      getDeleteWarning({
        rows: [
          storage,
          {
            id: 3,
            isDefault: false,
            name: 'Network',
            usage: { commands: 2, metaServices: 0, services: 3 }
          },
          {
            id: 1,
            isDefault: true,
            name: 'Default',
            usage: { commands: 9, metaServices: 9, services: 9 }
          }
        ],
        t
      })
    ).toBe(
      'Used by 15 services, 1 meta service, 2 commands, which will then use the default template.'
    );
  });

  it('warns of nothing for templates nothing uses, or whose usage is unknown', () => {
    expect(
      getDeleteWarning({
        rows: [
          { ...storage, usage: { commands: 0, metaServices: 0, services: 0 } }
        ],
        t
      })
    ).toBeNull();
    expect(
      getDeleteWarning({ rows: [{ id: 2, name: 'Storage' }], t })
    ).toBeNull();
  });
});
