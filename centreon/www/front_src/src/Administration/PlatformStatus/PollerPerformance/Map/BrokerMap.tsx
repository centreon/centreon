import LockIcon from '@mui/icons-material/LockOutlined';
import { Typography, useMediaQuery } from '@mui/material';

import { type ReactElement, useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

import Message from '../../components/Message';
import { useFormat } from '../../hooks/useFormat';
import { unescaped } from '../../unescaped';
import type { PanelTab } from '../hooks/usePollerOfUrl';
import type { DataFlow, MapLink, PollerPerformance } from '../models';
import {
  labelDataFlow,
  labelDataFlowDescription,
  labelEventsInQueueShort,
  labelEventsPerSecondShort,
  labelNoLink
} from '../translatedLabels';
import type { Point } from './curve';
import Legend from './Legend';
import LinksTable from './LinksTable';
import { getLayout, nodeSize } from './layout';
import MapLinkLine from './MapLinkLine';
import MapNodeCard from './MapNodeCard';
import { simplify } from './simplify';

interface Props extends DataFlow {
  // whose brokers show one by one, as those of the central
  detailedPollerId?: number;
  // shows the pollers drawn as one, by the place they send to
  openGroup: (destination: string) => void;
  // of the whole platform, when the map shows a part of it
  performance: PollerPerformance;
  // when a node leads to the detail of its poller
  selectPoller?: (id: number, tab: PanelTab) => void;
  // the one whose detail shows: its part of the map stands out
  selectedPollerId?: number | null;
}

// the length of the arrow
const arrowLength = 10;

// around the map, as `p-6`
const padding = 24;

const BrokerMap = ({
  detailedPollerId,
  links: allLinks,
  nodes: allNodes,
  openGroup,
  performance,
  selectPoller,
  selectedPollerId = null
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { toNumber } = useFormat();
  const isMotionReduced = useMediaQuery('(prefers-reduced-motion: reduce)');
  const [highlightedId, setHighlightedId] = useState<string | null>(null);
  const [pickedId, setPickedId] = useState<string | null>(null);
  const { links, nodes } = useMemo(
    () =>
      simplify({
        detailedPollerIds: performance.pollers
          .filter(({ id, isLocal }) => isLocal || id === detailedPollerId)
          .map(({ id }) => id),
        links: allLinks,
        nodes: allNodes,
        performance,
        selectedPollerId
      }),
    [allLinks, allNodes, detailedPollerId, performance, selectedPollerId]
  );
  const { height, positions, width } = useMemo(
    () => getLayout({ links, nodes }),
    [links, nodes]
  );

  const container = useRef<HTMLDivElement>(null);
  const selectedIds = nodes
    .filter(
      ({ pollerId }) => pollerId !== null && pollerId === selectedPollerId
    )
    .map(({ id }) => id);
  // the node picked, or the first one when the poller was picked elsewhere
  const shownId = selectedIds.find((id) => id === pickedId) ?? selectedIds[0];
  const { x: selectedX, y: selectedY } = positions[shownId] ?? {};

  // the panel that opens leaves less room to the map
  useEffect(() => {
    if (
      container.current &&
      selectedX !== undefined &&
      selectedY !== undefined
    ) {
      const { clientHeight, clientWidth, scrollLeft, scrollTop } =
        container.current;
      const isInView =
        selectedX + padding >= scrollLeft &&
        selectedX + padding + nodeSize.width <= scrollLeft + clientWidth &&
        selectedY + padding >= scrollTop &&
        selectedY + padding + nodeSize.height <= scrollTop + clientHeight;
      if (!isInView) {
        container.current.scrollTo({ left: selectedX, top: selectedY });
      }
    }
  }, [selectedX, selectedY]);

  // a card that left the map tells nothing when it goes
  const focusedIds = nodes.some(({ id }) => id === highlightedId)
    ? [highlightedId]
    : selectedIds;
  const isDimmed = ({ source, target }: MapLink): boolean =>
    focusedIds.length > 0 &&
    !focusedIds.includes(source) &&
    !focusedIds.includes(target);
  const litIds = [
    ...focusedIds,
    ...links
      .filter((link) => !isDimmed(link))
      .flatMap(({ source, target }) => [source, target])
  ];

  const lines = links.map((link) => {
    const parallel = links.filter(
      ({ source, target }) => source === link.source && target === link.target
    );
    // side by side when two links join the same nodes
    const shift = (parallel.indexOf(link) - (parallel.length - 1) / 2) * 22;
    const source = positions[link.source];
    const target = positions[link.target];
    const from: Point = {
      x: source.x + nodeSize.width,
      y: source.y + nodeSize.height / 2 + shift
    };
    const to: Point = {
      x: target.x - arrowLength,
      y: target.y + nodeSize.height / 2 + shift
    };

    return {
      from,
      key: `${link.source}-${link.target}-${link.name}`,
      link,
      to
    };
  });

  const renderFigures = ({
    eventsPerSecond,
    isEncrypted,
    queuedEvents
  }: MapLink): ReactElement => {
    const hasQueue = queuedEvents !== null && queuedEvents > 0;

    return (
      <>
        {isEncrypted && <LockIcon className="text-[0.75rem]" />}
        {/* what waits tells more than a flow at zero */}
        {eventsPerSecond !== null && (eventsPerSecond > 0 || !hasQueue) && (
          <span>
            {t(labelEventsPerSecondShort, {
              ...unescaped,
              value: toNumber(eventsPerSecond)
            })}
          </span>
        )}
        {hasQueue && (
          <strong className="font-medium text-text-primary">
            {t(labelEventsInQueueShort, {
              ...unescaped,
              value: toNumber(queuedEvents)
            })}
          </strong>
        )}
      </>
    );
  };

  return (
    <section
      aria-label={t(labelDataFlow)}
      className="flex min-w-0 flex-col gap-4 rounded-lg border border-solid border-divider bg-background-paper p-4"
    >
      <div className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <Typography component="h2" variant="h6">
            {t(labelDataFlow)}
          </Typography>
          <p className="m-0 text-sm text-text-secondary">
            {t(labelDataFlowDescription)}
          </p>
        </div>
        <Legend />
      </div>
      {links.length === 0 ? (
        <Message message={t(labelNoLink)} />
      ) : (
        <>
          <div
            className="max-h-[36rem] overflow-auto rounded-md bg-background-widget p-6"
            ref={container}
          >
            <div className="relative mx-auto" style={{ height, width }}>
              <svg
                aria-hidden
                className="absolute inset-0 overflow-visible"
                height={height}
                width={width}
              >
                {lines.map(({ from, key, link, to }) => (
                  <MapLinkLine
                    from={from}
                    isDimmed={isDimmed(link)}
                    isMoving={!isMotionReduced}
                    key={key}
                    link={link}
                    to={to}
                  />
                ))}
              </svg>
              {nodes.map((node) => (
                <MapNodeCard
                  isDimmed={focusedIds.length > 0 && !litIds.includes(node.id)}
                  isSelected={selectedIds.includes(node.id)}
                  key={node.id}
                  node={node}
                  openGroup={openGroup}
                  poller={performance.pollers.find(
                    ({ id }) => id === node.pollerId
                  )}
                  position={positions[node.id]}
                  selectPoller={
                    selectPoller &&
                    ((id, tab) => {
                      setPickedId(node.id);
                      setHighlightedId(null);
                      selectPoller(id, tab);
                    })
                  }
                  setIsHighlighted={(isHighlighted) =>
                    setHighlightedId(isHighlighted ? node.id : null)
                  }
                />
              ))}
              {lines
                .filter(
                  ({ link }) =>
                    link.isEncrypted ||
                    link.eventsPerSecond !== null ||
                    link.queuedEvents !== null
                )
                .map(({ from, key, link, to }) => (
                  <span
                    aria-hidden
                    className={`pointer-events-none absolute flex -translate-x-1/2 -translate-y-1/2 items-center gap-1 whitespace-nowrap rounded-sm bg-background-paper px-1.5 py-0.5 text-xs text-text-secondary tabular-nums transition-opacity ${isDimmed(link) ? 'opacity-15' : ''}`}
                    key={key}
                    style={{
                      left: (from.x + to.x) / 2,
                      top: (from.y + to.y) / 2
                    }}
                  >
                    {renderFigures(link)}
                  </span>
                ))}
            </div>
          </div>
          <LinksTable links={allLinks} nodes={allNodes} />
        </>
      )}
    </section>
  );
};

export default BrokerMap;
