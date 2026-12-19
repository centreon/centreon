/** Saves text built in the browser as a file, through a link to it clicked then released. */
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
  // released once the click has started the download
  window.setTimeout(() => URL.revokeObjectURL(url));
};

export default downloadFile;
