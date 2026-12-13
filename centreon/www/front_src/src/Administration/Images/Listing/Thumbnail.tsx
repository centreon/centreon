import type { ComponentColumnProps } from '@centreon/ui';

import Checkerboard from '../Checkerboard';
import { useImageDrag } from '../hooks/useImageDrag';
import type { Image } from '../models';
import { getFileName } from '../utils';

// A small picture of the image, loaded once it scrolls into view, whole,
// over squares that show its transparency.
const Thumbnail = ({ row }: ComponentColumnProps): JSX.Element => {
  const image = row as unknown as Image;
  const drag = useImageDrag(image);

  return (
    <Checkerboard className={`size-8 ${drag.draggable ? 'cursor-grab' : ''}`}>
      <img
        alt={getFileName(image)}
        className="size-full object-contain"
        loading="lazy"
        src={image.url}
        {...drag}
      />
    </Checkerboard>
  );
};

export default Thumbnail;
