import { $isAutoLinkNode } from '@lexical/link';
import {
  $getRoot,
  $isParagraphNode,
  $isTextNode,
  type EditorState,
  type LexicalNode
} from 'lexical';

const isUnformatted = (node: LexicalNode): boolean =>
  ($isTextNode(node) && !node.getFormat()) ||
  // The editor turns the addresses of a text into links by itself.
  ($isAutoLinkNode(node) && node.getChildren().every(isUnformatted));

export const isStillText = (state: EditorState, text: string): boolean =>
  state.read(() => {
    const blocks = $getRoot().getChildren();

    return (
      blocks.every(
        (block) =>
          $isParagraphNode(block) &&
          !block.getFormatType() &&
          !block.getIndent() &&
          block.getChildren().every(isUnformatted)
      ) &&
      blocks.map((block) => block.getTextContent()).join('\n') ===
        text.split(/\r\n|\r|\n/).join('\n')
    );
  });
