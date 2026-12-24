const toParagraph = (text: string): object => ({
  children: text
    ? [
        {
          detail: 0,
          format: 0,
          mode: 'normal',
          style: '',
          text,
          type: 'text',
          version: 1
        }
      ]
    : [],
  direction: null,
  format: '',
  indent: 0,
  type: 'paragraph',
  version: 1
});

const getBlocks = (value: string): Array<unknown> | null => {
  try {
    const root = JSON.parse(value)?.root;

    return root?.type === 'root' && Array.isArray(root.children)
      ? root.children
      : null;
  } catch {
    return null;
  }
};

// A content written outside the editor (through the API) may be plain text.
export const toEditorState = (value?: string): string | undefined => {
  if (!value) {
    return undefined;
  }

  const blocks = getBlocks(value);

  if (blocks) {
    // The editor refuses a state without any block.
    return blocks.length > 0 ? value : undefined;
  }

  return JSON.stringify({
    root: {
      children: value.split(/\r\n|\r|\n/).map(toParagraph),
      direction: null,
      format: '',
      indent: 0,
      type: 'root',
      version: 1
    }
  });
};
