import BrokerIcon from '@mui/icons-material/AccountTreeOutlined';
import ServerIcon from '@mui/icons-material/DnsOutlined';
import StreamConnectorIcon from '@mui/icons-material/ExtensionOutlined';
import OtherIcon from '@mui/icons-material/HelpOutline';
import FileIcon from '@mui/icons-material/InsertDriveFileOutlined';
import WarningIcon from '@mui/icons-material/ReportProblemOutlined';
import GraphsIcon from '@mui/icons-material/ShowChart';
import EngineIcon from '@mui/icons-material/Speed';
import DatabaseIcon from '@mui/icons-material/StorageOutlined';
import ScriptIcon from '@mui/icons-material/Terminal';
import type { SvgIconProps } from '@mui/material';

import { Tooltip } from '@centreon/ui/components';

import { type ComponentType, type ReactElement, useId } from 'react';
import { useTranslation } from 'react-i18next';

import { unescaped } from '../../unescaped';
import PollerStateChip from '../components/PollerStateChip';
import type { PanelTab } from '../hooks/usePollerOfUrl';
import type { MapNode, NodeKind, PollerActivity } from '../models';
import {
  labelDatabase,
  labelFile,
  labelGraphFiles,
  labelOtherDestination,
  labelOtherServer,
  labelScript,
  labelShowPoller,
  labelStreamConnector
} from '../translatedLabels';
import type { Point } from './curve';
import { getNotice } from './getNotice';
import { nodeSize } from './layout';

interface Props {
  isDimmed: boolean;
  isSelected: boolean;
  node: MapNode;
  // of an engine or a broker
  poller?: PollerActivity;
  position: Point;
  selectPoller?: (id: number, tab: PanelTab) => void;
  setIsHighlighted: (isHighlighted: boolean) => void;
}

const icons: Record<NodeKind, ComponentType<SvgIconProps>> = {
  broker: BrokerIcon,
  database: DatabaseIcon,
  engine: EngineIcon,
  file: FileIcon,
  graphs: GraphsIcon,
  other: OtherIcon,
  script: ScriptIcon,
  server: ServerIcon,
  stream_connector: StreamConnectorIcon
};

const destinations: Partial<Record<NodeKind, string>> = {
  database: labelDatabase,
  file: labelFile,
  graphs: labelGraphFiles,
  other: labelOtherDestination,
  script: labelScript,
  server: labelOtherServer,
  stream_connector: labelStreamConnector
};

const MapNodeCard = ({
  isDimmed,
  isSelected,
  node,
  poller,
  position,
  selectPoller,
  setIsHighlighted
}: Props): ReactElement => {
  const { t } = useTranslation();
  const descriptionId = useId();
  const { kind, name } = node;
  const Icon = icons[kind];
  const isStopped = poller?.state === 'stopped';
  const destination = destinations[kind];
  const notice = getNotice(node);

  const title = destination
    ? t(destination)
    : kind === 'engine'
      ? (poller?.name ?? name)
      : name;
  const subtitle = title === name ? poller?.name : name;

  const border = isStopped
    ? 'border-l-error-main'
    : poller
      ? 'border-l-primary-main'
      : 'border-l-divider';
  const className = `absolute flex items-center gap-2 rounded-lg border border-solid border-divider border-l-4 ${border} bg-background-paper px-3 text-left text-text-primary transition-opacity ${isDimmed ? 'opacity-30' : ''} ${isSelected ? 'ring-2 ring-primary-main' : ''}`;
  const style = { ...nodeSize, left: position.x, top: position.y };

  const content = (
    <>
      <Icon className="shrink-0 text-text-secondary" fontSize="small" />
      <span className="flex min-w-0 flex-1 flex-col">
        <span className="truncate text-sm font-medium" title={title}>
          {title}
        </span>
        {subtitle && (
          <span
            className="truncate text-xs text-text-secondary"
            title={subtitle}
          >
            {subtitle}
          </span>
        )}
      </span>
      <span className="flex shrink-0 items-center gap-1" id={descriptionId}>
        {isStopped && <PollerStateChip state="stopped" />}
        {notice && (
          <>
            <WarningIcon className="text-warning-dark" fontSize="small" />
            <span className="sr-only">{t(notice)}</span>
          </>
        )}
      </span>
    </>
  );
  const highlight = {
    onBlur: () => setIsHighlighted(false),
    onFocus: () => setIsHighlighted(true),
    onMouseEnter: () => setIsHighlighted(true),
    onMouseLeave: () => setIsHighlighted(false)
  };

  const card =
    poller && selectPoller ? (
      <button
        {...highlight}
        aria-current={isSelected || undefined}
        aria-describedby={descriptionId}
        aria-label={t(labelShowPoller, {
          ...unescaped,
          name: `${poller.name} (${name})`
        })}
        className={`${className} cursor-pointer font-[inherit] hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary-main`}
        onClick={() =>
          selectPoller(poller.id, kind === 'broker' ? 'brokers' : 'engine')
        }
        style={style}
        type="button"
      >
        {content}
      </button>
    ) : (
      <div {...highlight} className={className} style={style}>
        {content}
      </div>
    );

  // on the whole card, so that it opens for the keyboard too
  return (
    <Tooltip describeChild followCursor={false} label={notice ? t(notice) : ''}>
      {card}
    </Tooltip>
  );
};

export default MapNodeCard;
