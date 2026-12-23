import { type AccessAction, ActionCategory } from '../../models';
import { actionLabels, categoryLabels } from '../../translatedLabels';

export interface ActionGroup {
  // Those a search leaves.
  actions: Array<string>;
  // What the switch of the category applies to, whatever the search.
  allActions: Array<string>;
  category: ActionCategory;
}

const normalize = (text: string): string =>
  text
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();

// The categories in order, without those a search leaves empty. A category
// whose name matches keeps all its actions.
export const getActionGroups = ({
  actions,
  search,
  t
}: {
  actions: Array<AccessAction>;
  search: string;
  t: (label: string) => string;
}): Array<ActionGroup> => {
  const matches = (label: string): boolean =>
    normalize(t(label)).includes(normalize(search.trim()));

  return Object.values(ActionCategory)
    .map((category) => {
      const allActions = actions
        .filter((action) => action.category === category)
        .map(({ id }) => id);

      return {
        actions: matches(categoryLabels[category])
          ? allActions
          : allActions.filter((id) => matches(actionLabels[id] ?? id)),
        allActions,
        category
      };
    })
    .filter((group) => group.actions.length > 0);
};

export const toggleActions = ({
  actions,
  isAllowed,
  selected
}: {
  actions: Array<string>;
  isAllowed: boolean;
  selected: Array<string>;
}): Array<string> => {
  const others = selected.filter((id) => !actions.includes(id));

  return isAllowed ? [...others, ...actions] : others;
};
