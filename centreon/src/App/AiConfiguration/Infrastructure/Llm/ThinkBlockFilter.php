<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace App\AiConfiguration\Infrastructure\Llm;

/**
 * Drops the <think>…</think> block some reasoning models (e.g. Qwen3, DeepSeek R1
 * on Ollama or vLLM) write at the start of their answer: it is their reasoning,
 * not the answer. An unterminated block is all reasoning, so nothing of it is kept.
 *
 * Some chat templates (e.g. DeepSeek R1 on a raw vLLM or llama.cpp server) put the
 * opening tag in the prompt, so the answer reads "reasoning…</think>\n\nanswer".
 * Only stripWithOpeningTagInPrompt() handles that, for the OpenAI-compatible APIs
 * serving such models.
 */
final class ThinkBlockFilter
{
    private const OPENING_TAG = '<think>';
    private const CLOSING_TAG = '</think>';

    /**
     * The whole answer, without its leading reasoning block.
     */
    public static function strip(string $content): string
    {
        $start = ltrim($content);
        if (! str_starts_with($start, self::OPENING_TAG)) {
            return $content;
        }

        $end = mb_strpos($start, self::CLOSING_TAG);
        if ($end === false) {
            return '';
        }

        return ltrim(mb_substr($start, $end + mb_strlen(self::CLOSING_TAG)));
    }

    /**
     * The whole answer, without its leading reasoning block, opened in the answer or
     * in the prompt: a first closing tag with no opening tag before it, followed by a
     * line break or the end of the answer, closes reasoning. Anywhere else, the tag is
     * part of the answer (e.g. one about the tag).
     */
    public static function stripWithOpeningTagInPrompt(string $content): string
    {
        $end = mb_strpos($content, self::CLOSING_TAG);
        if ($end !== false && ! str_contains(mb_substr($content, 0, $end), self::OPENING_TAG)) {
            $rest = mb_substr($content, $end + mb_strlen(self::CLOSING_TAG));
            if ($rest === '' || str_starts_with($rest, "\n") || str_starts_with($rest, "\r\n")) {
                return ltrim($rest);
            }
        }

        return self::strip($content);
    }
}
