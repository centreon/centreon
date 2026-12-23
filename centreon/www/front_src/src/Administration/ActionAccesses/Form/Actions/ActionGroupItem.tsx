import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import { Checkbox, IconButton, Typography } from '@mui/material';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  actionLabels,
  categoryLabels,
  labelCollapseCategory,
  labelExpandCategory
} from '../../translatedLabels';
import type { ActionGroup } from './actionGroups';

interface Props {
  disabled: boolean;
  group: ActionGroup;
  // While searching, every category left is open.
  isSearching: boolean;
  onChange: (actions: Array<string>, isAllowed: boolean) => void;
  selected: Array<string>;
}

const rowClassName =
  'flex min-h-9 items-center gap-1 border-divider border-b pr-1';

const ActionGroupItem = ({
  disabled,
  group: { actions, allActions, category },
  isSearching,
  onChange,
  selected
}: Props): ReactElement => {
  const { t } = useTranslation();
  const [isExpanded, setIsExpanded] = useState(false);

  const name = t(categoryLabels[category]);
  const isOpen = isExpanded || isSearching;
  const allowedCount = allActions.filter((id) => selected.includes(id)).length;
  const isEveryActionAllowed = allowedCount === allActions.length;

  const renderCheckbox = (props: {
    checked: boolean;
    id: string;
    indeterminate?: boolean;
    label: string;
    onChange: (checked: boolean) => void;
  }): ReactElement => (
    <Checkbox
      checked={props.checked}
      className="ml-auto shrink-0"
      disabled={disabled}
      indeterminate={props.indeterminate}
      onChange={(_, checked) => props.onChange(checked)}
      size="small"
      slotProps={{
        input: {
          'aria-label': props.label,
          'data-testid': props.id
        } as object
      }}
    />
  );

  return (
    <li>
      <div className={rowClassName}>
        <div className="w-8 shrink-0">
          <IconButton
            aria-expanded={isOpen}
            aria-label={t(
              isOpen ? labelCollapseCategory : labelExpandCategory,
              {
                interpolation: { escapeValue: false },
                name
              }
            )}
            data-testid={`action-category-toggle-${category}`}
            disabled={isSearching}
            onClick={() => setIsExpanded((current) => !current)}
            size="small"
          >
            <ExpandMoreIcon
              className={isOpen ? '' : '-rotate-90'}
              fontSize="small"
            />
          </IconButton>
        </div>
        <Typography className="font-medium" variant="body2">
          {name}
        </Typography>
        <Typography color="textSecondary" variant="caption">
          {`${allowedCount}/${allActions.length}`}
        </Typography>
        {renderCheckbox({
          checked: isEveryActionAllowed,
          id: `action-category-${category}`,
          indeterminate: allowedCount > 0 && !isEveryActionAllowed,
          label: name,
          onChange: () => onChange(allActions, !isEveryActionAllowed)
        })}
      </div>
      {isOpen && (
        <ul className="m-0 list-none p-0">
          {actions.map((id) => {
            const label = t(actionLabels[id] ?? id);

            return (
              <li className={`${rowClassName} pl-15`} key={id}>
                <Typography variant="body2">{label}</Typography>
                {renderCheckbox({
                  checked: selected.includes(id),
                  id: `action-${id}`,
                  label,
                  onChange: (checked) => onChange([id], checked)
                })}
              </li>
            );
          })}
        </ul>
      )}
    </li>
  );
};

export default ActionGroupItem;
