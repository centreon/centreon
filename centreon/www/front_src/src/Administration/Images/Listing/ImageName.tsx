import type { ComponentColumnProps } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import { useImageDrag } from '../hooks/useImageDrag';
import type { Image } from '../models';
import { labelDragToFolder } from '../translatedLabels';
import { getFileName } from '../utils';

// The file name of the image. A click on the row opens the image; dragged,
// it moves the image to the folder it is dropped on.
const ImageName = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const image = row as unknown as Image;
  const drag = useImageDrag(image);
  const fileName = getFileName(image);

  return (
    <span
      className={`block truncate ${drag.draggable ? 'cursor-grab' : ''}`}
      title={drag.draggable ? `${fileName}\n${t(labelDragToFolder)}` : fileName}
      {...drag}
    >
      {fileName}
    </span>
  );
};

export default ImageName;
