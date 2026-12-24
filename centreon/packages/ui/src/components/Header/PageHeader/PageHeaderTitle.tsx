import { Typography as MuiTypography } from '@mui/material';

import clsx from 'clsx';
import type { ReactElement, ReactNode } from 'react';

import { TextOverflowTooltip } from '../../Tooltip/TextOverflowTooltip';

type PageHeaderTitleProps = {
  actions?: ReactNode;
  description?: string;
  descriptionPosition?: 'below' | 'inline';
  title: string;
};

const PageHeaderTitle = ({
  actions,
  title,
  description,
  descriptionPosition = 'below'
}: PageHeaderTitleProps): ReactElement => {
  const isInline = descriptionPosition === 'inline';

  const descriptionElement = description && (
    <TextOverflowTooltip label={description}>
      <MuiTypography
        aria-label="page header description"
        className="max-w-140 truncate leading-[1.8] text-header-page-description"
        variant="body2"
      >
        {description}
      </MuiTypography>
    </TextOverflowTooltip>
  );

  // Inline, the title keeps its width next to the description.
  const titleElement = (
    <MuiTypography
      aria-label="page header title"
      className={clsx(
        'm-0 font-bold text-[24px] leading-9',
        isInline && 'shrink-0'
      )}
      component="h1"
      variant="h5"
    >
      {title}
    </MuiTypography>
  );

  const actionsElement = actions && (
    <div className="flex gap-2 pt-1 [&>button]:p-0 [&>button]:opacity-20">
      {actions}
    </div>
  );

  if (isInline) {
    return (
      // Centred, not aligned on their baselines: the smaller subtitle would
      // otherwise sit below the middle of the title.
      <div className="flex min-w-0 items-center gap-4">
        {titleElement}
        {description && (
          <>
            <span
              aria-hidden
              className="h-5 w-px shrink-0 bg-header-page-description"
            />
            <div className="min-w-0">{descriptionElement}</div>
          </>
        )}
        {actionsElement}
      </div>
    );
  }

  return (
    <div className="flex flex-col [&>div]:grid">
      <span className="flex items-center gap-4">
        {titleElement}
        {actionsElement}
      </span>
      {descriptionElement}
    </div>
  );
};

export { PageHeaderTitle };
