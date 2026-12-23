import DragIndicatorIcon from '@mui/icons-material/DragIndicator';
import { Card, useTheme } from '@mui/material';

import clsx from 'clsx';
import { useAtomValue } from 'jotai';
import { equals, isNil, omit, type } from 'ramda';
import {
  type CSSProperties,
  type MouseEvent,
  type ReactElement,
  RefObject,
  useEffect,
  useMemo
} from 'react';

import ExpandableContainer from '../components/ExpandableContainer';
import type { Parameters } from '../components/ExpandableContainer/models';
import { useMemoComponent, useViewportIntersection } from '../utils';
import { isResizingItemAtom } from './atoms';

interface DashboardItemProps {
  additionalMemoProps?: Array<unknown>;
  canMove?: boolean;
  children: Array<
    | ReactElement
    | (({ isInViewport }: { isInViewport: boolean }) => ReactElement)
  >;
  className?: string;
  disablePadding?: boolean;
  // Shows the actions only while the item is hovered or focused.
  hasActionsOnHover?: boolean;
  header?: ReactElement | ((params: Parameters) => ReactElement);
  id: string;
  onMouseDown?: (e: MouseEvent<HTMLDivElement>) => void;
  onMouseUp?: (e: MouseEvent<HTMLDivElement>) => void;
  onTouchEnd?: (e: React.TouchEvent<HTMLDivElement>) => void;
  overlayActions?: ReactElement | ((params: Parameters) => ReactElement);
  overlayInfo?: ReactElement | ((params: Parameters) => ReactElement);
  style?: CSSProperties;
  ref?: RefObject<HTMLDivElement>;
}

const Item = ({
  children,
  style,
  className,
  header,
  onMouseDown,
  onMouseUp,
  onTouchEnd,
  id,
  disablePadding = false,
  hasActionsOnHover = false,
  canMove = false,
  additionalMemoProps = [],
  overlayActions,
  overlayInfo,
  ref
}: DashboardItemProps): ReactElement => {
  const { isInViewport, setElement } = useViewportIntersection({
    rootMargin: '140px 0px 140px 0px'
  });
  const hasHeader = !isNil(header);

  const theme = useTheme();

  const isResizingItem = useAtomValue(isResizingItemAtom);

  const isResizing = useMemo(
    () => equals(id, isResizingItem),
    [isResizingItem, id]
  );

  const sanitizedReactGridLayoutClassName = useMemo(
    () => (isResizing ? className : className?.replace(' resizing ', '')),
    [className, isResizing]
  );

  // The grid only starts a drag from the drag handle (see Layout).
  const listeners = {
    onMouseDown,
    onMouseUp,
    onTouchEnd
  };

  useEffect(() => {
    if (isNil(ref?.current)) {
      return;
    }

    setElement(ref.current);
  }, [ref, setElement]);

  const newTransform =
    style?.transform &&
    `translate3d(${style.transform.match(/translate\(([a-z0-9 ,-]+)\)/)?.[1]}, 0px)`;

  return useMemoComponent({
    Component: (
      <div
        {...listeners}
        className={sanitizedReactGridLayoutClassName}
        ref={ref}
        style={{
          ...omit(['transform'], style || {}),
          transform: newTransform
        }}
      >
        <ExpandableContainer>
          {({ isExpanded, label, key, ...rest }) => {
            const canControl = isExpanded ? false : canMove;

            const expandableParams = {
              isExpanded,
              key,
              label,
              ref: ref as RefObject<HTMLDivElement>,
              ...rest
            };

            const childrenHeader = equals(type(header), 'Function')
              ? (header as (params: Parameters) => ReactElement)(
                  expandableParams
                )
              : (header as ReactElement);

            const childrenOverlayActions = equals(
              type(overlayActions),
              'Function'
            )
              ? (overlayActions as (params: Parameters) => ReactElement)(
                  expandableParams
                )
              : (overlayActions as ReactElement);

            const childrenOverlayInfo = equals(type(overlayInfo), 'Function')
              ? (overlayInfo as (params: Parameters) => ReactElement)(
                  expandableParams
                )
              : (overlayInfo as ReactElement);

            return (
              <div className="size-full" key={key}>
                <Card
                  className={clsx(
                    'group/widget relative size-full rounded-lg border border-divider border-solid bg-background-widget bg-none',
                    disablePadding && 'p-0'
                  )}
                >
                  {(childrenOverlayActions || childrenOverlayInfo) && (
                    <div
                      className={clsx(
                        // Above widget contents stacked on their own, such as
                        // the clock.
                        'absolute top-2 right-2 z-2 flex items-center gap-1 rounded-sm',
                        // Without a header, the actions lie over the content.
                        !hasHeader &&
                          (hasActionsOnHover
                            ? 'group-focus-within/widget:bg-background-widget group-hover/widget:bg-background-widget [@media(hover:none)]:bg-background-widget'
                            : 'bg-background-widget')
                      )}
                      // Left out of the dashboard thumbnails.
                      data-thumbnail-exclude
                    >
                      {childrenOverlayActions && (
                        <div
                          className={clsx(
                            'flex items-center gap-1',
                            // Always visible on devices that cannot hover,
                            // such as touch screens.
                            hasActionsOnHover &&
                              'opacity-0 transition-opacity group-focus-within/widget:opacity-100 group-hover/widget:opacity-100 [@media(hover:none)]:opacity-100'
                          )}
                        >
                          {canControl && (
                            <div
                              className="cf-widget-drag-handle flex cursor-move items-center justify-center rounded-full p-0.5 text-text-secondary transition-colors hover:bg-primary-main/6"
                              data-testid={`${id}_move_panel`}
                            >
                              <DragIndicatorIcon fontSize="small" />
                            </div>
                          )}
                          {childrenOverlayActions}
                        </div>
                      )}
                      {childrenOverlayInfo}
                    </div>
                  )}
                  {childrenHeader && (
                    <div className="rounded-t-lg bg-background-default px-3">
                      {childrenHeader}
                    </div>
                  )}
                  <div
                    className={clsx(
                      hasHeader ? 'h-[calc(100%-2rem)]' : 'h-full',
                      !disablePadding &&
                        'relative overflow-x-auto px-3 pt-1 pb-3'
                    )}
                  >
                    {children.map((child) =>
                      typeof child === 'function'
                        ? child({ isInViewport })
                        : child
                    )}
                  </div>
                </Card>
              </div>
            );
          }}
        </ExpandableContainer>
      </div>
    ),
    memoProps: isInViewport
      ? [
          style,
          className,
          header,
          hasActionsOnHover,
          overlayActions,
          overlayInfo,
          theme.palette.mode,
          canMove,
          isInViewport,
          ...additionalMemoProps
        ]
      : [isInViewport, theme.palette.mode, style]
  });
};

export default Item;
