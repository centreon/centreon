import { ActionCategory } from '../../models';
import { getActionGroups, toggleActions } from './actionGroups';

const actions = [
  { category: ActionCategory.Host, id: 'host_comment' },
  { category: ActionCategory.Host, id: 'host_checks' },
  { category: ActionCategory.Global, id: 'top_counter' }
];

const search = (text: string) =>
  getActionGroups({ actions, search: text, t: (label) => label }).map(
    (group) => [group.category, group.actions, group.allActions.length]
  );

describe('Action groups', () => {
  it('groups the actions by category, in the order of the form', () => {
    expect(search('')).toEqual([
      ['global', ['top_counter'], 1],
      ['host', ['host_comment', 'host_checks'], 2]
    ]);
  });

  it('searches an action or a whole category, whatever the case', () => {
    expect(search(' COMMENT')).toEqual([['host', ['host_comment'], 2]]);
    expect(search('hosts')).toEqual([
      ['host', ['host_comment', 'host_checks'], 2]
    ]);
    expect(search('nothing')).toEqual([]);
  });

  it('allows or refuses actions and leaves the others as they are', () => {
    expect(
      toggleActions({
        actions: ['host_comment', 'host_checks'],
        isAllowed: true,
        selected: ['some_module_action', 'host_checks']
      })
    ).toEqual(['some_module_action', 'host_comment', 'host_checks']);
    expect(
      toggleActions({
        actions: ['host_checks'],
        isAllowed: false,
        selected: ['some_module_action', 'host_checks']
      })
    ).toEqual(['some_module_action']);
  });
});
