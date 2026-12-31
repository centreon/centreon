import { isRichTextEditorEmpty } from './utils';

describe('isRichTextEditorEmpty', () => {
  it.each(['Host is down', '123', 'null', '{"a":1}'])(
    'tells that the text %s, which is not an editor state, is not empty',
    (content) => {
      expect(isRichTextEditorEmpty(content)).toBe(false);
    }
  );

  it.each([
    '{"root":{"children":[{"children":[]}]}}',
    '{"root":{"children":[]}}'
  ])('tells that the editor state %s, without text, is empty', (content) => {
    expect(isRichTextEditorEmpty(content)).toBe(true);
  });
});
