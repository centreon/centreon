import type { ComponentColumnProps } from '@centreon/ui';

import Checkerboard from '../Checkerboard';
import { useImageDrag } from '../hooks/useImageDrag';
import type { Image } from '../models';
import Picture from '../Picture';
import { getDisplayUrl } from '../utils';

// Decorative: the name follows it.
const Thumbnail = ({ row }: ComponentColumnProps): JSX.Element => {
  const image = row as unknown as Image;
  const drag = useImageDrag(image);

  return (
    <Checkerboard className={`size-8 ${drag.draggable ? 'cursor-grab' : ''}`}>
      <Picture
        alt=""
        className="size-full object-contain"
        iconSize="small"
        loading="lazy"
        src={getDisplayUrl(image)}
        {...drag}
      />
    </Checkerboard>
  );
};

export default Thumbnail;
