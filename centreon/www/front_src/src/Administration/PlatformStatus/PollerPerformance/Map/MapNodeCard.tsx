import BrokerIcon from '@mui/icons-material/AccountTreeOutlined';
import ServerIcon from '@mui/icons-material/DnsOutlined';
import PollersIcon from '@mui/icons-material/DynamicFeed';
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

import { labelConnectionsDown } from '../../BrokerStatistics/translatedLabels';
import { unescaped } from '../../unescaped';
import PollerStateChip from '../components/PollerStateChip';
import type { PanelTab } from '../hooks/usePollerOfUrl';
import type { PollerActivity } from '../models';
import {
  labelDatabase,
  labelFile,
  labelGraphFiles,
  labelNoProblem,
  labelOtherDestination,
  labelOtherServer,
  labelPollerCount,
  labelRemoteServer,
  labelScript,
  labelShowGroup,
  labelShowPoller,
  labelStreamConnector,
  labelWithProblem
} from '../translatedLabels';
import type { Point } from './curve';
import { getNotice } from './getNotice';
import { nodeSize } from './layout';
import type { ShownNode } from './simplify';

interface Props {
  isDimmed: boolean;
  isSelected: boolean;
  node: ShownNode;
  openGroup: (destination: string) => void;
  // of an engine or a broker
  poller?: PollerActivity;
  position: Point;
  selectPoller?: (id: number, tab: PanelTab) => void;
  setIsHighlighted: (isHighlighted: boolean) => void;
}

const icons: Record<ShownNode['kind'], ComponentType<SvgIconProps>> = {
  broker: BrokerIcon,
  database: DatabaseIcon,
  engine: EngineIcon,
  file: FileIcon,
  graphs: GraphsIcon,
  other: OtherIcon,
  pollers: PollersIcon,
  remote: ServerIcon,
  script: ScriptIcon,
  server: ServerIcon,
  stream_connector: StreamConnectorIcon
};

const destinations: Partial<Record<ShownNode['kind'], string>> = {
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
  openGroup,
  poller,
  position,
  selectPoller,
  setIsHighlighted
}: Props): ReactElement => {
  const { t } = useTranslation();
  const descriptionId = useId();
  const { group, kind, name } = node;
  const Icon = icons[kind];
  const isStopped = poller?.state === 'stopped';
  // the state of a stopped poller tells the rest
  const tellsConnection = !!node.hasConnectionDown && !isStopped;
  const destination = destinations[kind];
  const notice = getNotice(node);

  const getTexts = (): { subtitle?: string; title: string } => {
    if (tellsConnection) {
      return {
        subtitle: t(labelConnectionsDown),
        title: poller?.name ?? name
      };
    }
    if (group) {
      return {
        subtitle:
          group.problems > 0
            ? t(labelWithProblem, { total: group.problems })
            : t(labelNoProblem),
        title: t(labelPollerCount, { total: group.total })
      };
    }
    if (kind === 'remote') {
      return { subtitle: t(labelRemoteServer), title: name };
    }
    if (destination) {
      return { subtitle: name, title: t(destination) };
    }
    const title = kind === 'engine' ? (poller?.name ?? name) : name;

    return { subtitle: title === name ? poller?.name : name, title };
  };
  const { subtitle, title } = getTexts();
  const isSubtitleProblem = tellsConnection || (group?.problems ?? 0) > 0;

  const border =
    isStopped || node.hasProblem || isSubtitleProblem
      ? 'border-l-error-main'
      : poller || group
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
            className={`truncate text-xs ${isSubtitleProblem ? 'text-error-main' : 'text-text-secondary'}`}
            title={subtitle}
          >
            {subtitle}
          </span>
        )}
      </span>
      <span className="flex shrink-0 items-center gap-1" id={descriptionId}>
        {(group || tellsConnection) && (
          <span className="sr-only">{subtitle}</span>
        )}
        {poller && (isStopped || (node.hasProblem && !tellsConnection)) && (
          <PollerStateChip state={poller.state} />
        )}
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

  const getAction = (): { label: string; open: () => void } | null => {
    if (group) {
      return {
        label: t(labelShowGroup, {
          ...unescaped,
          name: group.destinationName
            ? `${title} (${group.destinationName})`
            : title
        }),
        open: () => openGroup(group.destination)
      };
    }
    if (!poller || !selectPoller) {
      return null;
    }

    return {
      label: t(labelShowPoller, {
        ...unescaped,
        name: poller.name === name ? name : `${poller.name} (${name})`
      }),
      open: () =>
        selectPoller(poller.id, kind === 'broker' ? 'brokers' : 'engine')
    };
  };
  const action = getAction();

  const card = action ? (
    <button
      {...highlight}
      aria-current={isSelected || undefined}
      aria-describedby={descriptionId}
      aria-label={action.label}
      className={`${className} cursor-pointer font-[inherit] hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary-main`}
      onClick={action.open}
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
