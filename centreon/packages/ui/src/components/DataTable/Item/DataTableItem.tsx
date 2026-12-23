import {
  Card as MuiCard,
  CardActionArea as MuiCardActionArea,
  CardActions as MuiCardActions
} from '@mui/material';

import { forwardRef, type ReactElement, type RefObject } from 'react';
import useResizeObserver from 'use-resize-observer';

export interface DataTableItemProps {
  Actions?: JSX.Element;
  description?: string;
  hasActions?: boolean;
  hasCardAction?: boolean;
  onClick?: () => void;
  thumbnail?: string | null;
  title: string;
}

// Above the height of one line of the title, under the height of two.
const singleLineMaxHeight = 30;

// Grows over the height the text leaves free, so that the tiles of a row have
// no empty space.
const thumbnailAreaClassName =
  'relative block aspect-[2/1] w-full shrink-0 grow overflow-hidden';

const DataTableItem = forwardRef(
  (
    {
      title,
      description,
      hasCardAction = false,
      hasActions = false,
      onClick,
      Actions,
      thumbnail
    }: DataTableItemProps,
    ref
  ): ReactElement => {
    const { ref: titleRef, height: titleHeight = 0 } =
      useResizeObserver<HTMLDivElement>();

    const isTitleOnOneLine = titleHeight < singleLineMaxHeight;

    const thumbnailImage = thumbnail && (
      <img
        alt={`thumbnail-${title}-${description}`}
        className="absolute inset-0 size-full object-cover object-top transition-transform duration-150 group-hover:scale-105"
        data-testid={`thumbnail-${title}-${description}`}
        loading="lazy"
        src={thumbnail}
      />
    );

    // Dims the illustration under the actions, when they are revealed.
    const thumbnailShade = hasActions && (
      <span className="absolute inset-0 bg-black/25 opacity-0 transition-opacity group-hover:opacity-100 group-has-focus-visible:opacity-100" />
    );

    return (
      // The whole card opens the item: a click anywhere but on its actions
      // reaches the card, the thumbnail button gives it to the keyboard.
      <MuiCard
        className={`group relative flex flex-col ${hasCardAction ? 'cursor-pointer' : ''}`}
        data-clickable={hasCardAction}
        data-item-title={title}
        onClick={hasCardAction ? () => onClick?.() : undefined}
        ref={ref as RefObject<HTMLDivElement>}
        variant="outlined"
      >
        {hasCardAction ? (
          <MuiCardActionArea
            aria-label="view"
            className={thumbnailAreaClassName}
          >
            {thumbnailImage}
            {thumbnailShade}
          </MuiCardActionArea>
        ) : (
          <div className={thumbnailAreaClassName}>
            {thumbnailImage}
            {thumbnailShade}
          </div>
        )}
        <div className="flex flex-col gap-0.5 px-3 pt-2.5 pb-3">
          <div
            className="line-clamp-3 font-medium text-base/snug wrap-anywhere"
            ref={titleRef}
            title={title}
          >
            {title}
          </div>
          {description && (
            <div
              className={`text-text-secondary wrap-anywhere text-sm ${isTitleOnOneLine ? 'line-clamp-2' : 'line-clamp-1'}`}
              title={description}
            >
              {description}
            </div>
          )}
        </div>
        {hasActions && (
          <MuiCardActions
            className="absolute top-2 right-2 cursor-default p-0"
            disableSpacing
            onClick={(event) => event.stopPropagation()}
          >
            {Actions}
          </MuiCardActions>
        )}
      </MuiCard>
    );
  }
);

export { DataTableItem };
