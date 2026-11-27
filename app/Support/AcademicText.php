<?php

namespace App\Support;

/**
 * Convierte el texto académico que devuelve la IA en HTML SEGURO.
 *
 * Port en servidor de renderAcademicText() / buildTable() / formatInline(), que estaba
 * duplicado en chatbot_articulo.php y comparar_articulos.php (hallazgo B3). Entiende el
 * formato real de las respuestas: títulos numerados ("1. Ficha…"), encabezados ###,
 * viñetas (•, -, *), tablas Markdown y **negritas**. Todo el texto se escapa antes de
 * aplicar el formato, por lo que no puede inyectarse HTML.
 */
final class AcademicText
{
    public static function toHtml(?string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", (string) $text));
        $html = [];
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $line = trim($lines[$i]);

            if ($line === '') {
                $i++;

                continue;
            }

            if (str_contains($line, '|') && $i + 1 < $count && preg_match('/^\s*\|?\s*:?-{3,}/', $lines[$i + 1]) === 1) {
                $rows = [self::splitRow($line)];
                $i += 2;

                while ($i < $count && str_contains($lines[$i], '|')) {
                    $rows[] = self::splitRow(trim($lines[$i]));
                    $i++;
                }

                $html[] = self::table($rows);

                continue;
            }

            if (preg_match('/^#{1,4}\s+/', $line) === 1) {
                $html[] = '<h4>'.self::inline((string) preg_replace('/^#{1,4}\s+/', '', $line)).'</h4>';
            } elseif (preg_match('/^(•|-|\*)\s+/u', $line) === 1) {
                $html[] = '<div class="nice-bullet">'.self::inline((string) preg_replace('/^(•|-|\*)\s+/u', '', $line)).'</div>';
            } elseif (preg_match('/^\d+[.)]\s+/', $line) === 1) {
                $html[] = '<h4>'.self::inline((string) preg_replace('/^\d+[.)]\s+/', '', $line)).'</h4>';
            } else {
                $html[] = '<p>'.self::inline($line).'</p>';
            }

            $i++;
        }

        return '<div class="academic-content">'.implode('', $html).'</div>';
    }

    /**
     * Texto plano sin marcas de Markdown (cleanSummaryText() de script.js).
     */
    public static function plain(?string $text): string
    {
        $text = (string) $text;
        $text = (string) preg_replace('/^#{1,6}\s*/m', '', $text);
        $text = (string) preg_replace('/\*\*(.*?)\*\*/', '$1', $text);
        $text = (string) preg_replace('/__(.*?)__/', '$1', $text);
        $text = (string) preg_replace('/^\s*[-*]\s+/m', '• ', $text);

        return trim(str_replace('`', '', $text));
    }

    /**
     * @return list<string>
     */
    private static function splitRow(string $row): array
    {
        $row = (string) preg_replace(['/^\|/', '/\|$/'], '', $row);

        return array_map('trim', explode('|', $row));
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private static function table(array $rows): string
    {
        $head = implode('', array_map(fn ($c) => '<th>'.self::inline($c).'</th>', $rows[0]));
        $body = implode('', array_map(
            fn (array $r) => '<tr>'.implode('', array_map(fn ($c) => '<td>'.self::inline($c).'</td>', $r)).'</tr>',
            array_slice($rows, 1),
        ));

        return '<div class="table-wrap"><table class="academic-table"><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table></div>';
    }

    private static function inline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return (string) preg_replace(['/\*\*(.*?)\*\*/u', '/__(.*?)__/u'], '<strong>$1</strong>', $escaped);
    }
}
