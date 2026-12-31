import { Chip } from '@mui/material';

import type { ReactElement } from 'react';

import type { RouteHierarchy } from './models';
import type { EntryVariant } from './styles';

interface Props {
  entry: RouteHierarchy;
  variant: EntryVariant;
}

const EntryLabel = ({ entry, variant }: Props): ReactElement => {
  const { Icon, badge, label } = entry;

  return (
    <>
      {variant === 'root' && Icon && <Icon className="shrink-0" />}
      <span className="min-w-0 flex-1">{label}</span>
      {badge && (
        <Chip
          className="h-4 text-[10px] font-bold uppercase"
          color="secondary"
          label={badge}
          size="small"
        />
      )}
    </>
  );
};

export default EntryLabel;
