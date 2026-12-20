/**
 * How long the object URL outlives the click: some browsers, Safari among them, read it only after the click returns,
 * and drop the download if it is already revoked.
 */
export const objectUrlLifetime = 60_000;

/**
 * Saves text built in the browser as a file: an object URL clicked as a link, then revoked after objectUrlLifetime
 * rather than on the next tick.
 */
const downloadFile = ({
  content,
  fileName,
  type
}: {
  content: string;
  fileName: string;
  type: string;
}): void => {
  const url = URL.createObjectURL(new Blob([content], { type }));
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), objectUrlLifetime);
};

export default downloadFile;
