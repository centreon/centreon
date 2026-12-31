import {
  Card as MuiCard,
  CardActionArea as MuiCardActionArea,
  CardActions as MuiCardActions,
  CardContent as MuiCardContent,
  Typography as MuiTypography
} from '@mui/material';

import { forwardRef, type ReactElement, type RefObject } from 'react';

import { useStyles } from './DataTableItem.styles';

export interface DataTableItemProps {
  Actions?: JSX.Element;
  description?: string;
  hasActions?: boolean;
  hasCardAction?: boolean;
  onClick?: () => void;
  thumbnail?: string | null;
  title: string;
}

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
    const { classes } = useStyles();

    const thumbnailImage = thumbnail && (
      <img
        alt={`thumbnail-${title}-${description}`}
        className={classes.thumbnail}
        data-testid={`thumbnail-${title}-${description}`}
        loading="lazy"
        src={thumbnail}
      />
    );

    return (
      // The whole card opens the item: a click anywhere but on its actions
      // reaches the card, the thumbnail button gives it to the keyboard.
      <MuiCard
        className={classes.dataTableItem}
        data-clickable={hasCardAction}
        data-item-title={title}
        onClick={hasCardAction ? () => onClick?.() : undefined}
        ref={ref as RefObject<HTMLDivElement>}
        variant="outlined"
      >
        <MuiCardContent className={classes.cardContent}>
          <div className={classes.cardContentText}>
            <MuiTypography
              className={classes.title}
              fontWeight={500}
              variant="h6"
            >
              {title}
            </MuiTypography>
            {description && (
              <MuiTypography className={classes.description}>
                {description}
              </MuiTypography>
            )}
          </div>
          {hasActions && (
            <MuiCardActions
              className={classes.cardActions}
              onClick={(event) => event.stopPropagation()}
            >
              {Actions}
            </MuiCardActions>
          )}
        </MuiCardContent>
        {hasCardAction ? (
          <MuiCardActionArea
            aria-label="view"
            className={classes.thumbnailArea}
          >
            {thumbnailImage}
          </MuiCardActionArea>
        ) : (
          <div className={classes.thumbnailArea}>{thumbnailImage}</div>
        )}
      </MuiCard>
    );
  }
);

export { DataTableItem };
