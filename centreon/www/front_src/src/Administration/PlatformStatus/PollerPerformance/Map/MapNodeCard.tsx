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

import type { ComponentType, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Failure } from '../../BrokerStatistics/models';
import {
  labelBrokerNotCollected,
  labelBrokerNotPublished,
  labelBrokerNotRenewed,
  labelBrokerUnreadable
} from '../../BrokerStatistics/translatedLabels';
import { unescaped } from '../../unescaped';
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
import { nodeSize } from './layout';

interface Props {
  isDimmed: boolean;
  node: MapNode;
  // of an engine or a broker
  poller?: PollerActivity;
  position: Point;
  selectPoller?: (id: number) => void;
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

const failures: Record<Failure, string> = {
  not_collected: labelBrokerNotCollected,
  not_published: labelBrokerNotPublished,
  unreadable: labelBrokerUnreadable
};

const MapNodeCard = ({
  isDimmed,
  node: { failure, isOutdated, kind, name },
  poller,
  position,
  selectPoller,
  setIsHighlighted
}: Props): ReactElement => {
  const { t } = useTranslation();
  const Icon = icons[kind];
  const isStopped = poller?.state === 'stopped';
  const destination = destinations[kind];
  const outdatedNotice = isOutdated ? labelBrokerNotRenewed : null;
  const notice = failure === null ? outdatedNotice : failures[failure];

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
  const className = `absolute flex items-center gap-2 rounded-lg border border-solid border-divider border-l-4 ${border} bg-background-paper px-3 text-left text-text-primary transition-opacity ${isDimmed ? 'opacity-30' : ''}`;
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
      {notice && (
        <Tooltip label={t(notice)}>
          <WarningIcon
            className="shrink-0 text-warning-dark"
            fontSize="small"
          />
        </Tooltip>
      )}
    </>
  );
  const highlight = {
    onBlur: () => setIsHighlighted(false),
    onFocus: () => setIsHighlighted(true),
    onMouseEnter: () => setIsHighlighted(true),
    onMouseLeave: () => setIsHighlighted(false)
  };

  if (poller && selectPoller) {
    return (
      <button
        {...highlight}
        aria-label={t(labelShowPoller, {
          ...unescaped,
          name: `${poller.name} (${name})`
        })}
        className={`${className} cursor-pointer font-[inherit] hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary-main`}
        onClick={() => selectPoller(poller.id)}
        style={style}
        type="button"
      >
        {content}
      </button>
    );
  }

  return (
    <div {...highlight} className={className} style={style}>
      {content}
    </div>
  );
};

export default MapNodeCard;
