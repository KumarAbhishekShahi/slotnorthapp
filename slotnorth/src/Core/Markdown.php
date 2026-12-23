<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/**
 * The small part of Markdown that help and legal pages use: headings, paragraphs, lists, bold, italic,
 * code, rules and links. HTML in the text is removed first and everything is escaped, so nothing typed can run.
 */
final class Markdown
{
    public static function html(string $text): Markup
    {
        $text = (string) preg_replace('~<(script|style)\b.*?</\1\s*>~is', '', str_replace("\r\n", "\n", $text));
        $text = (string) preg_replace('~</?[a-z!][^>]*>~i', '', $text);
        $html = '';
        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $block) {
            $html .= self::block(trim($block, "\n"));
        }

        return new Markup($html);
    }

    /** @return list<array{id: string, text: string}> the page's second-level headings, for its contents list */
    public static function headings(string $text): array
    {
        preg_match_all('/^## (.+)$/m', $text, $found);

        return array_map(static fn (string $heading) => ['id' => self::id($heading), 'text' => trim($heading)], $found[1]);
    }

    private static function block(string $block): string
    {
        $html = '';
        $lines = explode("\n", $block);
        while ($lines !== []) {
            $line = $lines[0];
            if (preg_match('/^(#{1,4}) (.+)$/', $line, $found) === 1) {
                $level = max(2, strlen($found[1]));
                $html .= "<h{$level} id=\"" . self::id($found[2]) . '">' . self::inline($found[2]) . "</h{$level}>";
                array_shift($lines);
            } elseif (preg_match('/^(-{3,}|\*{3,})$/', trim($line)) === 1) {
                $html .= '<hr>';
                array_shift($lines);
            } elseif (preg_match('/^\s*([-*]|\d+\.) /', $line, $found) === 1) {
                $tag = ctype_digit($found[1][0]) ? 'ol' : 'ul';
                $items = [];
                while ($lines !== [] && trim($lines[0]) !== '') {
                    $next = array_shift($lines);
                    if (preg_match('/^\s*(?:[-*]|\d+\.) (.+)$/', $next, $item) === 1) {
                        $items[] = $item[1];
                    } else {
                        $items[count($items) - 1] .= ' ' . trim($next);
                    }
                }
                $html .= "<{$tag}>" . implode('', array_map(static fn (string $item) => '<li>' . self::inline($item) . '</li>', $items)) . "</{$tag}>";
            } else {
                $paragraph = [];
                while ($lines !== [] && preg_match('/^(#{1,4} |\s*([-*]|\d+\.) )/', $lines[0]) !== 1) {
                    $paragraph[] = trim(array_shift($lines));
                }
                $html .= '<p>' . self::inline(implode(' ', $paragraph)) . '</p>';
            }
        }

        return $html;
    }

    private static function inline(string $text): string
    {
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $safe = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $safe);
        $safe = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $safe);
        $safe = (string) preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $safe);

        // Only web, mail and phone addresses, and pages on this site
        return (string) preg_replace('~\[([^\]]+)\]\(((?:https://|mailto:|tel:|/(?!/))[^\s)]*)\)~', '<a href="$2" rel="noopener">$1</a>', $safe);
    }

    private static function id(string $heading): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $heading)), '-');
    }
}
