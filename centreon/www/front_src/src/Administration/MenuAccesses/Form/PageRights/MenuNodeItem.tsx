import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import { IconButton, Typography } from '@mui/material';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import type { MenuNode, PageRight, PageRights } from '../../models';
import {
  labelCollapsePage,
  labelExpandPage,
  labelMainMenu
} from '../../translatedLabels';
import { getDescendants } from './menuTree';
import RightControl from './RightControl';

export interface ChangeProps {
  ancestors: Array<MenuNode>;
  node: MenuNode;
  right: PageRight | null;
}

interface Props {
  ancestors?: Array<MenuNode>;
  disabled: boolean;
  // While searching, every branch left is open.
  isSearching: boolean;
  node: MenuNode;
  onChange: (props: ChangeProps) => void;
  rights: PageRights;
}

const MenuNodeItem = ({
  ancestors = [],
  disabled,
  isSearching,
  node,
  onChange,
  rights
}: Props): ReactElement => {
  const { t } = useTranslation();
  const [isExpanded, setIsExpanded] = useState(false);

  const { children, hasReadOnlyRight, id } = node;
  const name = t(node.name);
  const hasChildren = children.length > 0;
  const isOpen = hasChildren && (isExpanded || isSearching);
  const descendants = getDescendants(node);
  const openedCount = descendants.filter((page) => rights[page.id]).length;
  const hasSections = children.some(({ section }) => section);

  return (
    <li>
      <div
        className="flex min-h-9 items-center gap-1 border-divider border-b pr-1"
        style={{ paddingLeft: `${ancestors.length * 24}px` }}
      >
        <div className="w-8 shrink-0">
          {hasChildren && (
            <IconButton
              aria-expanded={isOpen}
              aria-label={t(isOpen ? labelCollapsePage : labelExpandPage, {
                interpolation: { escapeValue: false },
                name
              })}
              data-testid={`page-toggle-${id}`}
              disabled={isSearching}
              onClick={() => setIsExpanded((current) => !current)}
              size="small"
            >
              <ExpandMoreIcon
                className={isOpen ? '' : '-rotate-90'}
                fontSize="small"
              />
            </IconButton>
          )}
        </div>
        <Typography
          className={ancestors.length === 0 ? 'font-medium' : ''}
          variant="body2"
        >
          {name}
        </Typography>
        {hasChildren && (
          <Typography color="textSecondary" variant="caption">
            {`${openedCount}/${descendants.length}`}
          </Typography>
        )}
        <div className="ml-auto shrink-0">
          <RightControl
            disabled={disabled}
            hasReadOnlyRight={hasReadOnlyRight}
            id={id}
            name={name}
            onChange={(right) => onChange({ ancestors, node, right })}
            right={rights[id] ?? null}
          />
        </div>
      </div>
      {isOpen && (
        <ul className="m-0 list-none p-0">
          {children.map((child, index) => {
            const isNewSection =
              hasSections && child.section !== children[index - 1]?.section;

            return (
              <li key={child.id}>
                {(isNewSection || (hasSections && index === 0)) && (
                  <Typography
                    className="block pt-2 pb-1"
                    color="textSecondary"
                    style={{
                      paddingLeft: `${(ancestors.length + 1) * 24 + 36}px`
                    }}
                    variant="caption"
                  >
                    {t(child.section ?? labelMainMenu)}
                  </Typography>
                )}
                <ul className="m-0 list-none p-0">
                  <MenuNodeItem
                    ancestors={[...ancestors, node]}
                    disabled={disabled}
                    isSearching={isSearching}
                    node={child}
                    onChange={onChange}
                    rights={rights}
                  />
                </ul>
              </li>
            );
          })}
        </ul>
      )}
    </li>
  );
};

export default MenuNodeItem;
