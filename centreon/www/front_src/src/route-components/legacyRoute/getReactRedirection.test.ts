import type { Page } from '../../Navigation/models';
import { getReactRedirection } from './getReactRedirection';

const menu: Array<Page> = [
  {
    children: [
      {
        groups: [
          {
            children: [
              {
                is_react: true,
                label: 'Graphs',
                page: '20401',
                url: '/monitoring/performances/graphs'
              },
              {
                is_react: false,
                label: 'Templates',
                page: '20404',
                url: './include/views/graphTemplates/graphTemplates.php'
              }
            ],
            label: 'Main menu'
          }
        ],
        is_react: false,
        label: 'Performances',
        page: '204'
      }
    ],
    is_react: false,
    label: 'Monitoring',
    page: '2'
  }
];

describe('getReactRedirection', () => {
  it('sends a link to a page React serves to its route, with its parameters', () => {
    expect(
      getReactRedirection({
        menu,
        search:
          '?p=20401&mode=0&svc_id=central%3BPing&start=1796900232&end=1796986632'
      })
    ).toBe(
      '/monitoring/performances/graphs?mode=0&svc_id=central%3BPing&start=1796900232&end=1796986632'
    );
  });

  it('sends a link to a menu to the first page under it', () => {
    expect(getReactRedirection({ menu, search: '?p=204&svc_id=central' })).toBe(
      '/monitoring/performances/graphs?svc_id=central'
    );
  });

  it('leaves legacy pages, and pages out of the menu, to the legacy page', () => {
    expect(getReactRedirection({ menu, search: '?p=20404' })).toBeNull();
    expect(getReactRedirection({ menu, search: '?p=60101' })).toBeNull();
    expect(getReactRedirection({ menu, search: '?o=c' })).toBeNull();
    expect(getReactRedirection({ search: '?p=20401' })).toBeNull();
  });
});
