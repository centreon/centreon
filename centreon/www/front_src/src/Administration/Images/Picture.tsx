import BrokenImageOutlinedIcon from '@mui/icons-material/BrokenImageOutlined';

import { type ImgHTMLAttributes, type ReactElement, useState } from 'react';

type Props = ImgHTMLAttributes<HTMLImageElement> & {
  iconSize: 'small' | 'large';
  src: string;
};

// An image, or a broken-image icon in its place, named as the image was,
// when its file cannot be drawn, such as a file missing from the server.
const Picture = ({
  alt,
  iconSize,
  onError,
  src,
  ...props
}: Props): ReactElement => {
  const [failedSrc, setFailedSrc] = useState<string | null>(null);

  if (failedSrc === src) {
    return (
      <BrokenImageOutlinedIcon
        className="text-text-disabled"
        fontSize={iconSize}
        titleAccess={alt || undefined}
      />
    );
  }

  return (
    <img
      {...props}
      alt={alt}
      onError={(event) => {
        setFailedSrc(src);
        onError?.(event);
      }}
      src={src}
    />
  );
};

export default Picture;
